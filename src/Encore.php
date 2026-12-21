<?php

declare(strict_types=1);

namespace Antiseptikk;

class Encore
{
    /**
     * Output path relative to the root of this plugin/theme.
     */
    private string $outputPath;

    private string $version = '';

    /**
     * Entrypoint cache to prevent multiple reading from filesystem.
     *
     * @var array<array-key, mixed>|null
     */
    private ?array $entryPointCache = null;

    /**
     * Root absolute path to the output directory. With forward slash.
     */
    private string $rootPath = '';

    /**
     * Origin prepended to the asset paths of entrypoints.json. Without trailing slash.
     */
    private string $rootUrl = '';

    private string $handlePrefix;

    public function __construct(
        string $outputPath,
        string $version,
        string $url,
        ?string $themePath = null,
        string $handlePrefix = 'encore',
    ) {
        $this->outputPath = $outputPath;
        $this->version = $version;
        $this->handlePrefix = $handlePrefix;

        if (!$themePath) {
            $themePath = \get_template_directory();
        }

        $this->rootPath = \trailingslashit($themePath) . $this->outputPath . '/';
        $this->rootUrl = $url;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{js: list<array{handle: string, url: string}>, css: list<array{handle: string, url: string}>}
     */
    public function register(string $entryPoint, array $config = []): array
    {
        $config = $this->normalizeAssetConfig($config);

        $assets = $this->getAssets($entryPoint, $config);

        $js_deps = [];
        $css_deps = [];

        foreach ($assets['js'] as $js) {
            \wp_register_script(
                $js['handle'],
                $js['url'],
                array_merge($config['js_dep'], $js_deps),
                $this->version,
                $config['in_footer'],
            );
            // The next one depends on this one
            $js_deps[] = $js['handle'];
        }

        foreach ($assets['css'] as $css) {
            \wp_register_style(
                $css['handle'],
                $css['url'],
                array_merge($config['css_dep'], $css_deps),
                $this->version,
                $config['media'],
            );
            // The next one depends on this one
            $css_deps[] = $css['handle'];
        }

        return $assets;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{js: list<array{handle: string, url: string}>, css: list<array{handle: string, url: string}>}
     */
    public function enqueue(string $entryPoint, array $config = []): array
    {
        $assets = $this->register($entryPoint, $config);

        foreach ($assets['js'] as $js) {
            \wp_enqueue_script($js['handle']);
        }

        foreach ($assets['css'] as $css) {
            \wp_enqueue_style($css['handle']);
        }

        return $assets;
    }

    /**
     * Handle of the entry point's own script and style. It does not change between builds.
     */
    public function getHandle(string $entryPoint): string
    {
        return $this->handlePrefix . '_' . $entryPoint;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{js: list<array{handle: string, url: string}>, css: list<array{handle: string, url: string}>}
     */
    public function getAssets(string $entryPoint, array $config = []): array
    {
        $config = $this->normalizeAssetConfig($config);

        $entrypoints = $this->getEntrypoint()['entrypoints'] ?? [];
        if (!\is_array($entrypoints) || !isset($entrypoints[$entryPoint])) {
            throw new \LogicException(sprintf(
                'Entry point "%s" not found in entrypoints.json. Available entry points: %s.',
                $entryPoint,
                implode(', ', array_keys(\is_array($entrypoints) ? $entrypoints : [])),
            ));
        }

        $files = (array) $entrypoints[$entryPoint];

        return [
            'css' => $config['css'] ? $this->describeFiles($entryPoint, (array) ($files['css'] ?? [])) : [],
            'js' => $config['js'] ? $this->describeFiles($entryPoint, (array) ($files['js'] ?? [])) : [],
        ];
    }

    public function getUrl(string $asset): string
    {
        if (preg_match('#^([a-z][a-z0-9+.-]*:)?//#i', $asset) === 1) {
            return $asset;
        }

        return $this->rootUrl . $asset;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{js: bool, css: bool, js_dep: list<string>, css_dep: list<string>, in_footer: bool|array<string, mixed>, media: string}
     */
    public function normalizeAssetConfig(array $config): array
    {
        /** @var array{js: bool, css: bool, js_dep: list<string>, css_dep: list<string>, in_footer: bool|array<string, mixed>, media: string} $normalized */
        $normalized = wp_parse_args(
            $config,
            [
                'js' => true,
                'css' => true,
                'js_dep' => [],
                'css_dep' => [],
                'in_footer' => true,
                'media' => 'all',
            ],
        );

        return $normalized;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getEntrypoint(): array
    {
        if ($this->entryPointCache !== null) {
            return $this->entryPointCache;
        }

        $filepath = $this->rootPath . 'entrypoints.json';

        if (!file_exists($filepath)) {
            throw new \LogicException(sprintf('Entrypoint %s does not exist.', $filepath));
        }

        $entrypoint = json_decode((string) file_get_contents($filepath), true);

        if (!\is_array($entrypoint)) {
            throw new \LogicException(sprintf('Invalid entrypoint file at %s. Either it is not valid JSON.', $filepath));
        }

        return $this->entryPointCache = $entrypoint;
    }

    /**
     * @param array<array-key, mixed> $paths
     *
     * @return list<array{handle: string, url: string}>
     */
    private function describeFiles(string $entryPoint, array $paths): array
    {
        $paths = array_values(array_filter($paths, '\is_string'));
        $entryFileIndex = \count($paths) - 1;
        $files = [];

        foreach ($paths as $index => $path) {
            $files[] = [
                // Only the last file gets the entry point handle: a shared chunk (runtime, vendors)
                // must keep the same handle across entry points, or WordPress loads it once per entry.
                'handle' => $index === $entryFileIndex ? $this->getHandle($entryPoint) : $this->handlePrefix . '_' . $path,
                'url' => $this->getUrl($path),
            ];
        }

        return $files;
    }
}
