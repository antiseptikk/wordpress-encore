<?php

declare(strict_types=1);

use Antiseptikk\Tests\WpCalls;

require dirname(__DIR__) . '/vendor/autoload.php';

if (!function_exists('trailingslashit')) {
    function trailingslashit(string $value): string
    {
        return rtrim($value, '/\\') . '/';
    }
}

if (!function_exists('wp_parse_args')) {
    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $defaults
     *
     * @return array<string, mixed>
     */
    function wp_parse_args(array $args, array $defaults = []): array
    {
        return array_merge($defaults, $args);
    }
}

if (!function_exists('wp_register_script')) {
    function wp_register_script(mixed ...$arguments): void
    {
        WpCalls::record('wp_register_script', $arguments);
    }
}

if (!function_exists('wp_register_style')) {
    function wp_register_style(mixed ...$arguments): void
    {
        WpCalls::record('wp_register_style', $arguments);
    }
}

if (!function_exists('wp_enqueue_script')) {
    function wp_enqueue_script(mixed ...$arguments): void
    {
        WpCalls::record('wp_enqueue_script', $arguments);
    }
}

if (!function_exists('wp_enqueue_style')) {
    function wp_enqueue_style(mixed ...$arguments): void
    {
        WpCalls::record('wp_enqueue_style', $arguments);
    }
}

if (!function_exists('add_filter')) {
    function add_filter(mixed ...$arguments): void
    {
        WpCalls::record('add_filter', $arguments);
    }
}
