# Twig Snippets for Craft CMS

Adds small **snippet** buttons, styled like Craft's handle buttons, that copy a Twig snippet to your clipboard:

- **Settings → Sections:** next to each section's name, copying an entry query for the section and all the fields in its entry types.
- **Settings → Entry Types:** next to each entry type's name, copying all of its fields.
- **Settings → Fields:** next to each field's handle, copying that field.
- **An entry type's edit page:** an **all fields snippet** button by the Field Layout heading, and a button on each field in the layout designer.
- **Entry edit forms:** a button in each field's heading, beside the field handle (if you show handles) or the label. This includes fields in Matrix entries and slideout editors.

Clicking a handle itself still copies the handle, as before.

## What gets copied

**Section:** an entry query plus a loop that outputs every field in the section's entry types. If the section has more than one entry type, the output is split with `{% switch entry.type.handle %}`. Singles get a `.one()` query and an `{% if entry %}` block.

**Entry type:** every field in that entry type's field layout, wrapped in a check on the entry type handle.

**Field:** markup suited to the field type, using `entry` as the variable.

| Field type | Output |
|---|---|
| Plain Text | `{{ entry.handle }}`, with `nl2br` if multi-line |
| Assets | `<img>` tags if the field only allows images, otherwise a list of links |
| Entries, Categories | List of links |
| Tags, Users | List of titles or names |
| Matrix | Loop over nested entries, with each entry type's fields |
| Content Block | Each nested field |
| Table | A `<table>` with a column per table column |
| Dropdown, Radio Buttons, Button Group | Selected option label |
| Checkboxes, Multi-select | List of selected option labels |
| Date, Time | Formatted date or time |
| Link | `<a>` with URL, label and target |
| Email | `mailto:` link |
| Lightswitch | `{% if %}` block |
| Color, Money, Country, Number | Formatted value |
| Anything else (CKEditor and so on) | `{{ entry.handle }}` |

Relation and Matrix fields use `.eagerly()`, so the snippets don't cause N+1 queries.

Field layout handle overrides are respected in section and entry type snippets, and in the field layout designer. In the designer, a field you've just dragged in gets a button straight away, but if you've also changed its handle, the button only shows after you save the entry type.

## Requirements

- Craft CMS 5.0 or later
- PHP 8.2 or later

Buttons only show for admins, since these settings pages are admin-only.

## Installation

Add the plugin to your project as a path repository while it's in development:

```json
"repositories": [
	{
		"type": "path",
		"url": "plugins/twig-snippets"
	}
]
```

Then:

```bash
composer require fantasticmachine/craft-twig-snippets
php craft plugin/install twig-snippets
```

## Adding snippets for other field types

Listen for `SnippetGenerator::EVENT_DEFINE_FIELD_SNIPPET` and set `$event->snippet`:

```php
use fantasticmachine\twigsnippets\events\DefineFieldSnippetEvent;
use fantasticmachine\twigsnippets\services\SnippetGenerator;
use yii\base\Event;

Event::on(
	SnippetGenerator::class,
	SnippetGenerator::EVENT_DEFINE_FIELD_SNIPPET,
	function(DefineFieldSnippetEvent $event) {
		if ($event->field instanceof \some\plugin\fields\VideoField) {
			$ref = $event->variable . '.' . $event->field->handle;
			$event->snippet = "{% if {$ref} %}\n\t{{ {$ref}.embed }}\n{% endif %}";
		}
	}
);
```

`$event->variable` is the element variable (`entry`, `block`, `block2` and so on) and `$event->depth` is how deeply the field is nested.

## Settings

The generator component has three public properties. Change them from a module, before the control panel renders:

```php
\fantasticmachine\twigsnippets\Plugin::getInstance()->generator->entriesLimit = 20;
```

| Property | Default | Use |
|---|---|---|
| `entriesLimit` | `10` | `.limit()` in channel and structure snippets |
| `dateFormat` | `'j F Y'` | Format for post dates and Date fields |
| `maxDepth` | `3` | How many levels of nested Matrix / Content Block fields to expand |

## How it works

On these pages, the plugin builds every snippet on the server and passes them to the page as a JavaScript object keyed by handle. A script watches the admin tables and the layout designer and adds the buttons: after the section or entry type name on those pages, and after any handle it recognises elsewhere (including handles inside Craft's own copy-to-clipboard button). Building the snippets up front means the copy happens straight from the click, which Safari requires for clipboard access.
