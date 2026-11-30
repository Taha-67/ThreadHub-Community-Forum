<?php

declare(strict_types=1);

use ThreadHub\Config;
use ThreadHub\Http\Response;
use ThreadHub\Security\Csrf;
use ThreadHub\Security\Escape;
use ThreadHub\Services\MediaService;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return Escape::html($value);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('app_url')) {
    function app_url(string $relativePath = '', array $query = []): string
    {
        /** @var Config|null $cfg */
        $cfg = $GLOBALS['threadhub_config'] ?? null;
        if (!$cfg instanceof Config) {
            $cfg = new Config();
        }
        return Response::appUrl($cfg, $relativePath, $query);
    }
}

if (!function_exists('media_url')) {
    function media_url(?string $path, ?string $kind = null): ?string
    {
        /** @var Config|null $cfg */
        $cfg = $GLOBALS['threadhub_config'] ?? null;
        if (!$cfg instanceof Config) {
            $cfg = new Config();
        }
        return MediaService::publicUrl($cfg, $path, $kind);
    }
}
