<?php

declare(strict_types=1);

namespace Antiseptikk\Tests;

use Antiseptikk\Encore;
use PHPUnit\Framework\TestCase;

final class EncoreTest extends TestCase
{
    private const INTEGRITY = [
        '/build/main.def456.js' => 'sha384-MAIN',
        '/build/main.789abc.css' => 'sha384-CSS',
    ];

    private Encore $encore;

    private string $errorLog;

    private string $previousErrorLog;

    private string $themePath;

    protected function setUp(): void
    {
        $this->encore = new Encore('build', '1.0.0', 'https://example.com', '/theme');

        WpCalls::reset();
        $this->errorLog = (string) tempnam(sys_get_temp_dir(), 'encore-log');
        $this->previousErrorLog = (string) ini_set('error_log', $this->errorLog);
        $this->themePath = sys_get_temp_dir() . '/wordpress-encore-' . uniqid();
        mkdir($this->themePath . '/build', 0777, true);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousErrorLog);
        unlink($this->errorLog);
        @unlink($this->themePath . '/build/entrypoints.json');
        rmdir($this->themePath . '/build');
        rmdir($this->themePath);
    }

    public function testUnknownEntryPointErrorNamesItAndListsAvailableOnes(): void
    {
        file_put_contents(
            $this->themePath . '/build/entrypoints.json',
            '{"entrypoints":{"main":{"js":["/build/main.js"]},"admin":{"js":["/build/admin.js"]}}}',
        );
        $encore = new Encore('build', '1.0.0', 'https://example.com', $this->themePath);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Entry point "front" not found in entrypoints.json. Available entry points: main, admin.');

        $encore->getAssets('front');
    }

    public function testMissingEntrypointsFileErrorShowsPathWithoutDoubleSlash(): void
    {
        $encore = new Encore('build', '1.0.0', 'https://example.com', $this->themePath);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(sprintf('Entrypoint %s/build/entrypoints.json does not exist.', $this->themePath));

        $encore->getEntrypoint();
    }

    public function testEntryFilesGetAHandleThatDoesNotDependOnTheirHashedName(): void
    {
        $this->writeEntrypoints();

        $this->themeEncore()->register('main');

        self::assertSame(
            ['wp_register_script', 'encore_main', 'https://example.com/build/main.def456.js', ['encore_/build/runtime.abc123.js'], '1.0.0', true],
            WpCalls::to('wp_register_script')[1],
        );
        self::assertSame(
            ['wp_register_style', 'encore_main', 'https://example.com/build/main.789abc.css', [], '1.0.0', 'all'],
            WpCalls::to('wp_register_style')[0],
        );
    }

    public function testChunkSharedByTwoEntryPointsKeepsTheSameHandle(): void
    {
        $this->writeEntrypoints();
        $encore = $this->themeEncore();

        $main = $encore->register('main');
        $admin = $encore->register('admin');

        self::assertSame('encore_/build/runtime.abc123.js', $main['js'][0]['handle']);
        self::assertSame($main['js'][0]['handle'], $admin['js'][0]['handle']);
        self::assertSame('encore_admin', $admin['js'][1]['handle']);
    }

    public function testGetHandleReturnsTheEntryFileHandle(): void
    {
        self::assertSame('encore_main', $this->encore->getHandle('main'));
    }

    public function testHandlePrefixIsConfigurable(): void
    {
        $encore = new Encore('build', '1.0.0', 'https://example.com', '/theme', 'my_plugin');

        self::assertSame('my_plugin_main', $encore->getHandle('main'));
    }

    public function testEnqueueWithoutConfigEnqueuesScriptsAndStyles(): void
    {
        $this->writeEntrypoints();

        $this->themeEncore()->enqueue('main');

        self::assertSame(
            [['wp_enqueue_script', 'encore_/build/runtime.abc123.js'], ['wp_enqueue_script', 'encore_main']],
            WpCalls::to('wp_enqueue_script'),
        );
        self::assertSame([['wp_enqueue_style', 'encore_main']], WpCalls::to('wp_enqueue_style'));
    }

    public function testRelativeAssetIsPrefixedWithRootUrl(): void
    {
        self::assertSame('https://example.com/build/app.js', $this->encore->getUrl('/build/app.js'));
    }

    public function testLocalhostDevServerUrlIsReturnedUnchanged(): void
    {
        self::assertSame('http://localhost:8080/build/app.js', $this->encore->getUrl('http://localhost:8080/build/app.js'));
    }

    public function testDevServerUrlOnAnotherHostIsReturnedUnchanged(): void
    {
        self::assertSame('https://site.test:8080/build/app.js', $this->encore->getUrl('https://site.test:8080/build/app.js'));
    }

    public function testProtocolRelativeUrlIsReturnedUnchanged(): void
    {
        self::assertSame('//cdn.example.org/build/app.js', $this->encore->getUrl('//cdn.example.org/build/app.js'));
    }

    public function testRelativeAssetNamedAfterLocalhostIsPrefixedWithRootUrl(): void
    {
        self::assertSame('https://example.com/build/localhost.js', $this->encore->getUrl('/build/localhost.js'));
    }

    public function testDevServerBuildIsRegisteredWithTheDevServerUrls(): void
    {
        file_put_contents($this->themePath . '/build/entrypoints.json', json_encode([
            'entrypoints' => [
                'main' => [
                    'js' => ['http://localhost:8080/build/runtime.js', 'http://localhost:8080/build/main.js'],
                    'css' => ['http://localhost:8080/build/main.css'],
                ],
            ],
        ]));

        $this->themeEncore()->register('main');

        self::assertSame(
            [
                ['wp_register_script', 'encore_http://localhost:8080/build/runtime.js', 'http://localhost:8080/build/runtime.js', [], '1.0.0', true],
                ['wp_register_script', 'encore_main', 'http://localhost:8080/build/main.js', ['encore_http://localhost:8080/build/runtime.js'], '1.0.0', true],
            ],
            WpCalls::to('wp_register_script'),
        );
        self::assertSame(
            [['wp_register_style', 'encore_main', 'http://localhost:8080/build/main.css', [], '1.0.0', 'all']],
            WpCalls::to('wp_register_style'),
        );
    }

    public function testMissingBuildThrowsInStrictMode(): void
    {
        $encore = new Encore('build', '1.0.0', 'https://example.com', $this->themePath, strict: true);

        $this->expectException(\LogicException::class);

        $encore->enqueue('main');
    }

    public function testMissingBuildRegistersNothingOutsideStrictMode(): void
    {
        $encore = new Encore('build', '1.0.0', 'https://example.com', $this->themePath, strict: false);

        self::assertSame(['css' => [], 'js' => []], $encore->enqueue('main'));
        self::assertSame([], WpCalls::to('wp_register_script'));
        self::assertSame([], WpCalls::to('wp_enqueue_script'));
    }

    public function testMissingBuildIsLoggedOutsideStrictMode(): void
    {
        $encore = new Encore('build', '1.0.0', 'https://example.com', $this->themePath, strict: false);

        $encore->enqueue('main');

        self::assertStringContainsString(
            sprintf('Entrypoint %s/build/entrypoints.json does not exist.', $this->themePath),
            (string) file_get_contents($this->errorLog),
        );
    }

    public function testUnknownEntryPointRegistersNothingOutsideStrictMode(): void
    {
        $this->writeEntrypoints();
        $encore = new Encore('build', '1.0.0', 'https://example.com', $this->themePath, strict: false);

        self::assertSame(['css' => [], 'js' => []], $encore->enqueue('front'));
    }

    public function testStrictModeIsOffWhenWpDebugIsNotEnabled(): void
    {
        self::assertSame(['css' => [], 'js' => []], $this->themeEncore()->enqueue('main'));
    }

    public function testScriptTagGetsTheIntegrityHashOfItsFile(): void
    {
        $this->writeEntrypoints(self::INTEGRITY);
        $encore = $this->themeEncore();
        $encore->register('main');

        self::assertSame(
            '<script integrity="sha384-MAIN" crossorigin="anonymous" src="https://example.com/build/main.def456.js" id="encore_main-js"></script>',
            $encore->addIntegrityToTag('<script src="https://example.com/build/main.def456.js" id="encore_main-js"></script>', 'encore_main'),
        );
    }

    public function testInlineScriptPrintedWithTheHandleIsLeftUntouched(): void
    {
        $this->writeEntrypoints(self::INTEGRITY);
        $encore = $this->themeEncore();
        $encore->register('main');

        self::assertSame(
            '<script id="encore_main-js-extra">var data = {};</script>' . "\n"
            . '<script integrity="sha384-MAIN" crossorigin="anonymous" src="/build/main.def456.js"></script>',
            $encore->addIntegrityToTag(
                '<script id="encore_main-js-extra">var data = {};</script>' . "\n" . '<script src="/build/main.def456.js"></script>',
                'encore_main',
            ),
        );
    }

    public function testStyleTagGetsTheIntegrityHashOfItsFile(): void
    {
        $this->writeEntrypoints(self::INTEGRITY);
        $encore = $this->themeEncore();
        $encore->register('main');

        self::assertSame(
            '<link integrity="sha384-CSS" crossorigin="anonymous" rel="stylesheet" href="/build/main.789abc.css" />',
            $encore->addIntegrityToTag('<link rel="stylesheet" href="/build/main.789abc.css" />', 'encore_main'),
        );
    }

    public function testTagOfAnotherHandleIsLeftUntouched(): void
    {
        $this->writeEntrypoints(self::INTEGRITY);
        $encore = $this->themeEncore();
        $encore->register('main');

        self::assertSame('<script src="/jquery.js"></script>', $encore->addIntegrityToTag('<script src="/jquery.js"></script>', 'jquery'));
    }

    public function testIntegrityCanBeDisabled(): void
    {
        $this->writeEntrypoints(self::INTEGRITY);
        $encore = $this->themeEncore();
        $encore->register('main', ['integrity' => false]);

        self::assertSame('<script src="/build/main.def456.js"></script>', $encore->addIntegrityToTag('<script src="/build/main.def456.js"></script>', 'encore_main'));
        self::assertSame([], WpCalls::to('add_filter'));
    }

    public function testTagFiltersAreAddedOnceWhenTheBuildHasIntegrityHashes(): void
    {
        $this->writeEntrypoints(self::INTEGRITY);
        $encore = $this->themeEncore();
        $encore->register('main');
        $encore->register('admin');

        self::assertSame(
            [
                ['add_filter', 'script_loader_tag', [$encore, 'addIntegrityToTag'], 10, 2],
                ['add_filter', 'style_loader_tag', [$encore, 'addIntegrityToTag'], 10, 2],
            ],
            WpCalls::to('add_filter'),
        );
    }

    public function testNoTagFilterIsAddedWhenTheBuildHasNoIntegrityHashes(): void
    {
        $this->writeEntrypoints();

        $this->themeEncore()->register('main');

        self::assertSame([], WpCalls::to('add_filter'));
    }

    private function themeEncore(): Encore
    {
        return new Encore('build', '1.0.0', 'https://example.com', $this->themePath);
    }

    /**
     * @param array<string, string> $integrity
     */
    private function writeEntrypoints(array $integrity = []): void
    {
        file_put_contents($this->themePath . '/build/entrypoints.json', json_encode([
            'integrity' => $integrity,
            'entrypoints' => [
                'main' => [
                    'js' => ['/build/runtime.abc123.js', '/build/main.def456.js'],
                    'css' => ['/build/main.789abc.css'],
                ],
                'admin' => [
                    'js' => ['/build/runtime.abc123.js', '/build/admin.123def.js'],
                ],
            ],
        ]));
    }
}
