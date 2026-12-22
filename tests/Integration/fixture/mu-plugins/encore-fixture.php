<?php

declare(strict_types=1);

use Antiseptikk\Encore;

require_once WP_CONTENT_DIR . '/encore-src/Encore.php';

add_action('wp_enqueue_scripts', static function (): void {
    $scenario = $_GET['encore_scenario'] ?? null;

    $encore = static fn (string $outputPath, ?bool $strict = null): Encore => new Encore(
        $outputPath,
        '2.0.0',
        home_url(),
        WP_CONTENT_DIR . '/encore-fixture',
        'encore',
        $strict,
    );

    switch ($scenario) {
        case 'app':
            $build = $encore('build');
            $build->enqueue('app');
            wp_localize_script($build->getHandle('app'), 'encoreData', ['localized' => true]);

            break;
        case 'two-entries':
            $build = $encore('build');
            $build->enqueue('app');
            $build->enqueue('admin');

            break;
        case 'integrity':
            $build = $encore('build-integrity');
            $build->enqueue('app');
            wp_localize_script($build->getHandle('app'), 'encoreData', ['localized' => true]);

            break;
        case 'integrity-off':
            $encore('build-integrity')->enqueue('app', ['integrity' => false]);

            break;
        case 'dev-server':
            $build = $encore('build-dev-server');
            $build->enqueue('app');
            $build->enqueue('admin');
            wp_localize_script($build->getHandle('app'), 'encoreData', ['localized' => true]);

            break;
        case 'missing-build':
            $encore('missing')->enqueue('app');

            break;
        case 'missing-build-strict':
            $encore('missing', true)->enqueue('app');

            break;
        case 'missing-build-lenient':
            $encore('missing', false)->enqueue('app');

            break;
    }
});
