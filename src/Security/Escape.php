<?php

declare(strict_types=1);

namespace ThreadHub\Security;

final class Escape
{
    public static function html(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function attr(mixed $value): string
    {
        return self::html($value);
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Validate that a URL is safe for href/src output (only relative paths or http/https URLs).
     */
    public static function safeUrl(?string $url, string $fallback = '#'): string
    {
        if ($url === null) {
            return $fallback;
        }
        $trimmed = trim($url);
        if ($trimmed === '' || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return $fallback;
        }

        if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $scheme = parse_url($trimmed, PHP_URL_SCHEME);
        if (is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true)) {
            return $trimmed;
        }

        return $fallback;
    }
}
