<?php

declare(strict_types=1);

namespace Antiseptikk\Tests;

use Antiseptikk\Encore;
use PHPUnit\Framework\TestCase;

final class EncoreTest extends TestCase
{
    private Encore $encore;

    protected function setUp(): void
    {
        $this->encore = new Encore('build', '1.0.0', 'https://example.com', '/theme');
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
