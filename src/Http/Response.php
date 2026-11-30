<?php

declare(strict_types=1);

namespace ThreadHub\Http;

use ThreadHub\Config;

final class Response
{
    private static bool $noCacheNoReferrer = false;

    public static function sendSecurityHeaders(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: ' . (self::$noCacheNoReferrer ? 'no-referrer' : 'strict-origin-when-cross-origin'));
        header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
        if (self::$noCacheNoReferrer) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }
    }

    /**
     * Enforce strict Referrer-Policy: no-referrer and non-cacheable headers
     * for sensitive token flows such as forgot-password and reset-password.
     */
    public static function sendNoCacheNoReferrerHeaders(): void
    {
        self::$noCacheNoReferrer = true;
        self::sendSecurityHeaders();
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function json(array $payload, int $status = 200, array $extraHeaders = []): never
    {
        self::sendSecurityHeaders();
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            foreach ($extraHeaders as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        exit;
    }

    public static function redirect(string $url, int $status = 303): never
    {
        self::sendSecurityHeaders();
        if (!headers_sent()) {
            header('Location: ' . $url, true, $status);
        }
        exit;
    }

    public static function appUrl(Config $config, string $relativePath = '', array $query = []): string
    {
        $base = Request::basePath($config);
        $clean = ltrim($relativePath, '/');
        $url = $base . '/' . $clean;
        if ($clean === '') {
            $url = $base === '' ? '/' : $base . '/';
        }

        if ($query !== []) {
            $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
            if ($qs !== '') {
                $url .= (str_contains($url, '?') ? '&' : '?') . $qs;
            }
        }

        return $url;
    }

    /**
     * Prevent open redirects by allowing only local relative paths within the application.
     */
    public static function safeRedirectTarget(Config $config, ?string $candidate, string $fallbackRelative = 'index.php'): string
    {
        $fallback = self::appUrl($config, $fallbackRelative);
        if (!is_string($candidate)) {
            return $fallback;
        }

        $trimmed = trim($candidate);
        if ($trimmed === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $trimmed) === 1) {
            return $fallback;
        }

        // Allow strictly relative app paths without scheme, host, or protocol-relative prefix.
        if (str_starts_with($trimmed, '//')) {
            return $fallback;
        }

        $parsed = parse_url($trimmed);
        if (!is_array($parsed) || isset($parsed['scheme']) || isset($parsed['host']) || isset($parsed['user'])) {
            return $fallback;
        }

        $path = (string) ($parsed['path'] ?? '');
        if ($path === '') {
            return $fallback;
        }

        if (!str_starts_with($path, '/')) {
            return self::appUrl($config, ltrim($trimmed, '/'));
        }

        $base = Request::basePath($config);
        if ($base !== '' && !str_starts_with($path, $base . '/') && $path !== $base) {
            return $fallback;
        }

        return $trimmed;
    }
}
