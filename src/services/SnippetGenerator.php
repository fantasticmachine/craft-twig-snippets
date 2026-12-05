<?php

namespace fantasticmachine\twigsnippets\services;

use Craft;
use craft\base\Component;
use craft\base\FieldInterface;
use craft\fields;
use craft\models\EntryType;
use craft\models\Section;
use fantasticmachine\twigsnippets\events\DefineFieldSnippetEvent;

/**
 * Builds Twig snippets for sections, entry types and fields.
 *
 * All snippets are indented with tabs.
 */
class SnippetGenerator extends Component
{
	/**
	 * Triggered before a field snippet is built. Set `$event->snippet` to
	 * supply your own output for a field type.
	 */
	public const EVENT_DEFINE_FIELD_SNIPPET = 'defineFieldSnippet';

	/**
	 * How many levels of Matrix / Content Block fields to expand.
	 */
	public int $maxDepth = 3;

	/**
	 * The `.limit()` used in channel and structure snippets.
	 */
	public int $entriesLimit = 10;

	/**
	 * The date format used for post dates and Date fields.
	 */
	public string $dateFormat = 'j F Y';

	// Snippet sets, keyed by handle
	// -------------------------------------------------------------------------

	/**
	 * @return array<string, string>
	 */
	public function getSectionSnippets(): array
	{
		$snippets = [];

		foreach (Craft::$app->getEntries()->getAllSections() as $section) {
			$snippets[$section->handle] = $this->getSectionSnippet($section);
		}

		return $snippets;
	}

	/**
	 * @return array<string, string>
	 */
	public function getEntryTypeSnippets(): array
	{
		$snippets = [];

		foreach (Craft::$app->getEntries()->getAllEntryTypes() as $entryType) {
			$snippets[$entryType->handle] = $this->getEntryTypeSnippet($entryType);
		}

		return $snippets;
	}

	/**
	 * @return array<string, string>
	 */
	public function getFieldSnippets(): array
	{
		$snippets = [];

		foreach (Craft::$app->getFields()->getAllFields() as $field) {
			if ($field->handle) {
				$snippets[$field->handle] = $this->getFieldSnippet($field);
			}
		}

		return $snippets;
	}

	/**
	 * Snippets for the field layout designer on an entry type's edit page.
	 *
	 * Starts with every global field, so fields dragged into the layout before
	 * saving still get a button. Fields already in the saved layout are then
	 * added under the handle the layout uses, which may be an override.
	 *
	 * @return array<string, string>
	 */
	public function getFieldLayoutSnippets(?EntryType $entryType = null): array
	{
		$snippets = $this->getFieldSnippets();

		if ($entryType === null) {
			return $snippets;
		}

		foreach ($entryType->getFieldLayout()->getCustomFields() as $field) {
			if ($field->handle) {
				$snippets[$field->handle] = $this->getFieldSnippet($field);
			}
		}

		return $snippets;
	}

	/**
	 * Snippets for entry edit forms, keyed by field layout element UID, so a
	 * field gets the snippet for the layout it's in, even inside a Matrix field
	 * or where a handle is overridden. Covers every entry type, as Matrix and
	 * slideout editors can show any of them, and every Content Block field.
	 *
	 * Fields of entry types that are only used in Matrix fields use `block`, as
	 * in the Matrix snippets' loops. Content Block subfields go through their
	 * Content Block field, e.g. `entry.textAndImage.heading`.
	 *
	 * @return array<string, string>
	 */
	public function getEntryFormSnippets(): array
	{
		$entriesService = Craft::$app->getEntries();
		$snippets = [];

		// Entry types that belong to a section; any others are only used in Matrix fields
		$sectionTypeIds = [];

		foreach ($entriesService->getAllSections() as $section) {
			foreach ($section->getEntryTypes() as $entryType) {
				$sectionTypeIds[$entryType->id] = true;
			}
		}

		foreach ($entriesService->getAllEntryTypes() as $entryType) {
			$var = isset($sectionTypeIds[$entryType->id]) ? 'entry' : 'block';
			$snippets += $this->layoutSnippets($entryType->getFieldLayout()->getCustomFields(), $var);
		}

		foreach (Craft::$app->getFields()->getAllFields() as $field) {
			if ($field instanceof fields\ContentBlock) {
				$snippets += $this->layoutSnippets($field->getFieldLayout()->getCustomFields(), 'entry.' . $field->handle);
			}
		}

		return $snippets;
	}

