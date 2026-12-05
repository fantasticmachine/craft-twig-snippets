/**
 * Twig Snippets
 *
 * Adds buttons in the control panel that copy a Twig snippet to the clipboard.
 *
 * Five kinds of page are handled:
 * - Settings → Sections: a button after each section's name, for an entry query
 *   and all the fields in its entry types.
 * - Settings → Entry Types: a button after each entry type's name, for all its fields.
 * - Settings → Fields: a button after each field's handle.
 * - An entry type's edit page: a button after each field in the field layout
 *   designer, and an "all fields snippet" button by the designer's heading.
 * - Entry edit forms (including slideouts and Matrix entries): a button in each
 *   field's heading. These snippets are keyed by field layout element UID.
 *
 * Both change after page load (sorting, paging, dragging fields in), so a
 * MutationObserver re-applies the buttons whenever the page changes.
 */
(function () {
	'use strict';

	const config = window.TwigSnippets;

	if (!config || !config.snippets) {
		return;
	}

	const snippets = config.snippets;
	const entryType = config.entryType || null;
	const isFieldLayout = config.type === 'fieldLayout';
	const isEntryTypes = config.type === 'entryTypes';
	const isSections = config.type === 'sections';
	const isEntryForm = config.type === 'entryForm';
	const BUTTON_CLASS = 'twig-snippets-btn';
	const COPIED_CLASS = 'is-copied';
	const INTERACTIVE = 'button, a, [role="button"], .copytextbtn';

	// Craft's own icons (brackets-curly and check), passed in by the plugin
	const ICON_CODE = (config.icons && config.icons.snippet) || '{ }';
	const ICON_DONE = (config.icons && config.icons.copied) || '✓';

	function t(message, params) {
		if (window.Craft && typeof Craft.t === 'function') {
			return Craft.t('twig-snippets', message, params);
		}

		return message.replace(/\{(\w+)\}/g, (match, key) => (params && key in params ? params[key] : match));
	}

	function hasSnippet(handle) {
		return handle !== '' && Object.prototype.hasOwnProperty.call(snippets, handle);
	}

	/**
	 * The text directly inside an element, ignoring its child elements. Craft's
	 * copy button puts the handle next to a hidden "Copy to clipboard" label, so
	 * the button's full text is never just the handle.
	 */
	function ownText(el) {
		return Array.from(el.childNodes)
			.filter((node) => node.nodeType === Node.TEXT_NODE)
			.map((node) => node.textContent)
			.join('')
			.trim();
	}

	/**
	 * Finds the innermost element in a scope whose text is exactly a known
	 * handle. Copes with handles wrapped in Craft's copy button, a <code>
	 * element or a plain span.
	 */
	function findHandle(scope) {
		const candidates = [scope, ...scope.querySelectorAll('*')];
		let found = null;

		for (const el of candidates) {
			if (el.closest('.' + BUTTON_CLASS)) {
				continue;
			}

			const text = el.textContent.trim();
			const own = ownText(el);

			if (hasSnippet(text)) {
				found = { el, handle: text };
			} else if (hasSnippet(own)) {
				found = { el, handle: own };
			}
		}

		return found;
	}

	/**
	 * A button styled like the handles in Craft's settings tables (the
	 * craft-copy-attribute element): small monospace text in a hairline box,
	 * followed by an icon. Reads "snippet" unless given another label.
	 */
	function createButton(handle, label) {
		const button = document.createElement('button');
		const text = document.createElement('span');
		const icon = document.createElement('span');

		button.type = 'button';
		button.className = BUTTON_CLASS;
		button.dataset.handle = handle;
		button.title = t('Copy Twig snippet');
		button.setAttribute('aria-label', t('Copy Twig snippet for {handle}', { handle }));

		text.textContent = label || t('snippet');
		icon.className = 'twig-snippets-btn-icon';
		icon.setAttribute('aria-hidden', 'true');
		icon.innerHTML = ICON_CODE;

		button.append(text, icon);

		return button;
	}

	function insertButton(scope, match) {
		const button = createButton(match.handle);

		if (match.el === scope) {
			scope.appendChild(button);
			return;
		}

		// Never nest our button inside another button or link, such as
		// Craft's own copy button. Go after it instead.
		let anchor = match.el;
		const interactive = anchor.closest(INTERACTIVE);

		if (interactive && scope.contains(interactive) && interactive !== scope) {
			anchor = interactive;
		}

		// In tables, go after the cell's top-level child so the button sits
		// beside the whole handle display.
		if (!isFieldLayout) {
			while (anchor.parentElement !== scope) {
				anchor = anchor.parentElement;
			}
		}

		const display = getComputedStyle(anchor).display;

		if (display === 'block') {
			anchor.style.display = 'inline-block';
		} else if (display === 'flex') {
			anchor.style.display = 'inline-flex';
		}

		anchor.after(button);
	}

	/**
	 * Makes sure a container has one button for the handle found in its
	 * scopes, replacing a stale one if the element now shows another handle.
	 *
	 * @param {Element} container
	 * @param {Element[]} scopes Where to look, in order of preference.
	 */
	function decorate(container, scopes) {
		const existing = container.querySelector('.' + BUTTON_CLASS);

		for (const scope of scopes) {
			const match = findHandle(scope);

			if (!match) {
				continue;
			}

			if (existing) {
				if (existing.dataset.handle === match.handle) {
					return;
				}

				existing.remove();
			}

			insertButton(scope, match);
			return;
		}

		if (existing) {
			existing.remove();
		}
	}

	/**
	 * Settings → Entry Types: a button after the entry type's name. The name is
	 * shown as a chip, which carries the handle in data-handle.
	 */
	function decorateEntryTypeRow(row) {
		const chip = row.querySelector('.chip[data-handle]');
		const existing = row.querySelector('.' + BUTTON_CLASS);
		const handle = chip ? chip.dataset.handle : '';

		if (existing && existing.dataset.handle === handle) {
			return;
		}

		if (existing) {
			existing.remove();
		}

		if (!chip || !hasSnippet(handle)) {
			return;
		}

		const button = createButton(handle);
		button.title = t('Copy Twig for all fields');
		button.setAttribute('aria-label', t('Copy a Twig snippet for all fields in {name}', { name: chip.dataset.label || handle }));
		chip.after(button);
	}

	/**
	 * Entry forms: a button in each field's heading, after Craft's handle button
	 * if field handles are shown, otherwise after the label.
	 */
	function decorateFormField(field) {
		const uid = field.dataset.layoutElement;
		const heading = field.querySelector(':scope > .heading');

		if (!heading || !hasSnippet(uid) || heading.querySelector(':scope > .' + BUTTON_CLASS)) {
			return;
		}

		const handle = field.dataset.attribute || '';
		const anchor = heading.querySelector(':scope > craft-copy-attribute') || heading.querySelector(':scope > label');

		if (!anchor) {
			return;
		}

		const button = createButton(uid);
		button.dataset.name = handle;
		button.setAttribute('aria-label', t('Copy Twig snippet for {handle}', { handle }));
		anchor.after(button);
	}

	/**
	 * Settings → Sections: a button after the section's name. The name is a plain
	 * link, so the handle is read from the handle column.
	 */
	function decorateSectionRow(row) {
		const cells = Array.from(row.children).filter((child) => child.tagName === 'TD');
		const nameLink = cells[0] ? cells[0].querySelector('a') : null;
		const existing = row.querySelector('.' + BUTTON_CLASS);
		let match = null;

		for (const cell of cells.slice(1)) {
			match = findHandle(cell);

			if (match) {
				break;
			}
		}

		const handle = match ? match.handle : '';

		if (existing && existing.dataset.handle === handle) {
			return;
		}

		if (existing) {
			existing.remove();
		}

		if (!nameLink || !handle) {
			return;
		}

		const button = createButton(handle);
		button.title = t('Copy Twig for this section');
		button.setAttribute('aria-label', t('Copy a Twig snippet for the {name} section', { name: nameLink.textContent.trim() }));
		nameLink.after(button);
	}

	/**
	 * Entry type edit page: a labelled button by the field layout designer's
	 * heading, copying every field in the layout.
	 */
	function decorateLayoutHeading() {
		const legend = document.getElementById('field-layout-label');

		if (!entryType || !legend || legend.parentElement.querySelector('.' + BUTTON_CLASS)) {
			return;
		}

		const button = createButton(entryType.handle, t('all fields snippet'));
		button.dataset.scope = 'entryType';
		button.classList.add('twig-snippets-btn--labelled');
		button.title = t('Copy a Twig snippet for all fields in {name}', { name: entryType.name });
		button.removeAttribute('aria-label');
		legend.after(button);
	}

	function decorateRow(row) {
		// The handle column comes after the name column, so search from the
		// right. This avoids a name that happens to match a handle.
		const cells = Array.from(row.children)
			.filter((child) => child.tagName === 'TD')
			.reverse();

		decorate(row, cells);
	}

	function decorateLayoutElement(el) {
		// Skip the "available fields" sidebar; only fields in the layout get a button.
		if (el.closest('.fld-library, .fld-sidebar')) {
			return;
		}

		decorate(el, [el]);
	}

	let scheduled = false;

	function scan() {
		scheduled = false;

		if (isEntryForm) {
			document.querySelectorAll('.field[data-layout-element]').forEach(decorateFormField);
		} else if (isFieldLayout) {
			decorateLayoutHeading();
			document.querySelectorAll('.fld-element').forEach(decorateLayoutElement);
		} else if (isEntryTypes) {
			document.querySelectorAll('table tbody tr').forEach(decorateEntryTypeRow);
		} else if (isSections) {
			document.querySelectorAll('table tbody tr').forEach(decorateSectionRow);
		} else {
			document.querySelectorAll('table tbody tr').forEach(decorateRow);
		}
	}

	function scheduleScan() {
		if (!scheduled) {
			scheduled = true;
			requestAnimationFrame(scan);
		}
	}

	async function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			try {
				await navigator.clipboard.writeText(text);
				return true;
			} catch (e) {
				// Fall through to the older method.
			}
		}

		const textarea = document.createElement('textarea');

		textarea.value = text;
		textarea.setAttribute('readonly', '');
		textarea.style.position = 'fixed';
		textarea.style.top = '0';
		textarea.style.left = '0';
		textarea.style.opacity = '0';
		textarea.style.pointerEvents = 'none';
		document.body.appendChild(textarea);
		textarea.select();

		let copied = false;

		try {
			copied = document.execCommand('copy');
		} catch (e) {
			copied = false;
		}

		textarea.remove();

		return copied;
	}

	function notify(copied, handle) {
		const cp = window.Craft && Craft.cp;

		if (!cp) {
			return;
		}

		if (copied) {
			const show = cp.displaySuccess || cp.displayNotice;
			show.call(cp, t('Twig snippet for {handle} copied to clipboard.', { handle }));
		} else {
			cp.displayError(t('Couldn’t copy the snippet. Check your browser’s clipboard permissions.'));
		}
	}

	function showCopied(button) {
		const icon = button.querySelector('.twig-snippets-btn-icon');

		button.classList.add(COPIED_CLASS);
		icon.innerHTML = ICON_DONE;

		clearTimeout(button._twigSnippetsTimer);
		button._twigSnippetsTimer = setTimeout(() => {
			button.classList.remove(COPIED_CLASS);
			icon.innerHTML = ICON_CODE;
		}, 1500);
	}

	function isOurButton(event) {
		return event.target instanceof Element && event.target.closest('.' + BUTTON_CLASS);
	}

	// Field layout elements are draggable and open a settings slideout when
	// clicked. Stop presses on our button from reaching them. Capture phase
	// on the document runs before any handler on the elements themselves.
	['mousedown', 'pointerdown', 'touchstart', 'dblclick'].forEach((type) => {
		document.addEventListener(type, (event) => {
			if (isOurButton(event)) {
				event.stopPropagation();
			}
		}, true);
	});

	document.addEventListener('click', async (event) => {
		const button = isOurButton(event);

		if (!button) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		const handle = button.dataset.handle;
		const snippet = button.dataset.scope === 'entryType'
			? (entryType && entryType.snippet)
			: (hasSnippet(handle) ? snippets[handle] : null);

		if (!snippet) {
			return;
		}

		const copied = await copyText(snippet);

		if (copied) {
			showCopied(button);
		}

		notify(copied, button.dataset.name || handle);
	}, true);

	new MutationObserver(scheduleScan).observe(document.body, {
		childList: true,
		subtree: true,
	});

	scheduleScan();
})();
