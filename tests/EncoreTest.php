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

        $encore->getAssets('app', 'front', []);
    }

    public function testMissingEntrypointsFileErrorShowsPathWithoutDoubleSlash(): void
    {
        $encore = new Encore('build', '1.0.0', 'https://example.com', $this->themePath);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(sprintf('Entrypoint %s/build/entrypoints.json does not exist.', $this->themePath));

        $encore->getEntrypoint('app');
    }

    public function testMissingManifestFileErrorShowsPathWithoutDoubleSlash(): void
    {
        $encore = new Encore('build', '1.0.0', 'https://example.com', $this->themePath);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(sprintf('Manifest %s/build/manifest.json does not exist.', $this->themePath));

        $encore->getManifest('app');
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
}