	/**
	 * @param FieldInterface[] $fields
	 * @return array<string, string>
	 */
	private function layoutSnippets(array $fields, string $var): array
	{
		$snippets = [];

		foreach ($fields as $field) {
			$uid = $field->layoutElement->uid ?? null;

			if ($uid && $field->handle) {
				$snippets[$uid] = $this->getFieldSnippet($field, $var);
			}
		}

		return $snippets;
	}

	// Single snippets
	// -------------------------------------------------------------------------

	public function getSectionSnippet(Section $section): string
	{
		$handle = $section->handle;
		$name = $this->commentSafe($section->name);
		$body = $this->entryTypesBody($section->getEntryTypes(), 'entry', 0);

		if ($section->type === Section::TYPE_SINGLE) {
			return $this->join([
				"{# {$name} (single). In this single's own template `entry` is already set, so you can drop the next line. #}",
				"{% set entry = craft.entries().section('{$handle}').one() %}",
				'',
				'{% if entry %}',
				"\t<h1>{{ entry.title }}</h1>",
				$body !== '' ? "\n" . $this->indent($body) : null,
				'{% endif %}',
			]);
		}

		$isStructure = $section->type === Section::TYPE_STRUCTURE;
		$heading = $this->sectionHasUrls($section)
			? '<h2><a href="{{ entry.url }}">{{ entry.title }}</a></h2>'
			: '<h2>{{ entry.title }}</h2>';

		return $this->join([
			$isStructure
				? "{# {$name} (structure). Add .level(1) to the query for top-level entries only. #}"
				: "{# {$name} (channel) #}",
			'{% set entries = craft.entries()',
			"\t.section('{$handle}')",
			"\t.limit({$this->entriesLimit})",
			"\t.all() %}",
			'',
			'{% for entry in entries %}',
			"\t<article>",
			"\t\t{$heading}",
			$isStructure
				? null
				: "\t\t<time datetime=\"{{ entry.postDate|atom }}\">{{ entry.postDate|date('{$this->dateFormat}') }}</time>",
			$body !== '' ? "\n" . $this->indent($body, 2) : null,
			"\t</article>",
			'{% else %}',
			"\t<p>No entries found.</p>",
			'{% endfor %}',
		]);
	}

	public function getEntryTypeSnippet(EntryType $entryType, string $var = 'entry'): string
	{
		$name = $this->commentSafe($entryType->name);
		$body = $this->entryTypeFields($entryType, $var, 0, true);

		return $this->join([
			"{# {$name} entry type #}",
			"{% if {$var}.type.handle == '{$entryType->handle}' %}",
			$this->indent($body !== '' ? $body : '{# This entry type has no fields #}'),
			'{% endif %}',
		]);
	}

	public function getFieldSnippet(FieldInterface $field, string $var = 'entry', int $depth = 0): string
	{
		$event = new DefineFieldSnippetEvent([
			'field' => $field,
			'variable' => $var,
			'depth' => $depth,
		]);
		$this->trigger(self::EVENT_DEFINE_FIELD_SNIPPET, $event);

		if ($event->snippet !== null) {
			return $event->snippet;
		}

		$ref = "{$var}.{$field->handle}";
		// Nested loops get numbered variables so they don't clash: block, block2...
		$n = $depth > 0 ? (string)($depth + 1) : '';

		return match (true) {
			$field instanceof fields\Matrix => $this->matrix($field, $ref, $depth, $n),
			$field instanceof fields\ContentBlock => $this->contentBlock($field, $ref, $depth),
			$field instanceof fields\Assets => $this->assets($field, $ref, $n),
			$field instanceof fields\Entries => $this->relation(
				$field, $ref, "relatedEntry{$n}", "relatedEntries{$n}",
				'<a href="{{ ITEM.url }}">{{ ITEM.title }}</a>'
			),
			$field instanceof fields\Categories => $this->relation(
				$field, $ref, "category{$n}", "categories{$n}",
				'<a href="{{ ITEM.url }}">{{ ITEM.title }}</a>'
			),
			$field instanceof fields\Tags => $this->relation(
				$field, $ref, "tag{$n}", "tags{$n}",
				'{{ ITEM.title }}'
			),
			$field instanceof fields\Users => $this->relation(
				$field, $ref, "user{$n}", "users{$n}",
				'{{ ITEM.friendlyName }}'
			),
			$field instanceof fields\Addresses => $this->join([
				"{% for address{$n} in {$ref}.all() %}",
				"\t<address>{{ address{$n}|address }}</address>",
				'{% endfor %}',
			]),
			$field instanceof fields\Table => $this->table($field, $ref, $n),
			$field instanceof fields\Checkboxes,
			$field instanceof fields\MultiSelect => $this->join([
				"{% if {$ref}|length %}",
				"\t<ul>",
				"\t\t{% for option{$n} in {$ref} %}",
				"\t\t\t<li>{{ option{$n}.label }}</li>",
				"\t\t{% endfor %}",
				"\t</ul>",
				'{% endif %}',
			]),
			$field instanceof fields\Dropdown,
			$field instanceof fields\RadioButtons,
			$field instanceof fields\ButtonGroup => $this->guarded("{$ref}.value", "{{ {$ref}.label }}"),
			$field instanceof fields\Lightswitch => $this->guarded(
				$ref,
				'{# ' . $this->commentSafe($field->name) . ' is switched on #}'
			),
			$field instanceof fields\Date => $this->date($field, $ref),
			$field instanceof fields\Time => $this->guarded($ref, "{{ {$ref}|time('short') }}"),
			$field instanceof fields\Link => $this->guarded(
				$ref,
				"<a href=\"{{ {$ref}.url }}\"{% if {$ref}.target %} target=\"{{ {$ref}.target }}\"{% endif %}>{{ {$ref}.label }}</a>"
			),
			$field instanceof fields\Email => $this->guarded(
				$ref,
				"<a href=\"mailto:{{ {$ref} }}\">{{ {$ref} }}</a>"
			),
			$field instanceof fields\Color => $this->guarded($ref, "{{ {$ref}.hex }}"),
			$field instanceof fields\Money => $this->guarded($ref, "{{ {$ref}|money }}"),
			$field instanceof fields\Country => $this->guarded($ref, "{{ {$ref}.name }}"),
			$field instanceof fields\Number => $this->guarded("{$ref} is not null", "{{ {$ref}|number }}"),
			$field instanceof fields\PlainText && $field->multiline => "{{ {$ref}|nl2br }}",
			// Plain Text, CKEditor and most third-party fields render as-is.
			default => "{{ {$ref} }}",
		};
	}

