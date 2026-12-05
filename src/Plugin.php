<?php

namespace fantasticmachine\twigsnippets;

use Craft;
use craft\base\Plugin as BasePlugin;
use craft\helpers\Cp;
use craft\web\View;
use fantasticmachine\twigsnippets\services\SnippetGenerator;
use fantasticmachine\twigsnippets\web\assets\snippets\SnippetsAsset;
use yii\base\Event;

/**
 * Twig Snippets
 *
 * Adds "copy Twig snippet" buttons in the control panel: next to each section's and
 * entry type's name and each field's handle in the settings tables, in an entry
 * type's field layout designer (for each field and for the whole entry type), and
 * on each field in entry edit forms.
 *
 * @property-read SnippetGenerator $generator
 */
class Plugin extends BasePlugin
{
	public string $schemaVersion = '1.0.0';

	/**
	 * Control panel paths we decorate, mapped to the snippet set they use.
	 */
	private const PAGES = [
		'settings/sections' => 'sections',
		'settings/entry-types' => 'entryTypes',
		'settings/fields' => 'fields',
	];

	private bool $registered = false;

	/**
	 * @return array<string, mixed>
	 */
	public static function config(): array
	{
		return [
			'components' => [
				'generator' => SnippetGenerator::class,
			],
		];
	}

	public function init(): void
	{
		parent::init();

		Craft::$app->onInit(function(): void {
			$request = Craft::$app->getRequest();

			if ($request->getIsConsoleRequest() || !$request->getIsCpRequest()) {
				return;
			}

			Event::on(
				View::class,
				View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE,
				function(): void {
					$this->registerSnippets();
				}
			);
		});
	}

	private function registerSnippets(): void
	{
		if ($this->registered) {
			return;
		}

		if (!Craft::$app->getUser()->getIsAdmin()) {
			return;
		}

		$path = implode('/', Craft::$app->getRequest()->getSegments());
		$type = self::PAGES[$path] ?? null;
		$entryTypeId = null;

		// Entry type edit page: settings/entry-types/123 or settings/entry-types/new
		if ($type === null && preg_match('#^settings/entry-types/(\d+|new)$#', $path, $matches)) {
			$type = 'fieldLayout';
			$entryTypeId = $matches[1] === 'new' ? null : (int)$matches[1];
		}

		// Entries: edit pages, and the entries index, where entries open in slideouts
		if ($type === null && preg_match('#^(content/)?entries(/|$)#', $path)) {
			$type = 'entryForm';
		}

		if ($type === null) {
			return;
		}

		$this->registered = true;

		$entryType = $entryTypeId ? Craft::$app->getEntries()->getEntryTypeById($entryTypeId) : null;

		$snippets = match ($type) {
			'sections' => $this->generator->getSectionSnippets(),
			'entryTypes' => $this->generator->getEntryTypeSnippets(),
			'fields' => $this->generator->getFieldSnippets(),
			'fieldLayout' => $this->generator->getFieldLayoutSnippets($entryType),
			'entryForm' => $this->generator->getEntryFormSnippets(),
		};

		$view = Craft::$app->getView();
		$view->registerAssetBundle(SnippetsAsset::class);
		$view->registerTranslations('twig-snippets', [
			'Copy Twig snippet',
			'Copy Twig snippet for {handle}',
			'Copy Twig for all fields',
			'snippet',
			'all fields snippet',
			'Copy a Twig snippet for all fields in {name}',
			'Copy Twig for this section',
			'Copy a Twig snippet for the {name} section',
			'Twig snippet for {handle} copied to clipboard.',
			'Couldn’t copy the snippet. Check your browser’s clipboard permissions.',
		]);
		$view->registerJsWithVars(
			fn($config): string => "window.TwigSnippets = $config;",
			[[
				'type' => $type,
				// Craft's own icons, for the buttons
				'icons' => [
					'snippet' => Cp::iconSvg('brackets-curly'),
					'copied' => Cp::iconSvg('check'),
				],
				// Cast so an empty set encodes as {} rather than [].
				'snippets' => (object)$snippets,
				// On an entry type's edit page, every field in its layout. Not for new
				// entry types, which have no saved layout yet.
				'entryType' => $entryType ? [
					'handle' => $entryType->handle,
					'name' => $entryType->name,
					'snippet' => $this->generator->getEntryTypeSnippet($entryType),
				] : null,
			]],
			View::POS_HEAD
		);
	}
}
