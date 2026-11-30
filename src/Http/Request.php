<?php

declare(strict_types=1);

namespace ThreadHub\Http;

use ThreadHub\Config;
use ThreadHub\MethodNotAllowedException;

final class Request
{
    /** @var array<string, mixed>|null */
    private static ?array $jsonBodyCache = null;

    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    public static function requireMethod(string|array $allowed): void
    {
        $list = is_array($allowed) ? array_map('strtoupper', $allowed) : [strtoupper($allowed)];
        if (!in_array(self::method(), $list, true)) {
            throw new MethodNotAllowedException($list);
        }
    }

    public static function wantsJson(): bool
    {
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (str_contains($scriptName, '/api/')) {
            return true;
        }
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        if (str_contains($accept, 'application/json')) {
            return true;
        }
        $xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        if ($xrw === 'xmlhttprequest') {
            return true;
        }
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        return str_contains($contentType, 'application/json');
    }

    public static function isPostTooLarge(): bool
    {
        if (self::method() !== 'POST') {
            return false;
        }
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength <= 0 || !empty($_POST) || !empty($_FILES)) {
            return false;
        }
        $rawLimit = (string) ini_get('post_max_size');
        $limitBytes = self::iniSizeToBytes($rawLimit);
        return $limitBytes > 0 && $contentLength > $limitBytes;
    }

    /**
     * Read POST form or JSON request body fields.
     *
     * @return array<string, mixed>
     */
    public static function body(): array
    {
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            return self::jsonBody();
        }
        return $_POST;
    }

    public static function input(string $key, mixed $default = null): mixed
    {
        $body = self::body();
        return array_key_exists($key, $body) ? $body[$key] : $default;
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $_GET) ? $_GET[$key] : $default;
    }

    public static function csrfTokenFromRequest(): ?string
    {
        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (is_string($header) && $header !== '') {
            return $header;
        }
        $body = self::body();
        $token = $body['_csrf_token'] ?? ($body['csrf_token'] ?? null);
        return is_string($token) ? $token : null;
    }

    public static function file(string $field): ?array
    {
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            return null;
        }
        $file = $_FILES[$field];
        if (!isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        return $file;
    }

    public static function clientIp(): string
    {
        $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
        return $ip !== '' ? $ip : '127.0.0.1';
    }

    public static function basePath(Config $config): string
    {
        $configured = $config->get('app.base_path');
        if (is_string($configured) && $configured !== '') {
            $trimmed = '/' . trim($configured, '/');
            return $trimmed === '/' ? '' : $trimmed;
        }

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($scriptName === '' || $scriptName === '/') {
            return '';
        }

        $dir = str_replace('\\', '/', dirname($scriptName));
        if (str_ends_with($dir, '/api')) {
            $dir = str_replace('\\', '/', dirname($dir));
        }

        $trimmed = '/' . trim($dir, '/');
        return $trimmed === '/' ? '' : $trimmed;
    }

    /**
     * @return array<string, mixed>
     */
    private static function jsonBody(): array
    {
        if (self::$jsonBodyCache !== null) {
            return self::$jsonBodyCache;
        }
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            self::$jsonBodyCache = [];
            return self::$jsonBodyCache;
        }
        $decoded = json_decode($raw, true);
        self::$jsonBodyCache = is_array($decoded) ? $decoded : [];
        return self::$jsonBodyCache;
    }

    private static function iniSizeToBytes(string $size): int
    {
        $trimmed = trim($size);
        if ($trimmed === '' || $trimmed === '0') {
            return 0;
        }
        $unit = strtolower(substr($trimmed, -1));
        $num = (int) $trimmed;
        return match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => $num,
        };
    }
}
