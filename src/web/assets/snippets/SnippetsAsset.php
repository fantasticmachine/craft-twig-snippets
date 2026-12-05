<?php

declare(strict_types=1);

namespace fantasticmachine\twigsnippets\web\assets\snippets;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;

class SnippetsAsset extends AssetBundle
{
	public function init(): void
	{
		$this->sourcePath = __DIR__ . '/dist';
		$this->depends = [
			CpAsset::class,
		];
		$this->js = [
			'snippets.js',
		];
		$this->css = [
			'snippets.css',
		];

		parent::init();
	}
}
