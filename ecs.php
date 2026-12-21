<?php

declare(strict_types=1);

use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withSets([__DIR__ . '/vendor/antiseptikk/dev-kit/ecs.php'])
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withSpacing(lineEnding: "\n");