	// Field type builders
	// -------------------------------------------------------------------------

	private function matrix(fields\Matrix $field, string $ref, int $depth, string $n): string
	{
		if ($depth >= $this->maxDepth) {
			return $this->tooDeep($ref);
		}

		$item = "block{$n}";
		$body = $this->entryTypesBody($field->getEntryTypes(), $item, $depth + 1, true);

		return $this->join([
			"{% for {$item} in {$ref}.eagerly().all() %}",
			$this->indent($body !== '' ? $body : '{# No entry types #}'),
			'{% endfor %}',
		]);
	}

	private function contentBlock(FieldInterface $field, string $ref, int $depth): string
	{
		if ($depth >= $this->maxDepth) {
			return $this->tooDeep($ref);
		}

		if (!method_exists($field, 'getFieldLayout')) {
			return "{{ {$ref} }}";
		}

		$parts = [];

		foreach ($field->getFieldLayout()->getCustomFields() as $subField) {
			$parts[] = $this->getFieldSnippet($subField, $ref, $depth + 1);
		}

		return $parts !== [] ? implode("\n\n", $parts) : "{# {$ref} has no fields #}";
	}

	private function assets(fields\Assets $field, string $ref, string $n): string
	{
		$imagesOnly = $field->restrictFiles && $field->allowedKinds === ['image'];

		if ($imagesOnly) {
			return $this->relation(
				$field, $ref, "image{$n}", "images{$n}",
				'<img src="{{ ITEM.url }}" alt="{{ ITEM.alt ?: ITEM.title }}" width="{{ ITEM.width }}" height="{{ ITEM.height }}">',
				false
			);
		}

		return $this->relation(
			$field, $ref, "asset{$n}", "assets{$n}",
			'<a href="{{ ITEM.url }}">{{ ITEM.title }}</a>'
		);
	}

	/**
	 * Output for relation fields. One related element gets an `if`, more get a loop.
	 */
	private function relation(
		fields\BaseRelationField $field,
		string $ref,
		string $item,
		string $items,
		string $markup,
		bool $asList = true,
	): string {
		$markup = str_replace('ITEM', $item, $markup);

		if ($field->maxRelations === 1) {
			return $this->join([
				"{% set {$item} = {$ref}.eagerly().one() %}",
				"{% if {$item} %}",
				"\t{$markup}",
				'{% endif %}',
			]);
		}

		if (!$asList) {
			return $this->join([
				"{% for {$item} in {$ref}.eagerly().all() %}",
				"\t{$markup}",
				'{% endfor %}',
			]);
		}

		return $this->join([
			"{% set {$items} = {$ref}.eagerly().all() %}",
			"{% if {$items}|length %}",
			"\t<ul>",
			"\t\t{% for {$item} in {$items} %}",
			"\t\t\t<li>{$markup}</li>",
			"\t\t{% endfor %}",
			"\t</ul>",
			'{% endif %}',
		]);
	}

