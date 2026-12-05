<?php

declare(strict_types=1);

namespace fantasticmachine\twigsnippets\events;

use craft\base\FieldInterface;
use yii\base\Event;

/**
 * Lets other plugins and modules supply the snippet for a field type.
 *
 * Set `$snippet` to a string to use it in place of the built-in output.
 */
class DefineFieldSnippetEvent extends Event
{
	/**
	 * The field the snippet is for. Its handle reflects any override set in
	 * the field layout.
	 */
	public FieldInterface $field;

	/**
	 * The Twig variable that holds the element, e.g. `entry` or `block2`.
	 */
	public string $variable = 'entry';

	/**
	 * How deeply nested the field is. 0 for a top-level field.
	 */
	public int $depth = 0;

	/**
	 * The snippet to use. Leave as null to fall back to the built-in output.
	 */
	public ?string $snippet = null;
}
