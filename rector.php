<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
	->withPaths([
		__DIR__ . '/src',
	])
	->withPhpSets()
	->withPreparedSets(
		deadCode: true,
		codeQuality: true,
		typeDeclarations: true,
	)
	->withSkip([
		// Prefer `=== null` over `!$x instanceof Foo` for nullable objects.
		ExplicitNullableObjectInstanceRector::class,
	]);