	private function table(fields\Table $field, string $ref, string $n): string
	{
		$row = "row{$n}";
		$headings = [];
		$cells = [];

		foreach ($field->columns as $key => $column) {
			$handle = ($column['handle'] ?? '') ?: $key;
			$heading = ($column['heading'] ?? '') ?: $handle;
			$headings[] = "\t\t\t\t<th>" . htmlspecialchars($heading, ENT_QUOTES) . '</th>';
			$cells[] = "\t\t\t\t\t<td>{{ {$row}.{$handle} }}</td>";
		}

		return $this->join([
			"{% if {$ref}|length %}",
			"\t<table>",
			"\t\t<thead>",
			"\t\t\t<tr>",
			...$headings,
			"\t\t\t</tr>",
			"\t\t</thead>",
			"\t\t<tbody>",
			"\t\t\t{% for {$row} in {$ref} %}",
			"\t\t\t\t<tr>",
			...$cells,
			"\t\t\t\t</tr>",
			"\t\t\t{% endfor %}",
			"\t\t</tbody>",
			"\t</table>",
			'{% endif %}',
		]);
	}

	private function date(fields\Date $field, string $ref): string
	{
		$format = match (true) {
			$field->showDate && $field->showTime => "{$this->dateFormat}, H:i",
			$field->showTime => 'H:i',
			default => $this->dateFormat,
		};

		return $this->guarded(
			$ref,
			"<time datetime=\"{{ {$ref}|atom }}\">{{ {$ref}|date('{$format}') }}</time>"
		);
	}

	// Entry type bodies
	// -------------------------------------------------------------------------

	/**
	 * Fields for a list of entry types. More than one type gets a switch on the
	 * entry type handle.
	 *
	 * @param EntryType[] $entryTypes
	 */
	private function entryTypesBody(array $entryTypes, string $var, int $depth, bool $withTitle = false): string
	{
		$entryTypes = array_values($entryTypes);

		if (count($entryTypes) === 0) {
			return '';
		}

		if (count($entryTypes) === 1) {
			return $this->entryTypeFields($entryTypes[0], $var, $depth, $withTitle);
		}

		$lines = ["{% switch {$var}.type.handle %}"];

		foreach ($entryTypes as $entryType) {
			$fields = $this->entryTypeFields($entryType, $var, $depth, $withTitle);
			$lines[] = "\t{% case '{$entryType->handle}' %}";
			$lines[] = $this->indent($fields !== '' ? $fields : '{# No fields #}', 2);
		}

		$lines[] = '{% endswitch %}';

		return $this->join($lines);
	}

	private function entryTypeFields(EntryType $entryType, string $var, int $depth, bool $withTitle): string
	{
		$parts = [];

		if ($withTitle && $entryType->hasTitleField) {
			$parts[] = "<h3>{{ {$var}.title }}</h3>";
		}

		$layout = $entryType->getFieldLayout();

		foreach ($layout->getCustomFields() as $field) {
			$parts[] = $this->getFieldSnippet($field, $var, $depth);
		}

		return implode("\n\n", $parts);
	}

	// Helpers
	// -------------------------------------------------------------------------

	private function sectionHasUrls(Section $section): bool
	{
		foreach ($section->getSiteSettings() as $siteSettings) {
			if ($siteSettings->hasUrls) {
				return true;
			}
		}

		return false;
	}

	private function guarded(string $condition, string $output): string
	{
		return $this->join([
			"{% if {$condition} %}",
			"\t{$output}",
			'{% endif %}',
		]);
	}

	private function tooDeep(string $ref): string
	{
		return "{# {$ref} is nested too deeply to expand here. Copy its own snippet from the Fields page. #}";
	}

	/**
	 * Joins lines, dropping nulls so optional lines can be left out inline.
	 *
	 * @param array<string|null> $lines
	 */
	private function join(array $lines): string
	{
		return implode("\n", array_filter($lines, fn(?string $line): bool => $line !== null));
	}

	private function indent(string $code, int $levels = 1): string
	{
		$pad = str_repeat("\t", $levels);
		$lines = explode("\n", $code);

		return implode("\n", array_map(fn($line): string => $line === '' ? '' : $pad . $line, $lines));
	}

	private function commentSafe(string $text): string
	{
		return str_replace(['{#', '#}'], '', $text);
	}
}
