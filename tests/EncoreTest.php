<?php

declare(strict_types=1);

namespace Antiseptikk\Tests;

use Antiseptikk\Encore;
use PHPUnit\Framework\TestCase;

final class EncoreTest extends TestCase
{
    private Encore $encore;

    private string $themePath;

    protected function setUp(): void
    {
        $this->encore = new Encore('build', '1.0.0', 'https://example.com', '/theme');

        $GLOBALS['wp_calls'] = [];
        $this->themePath = sys_get_temp_dir() . '/wordpress-encore-' . uniqid();
        mkdir($this->themePath . '/build', 0777, true);
    }

    protected function tearDown(): void
    {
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
            $this->wpCalls('wp_register_script')[1],
        );
        self::assertSame(
            ['wp_register_style', 'encore_main', 'https://example.com/build/main.789abc.css', [], '1.0.0', 'all'],
            $this->wpCalls('wp_register_style')[0],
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
            $this->wpCalls('wp_enqueue_script'),
        );
        self::assertSame([['wp_enqueue_style', 'encore_main']], $this->wpCalls('wp_enqueue_style'));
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

    private function themeEncore(): Encore
    {
        return new Encore('build', '1.0.0', 'https://example.com', $this->themePath);
    }

    private function writeEntrypoints(): void
    {
        file_put_contents($this->themePath . '/build/entrypoints.json', json_encode([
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

    /**
     * @return list<array<int, mixed>>
     */
    private function wpCalls(string $function): array
    {
        return array_values(array_filter(
            $GLOBALS['wp_calls'],
            static fn (array $call): bool => $call[0] === $function,
        ));
    }
}
