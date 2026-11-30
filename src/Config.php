<?php

declare(strict_types=1);

namespace ThreadHub;

final class Config
{
    /** @var array<string, mixed> */
    private array $data;

    /**
     * @param array<string, mixed> $overrides
     */
    public function __construct(array $overrides = [], ?string $rootDir = null)
    {
        $root = $rootDir ?? dirname(__DIR__);
        $defaultsPath = $root . '/config/app.php';
        $localPath = $root . '/config/local.php';

        $base = is_file($defaultsPath) ? require $defaultsPath : [];
        $local = is_file($localPath) ? require $localPath : [];

        if (!is_array($base)) {
            $base = [];
        }
        if (!is_array($local)) {
            $local = [];
        }

        $merged = self::mergeRecursive($base, $local);
        $this->data = self::mergeRecursive($merged, $overrides);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $cursor = $this->data;

        foreach ($segments as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return $default;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->data;
    }

    /**
     * Deep-merge associative arrays while replacing indexed lists cleanly.
     *
     * @param array<mixed, mixed> $base
     * @param array<mixed, mixed> $override
     * @return array<mixed, mixed>
     */
    private static function mergeRecursive(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (
                is_array($value)
                && array_key_exists($key, $base)
                && is_array($base[$key])
                && !array_is_list($value)
                && !array_is_list($base[$key])
            ) {
                $base[$key] = self::mergeRecursive($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
