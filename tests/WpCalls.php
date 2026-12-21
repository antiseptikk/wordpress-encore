<?php

declare(strict_types=1);

namespace Antiseptikk\Tests;

final class WpCalls
{
    /** @var list<list<mixed>> */
    private static array $calls = [];

    /**
     * @param array<array-key, mixed> $arguments
     */
    public static function record(string $function, array $arguments): void
    {
        self::$calls[] = [$function, ...array_values($arguments)];
    }

    public static function reset(): void
    {
        self::$calls = [];
    }

    /**
     * @return list<list<mixed>>
     */
    public static function to(string $function): array
    {
        return array_values(array_filter(
            self::$calls,
            static fn (array $call): bool => $call[0] === $function,
        ));
    }
}
