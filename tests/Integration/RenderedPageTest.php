<?php

declare(strict_types=1);

namespace Antiseptikk\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Runs against the WordPress sites started by wp-env (see .wp-env.json).
 */
final class RenderedPageTest extends TestCase
{
    private const BUILD = '/wp-content/encore-fixture/build/';

    private const DEV_SERVER = 'http://localhost:8080/wp-content/encore-fixture/build/';

    public function testEntryPointScriptAndStyleArePrintedUnderTheStableHandle(): void
    {
        $page = $this->page('app');

        self::assertSame(
            $this->testsUrl() . self::BUILD . 'app.abc123.js?ver=2.0.0',
            $this->attribute($page, 'encore_app-js', 'src'),
        );
        self::assertSame(
            $this->testsUrl() . self::BUILD . 'app.789abc.css?ver=2.0.0',
            $this->attribute($page, 'encore_app-css', 'href'),
        );
    }

    public function testPrintedScriptUrlIsServed(): void
    {
        $src = $this->attribute($this->page('app'), 'encore_app-js', 'src');

        self::assertSame(200, $this->request($src)['status']);
    }

    public function testRuntimeIsPrintedBeforeTheEntryPointScript(): void
    {
        $body = $this->page('app')['body'];

        self::assertLessThan(strpos($body, 'app.abc123.js'), strpos($body, 'runtime.def456.js'));
    }

    public function testChunkSharedByTwoEntryPointsIsPrintedOnce(): void
    {
        $body = $this->page('two-entries')['body'];

        self::assertSame(1, substr_count($body, self::BUILD . 'runtime.def456.js?ver='));
        self::assertSame(1, substr_count($body, self::BUILD . 'admin.111aaa.js?ver='));
    }

    public function testDataLocalizedOnTheEntryPointHandleIsPrinted(): void
    {
        self::assertStringContainsString('var encoreData', $this->page('app')['body']);
    }

    public function testNoIntegrityAttributeWithoutHashesInTheBuild(): void
    {
        self::assertSame('', $this->attribute($this->page('app'), 'encore_app-js', 'integrity'));
    }

    public function testScriptAndStyleTagsCarryTheIntegrityHashOfTheBuild(): void
    {
        $page = $this->page('integrity');

        self::assertSame($this->hash('app.abc123.js'), $this->attribute($page, 'encore_app-js', 'integrity'));
        self::assertSame('anonymous', $this->attribute($page, 'encore_app-js', 'crossorigin'));
        self::assertSame($this->hash('app.789abc.css'), $this->attribute($page, 'encore_app-css', 'integrity'));
        self::assertSame('anonymous', $this->attribute($page, 'encore_app-css', 'crossorigin'));
    }

    public function testInlineScriptOfTheHandleCarriesNoIntegrityAttribute(): void
    {
        $page = $this->page('integrity');

        self::assertStringContainsString('var encoreData', $page['body']);
        self::assertSame('', $this->attribute($page, 'encore_app-js-extra', 'integrity'));
    }

    public function testIntegrityCanBeDisabled(): void
    {
        self::assertSame('', $this->attribute($this->page('integrity-off'), 'encore_app-js', 'integrity'));
    }

    public function testDevServerBuildIsLoadedFromTheDevServer(): void
    {
        $page = $this->page('dev-server');

        self::assertSame(self::DEV_SERVER . 'app.js?ver=2.0.0', $this->attribute($page, 'encore_app-js', 'src'));
        self::assertSame(self::DEV_SERVER . 'app.css?ver=2.0.0', $this->attribute($page, 'encore_app-css', 'href'));
    }

    public function testDevServerChunkSharedByTwoEntryPointsIsPrintedOnce(): void
    {
        $body = $this->page('dev-server')['body'];

        self::assertSame(1, substr_count($body, self::DEV_SERVER . 'runtime.js?ver='));
        self::assertLessThan(strpos($body, self::DEV_SERVER . 'app.js'), strpos($body, self::DEV_SERVER . 'runtime.js'));
    }

    public function testDataLocalizedOnTheEntryPointHandleIsPrintedWithADevServerBuild(): void
    {
        self::assertStringContainsString('var encoreData', $this->page('dev-server')['body']);
    }

    public function testMissingBuildDoesNotBreakThePageWhenWpDebugIsOff(): void
    {
        $page = $this->page('missing-build');

        self::assertSame(200, $page['status']);
        self::assertStringContainsString('</html>', $page['body']);
        self::assertStringNotContainsString('encore_app-js', $page['body']);
    }

    public function testMissingBuildInterruptsThePageWhenWpDebugIsOn(): void
    {
        self::assertStringNotContainsString('</html>', $this->page('missing-build', $this->developmentUrl())['body']);
    }

    public function testMissingBuildInterruptsThePageInStrictMode(): void
    {
        self::assertStringNotContainsString('</html>', $this->page('missing-build-strict')['body']);
    }

    public function testMissingBuildDoesNotBreakThePageInLenientModeEvenWithWpDebugOn(): void
    {
        self::assertStringContainsString('</html>', $this->page('missing-build-lenient', $this->developmentUrl())['body']);
    }

    private function testsUrl(): string
    {
        return rtrim((string) (getenv('WP_ENV_TESTS_URL') ?: 'http://localhost:8889'), '/');
    }

    private function developmentUrl(): string
    {
        return rtrim((string) (getenv('WP_ENV_DEVELOPMENT_URL') ?: 'http://localhost:8888'), '/');
    }

    /**
     * @return array{status: int, body: string}
     */
    private function page(string $scenario, ?string $baseUrl = null): array
    {
        return $this->request(($baseUrl ?? $this->testsUrl()) . '/?encore_scenario=' . $scenario);
    }

    /**
     * @return array{status: int, body: string}
     */
    private function request(string $url): array
    {
        $stream = @fopen($url, 'r', false, stream_context_create([
            'http' => [
                'ignore_errors' => true,
                'timeout' => 30,
            ],
        ]));

        if ($stream === false) {
            self::fail(sprintf('%s is not reachable. Start the sites with "npm run env:start".', $url));
        }

        $body = (string) stream_get_contents($stream);
        $headers = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        fclose($stream);

        $status = 0;
        foreach (\is_array($headers) ? $headers : [] as $header) {
            if (\is_string($header) && preg_match('#^HTTP/\S+ (\d{3})#', $header, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        return [
            'status' => $status,
            'body' => $body,
        ];
    }

    /**
     * @param array{status: int, body: string} $page
     */
    private function attribute(array $page, string $id, string $attribute): string
    {
        $document = new \DOMDocument();
        @$document->loadHTML($page['body']);
        $element = $document->getElementById($id);

        if ($element === null) {
            self::fail(sprintf('No element with id "%s" in the page (HTTP %d).', $id, $page['status']));
        }

        return $element->getAttribute($attribute);
    }

    private function hash(string $file): string
    {
        $content = (string) file_get_contents(__DIR__ . '/fixture/theme/build-integrity/' . $file);

        return 'sha384-' . base64_encode(hash('sha384', $content, true));
    }
}
