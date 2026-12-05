<?php

declare(strict_types=1);

use craft\ecs\SetList;
use Symplify\EasyCodingStandard\Config\ECSConfig;

return static function(ECSConfig $ecsConfig): void {
	$ecsConfig->paths([
		__DIR__ . '/src',
		__DIR__ . '/ecs.php',
		__DIR__ . '/rector.php',
	]);

	$ecsConfig->parallel();

	$ecsConfig->sets([
		SetList::CRAFT_CMS_4,
	]);

	// Craft's set uses spaces; this project indents with tabs.
	$ecsConfig->indentation('tab');
};
