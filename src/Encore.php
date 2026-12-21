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

    private bool $strict;

    /**
     * Integrity hashes of the registered files, by handle.
     *
     * @var array{script: array<string, string>, style: array<string, string>}
     */
    private array $integrity = [
        'script' => [],
        'style' => [],
    ];

    private bool $integrityFiltersAdded = false;

    /**
     * @param bool|null $strict Whether a missing or invalid build throws. Defaults to WP_DEBUG; when off,
     *                          the error is logged and nothing is registered.
     */
    public function __construct(
        string $outputPath,
        string $version,
        string $url,
        ?string $themePath = null,
        string $handlePrefix = 'encore',
        ?bool $strict = null,
    ) {
        $this->outputPath = $outputPath;
        $this->version = $version;
        $this->handlePrefix = $handlePrefix;
        $this->strict = $strict ?? (\defined('WP_DEBUG') && WP_DEBUG);

        if (!$themePath) {
            $themePath = \get_template_directory();
        }

        $this->rootPath = \trailingslashit($themePath) . $this->outputPath . '/';
        $this->rootUrl = $url;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{js: list<array{handle: string, url: string, integrity: string|null}>, css: list<array{handle: string, url: string, integrity: string|null}>}
     */
    public function register(string $entryPoint, array $config = []): array
    {
        $config = $this->normalizeAssetConfig($config);

        try {
            $assets = $this->getAssets($entryPoint, $config);
        } catch (\LogicException $exception) {
            if ($this->strict) {
                throw $exception;
            }

            error_log('wordpress-encore: ' . $exception->getMessage());

            return [
                'css' => [],
                'js' => [],
            ];
        }

        if ($config['integrity']) {
            $this->rememberIntegrity('script', $assets['js']);
            $this->rememberIntegrity('style', $assets['css']);
        }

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
     * @return array{js: list<array{handle: string, url: string, integrity: string|null}>, css: list<array{handle: string, url: string, integrity: string|null}>}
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
     * Callback of the script_loader_tag and style_loader_tag filters.
     */
    public function addIntegrityToTag(string $tag, string $handle): string
    {
        $isStyle = stripos($tag, '<link') !== false;
        $integrity = $this->integrity[$isStyle ? 'style' : 'script'][$handle] ?? null;

        if ($integrity === null) {
            return $tag;
        }

        // The pattern must keep requiring a src attribute: WordPress prints the inline scripts attached
        // to a handle in the same tag string, and an integrity attribute on those would block them.
        $pattern = $isStyle ? '/<link\b/i' : '/<script\b(?=[^>]*\ssrc=)/i';
        $attributes = sprintf(' integrity="%s" crossorigin="anonymous"', htmlspecialchars($integrity, \ENT_QUOTES));

        return preg_replace($pattern, '$0' . $attributes, $tag, 1) ?? $tag;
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
     * @return array{js: list<array{handle: string, url: string, integrity: string|null}>, css: list<array{handle: string, url: string, integrity: string|null}>}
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
        $integrity = (array) ($this->getEntrypoint()['integrity'] ?? []);

        return [
            'css' => $config['css'] ? $this->describeFiles($entryPoint, (array) ($files['css'] ?? []), $integrity) : [],
            'js' => $config['js'] ? $this->describeFiles($entryPoint, (array) ($files['js'] ?? []), $integrity) : [],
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
     * @return array{js: bool, css: bool, js_dep: list<string>, css_dep: list<string>, in_footer: bool|array<string, mixed>, media: string, integrity: bool}
     */
    public function normalizeAssetConfig(array $config): array
    {
        /** @var array{js: bool, css: bool, js_dep: list<string>, css_dep: list<string>, in_footer: bool|array<string, mixed>, media: string, integrity: bool} $normalized */
        $normalized = wp_parse_args(
            $config,
            [
                'js' => true,
                'css' => true,
                'js_dep' => [],
                'css_dep' => [],
                'in_footer' => true,
                'media' => 'all',
                'integrity' => true,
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
     * @param array<array-key, mixed> $integrity
     *
     * @return list<array{handle: string, url: string, integrity: string|null}>
     */
    private function describeFiles(string $entryPoint, array $paths, array $integrity): array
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
                'integrity' => \is_string($integrity[$path] ?? null) ? $integrity[$path] : null,
            ];
        }

        return $files;
    }

    /**
     * @param 'script'|'style' $type
     * @param list<array{handle: string, url: string, integrity: string|null}> $files
     */
    private function rememberIntegrity(string $type, array $files): void
    {
        foreach ($files as $file) {
            if ($file['integrity'] !== null) {
                $this->integrity[$type][$file['handle']] = $file['integrity'];
            }
        }

        if ($this->integrityFiltersAdded || ($this->integrity['script'] === [] && $this->integrity['style'] === [])) {
            return;
        }

        \add_filter('script_loader_tag', [$this, 'addIntegrityToTag'], 10, 2);
        \add_filter('style_loader_tag', [$this, 'addIntegrityToTag'], 10, 2);
        $this->integrityFiltersAdded = true;
    }
}
