<?php

declare(strict_types=1);

namespace ThreadHub\Security;

use ThreadHub\Config;
use ThreadHub\RateLimitException;

final class LoginThrottle
{
    private string $cacheDir;
    private int $maxAttempts;
    private int $windowSeconds;
    private int $lockoutSeconds;
    private int $maxLockoutSeconds;
    private int $ipMaxAttempts;

    /** @var callable(): int */
    private $clock;

    /**
     * @param (callable(): int)|null $clock
     */
    public function __construct(Config $config, ?string $cacheDir = null, ?callable $clock = null)
    {
        $this->cacheDir = $cacheDir ?? dirname(__DIR__, 2) . '/storage/cache/throttle';
        $this->maxAttempts = max(1, (int) $config->get('security.login_throttle.max_attempts', 5));
        $this->windowSeconds = max(60, (int) $config->get('security.login_throttle.window_seconds', 900));
        $this->lockoutSeconds = max(5, (int) $config->get('security.login_throttle.lockout_seconds', 60));
        $this->maxLockoutSeconds = max($this->lockoutSeconds, (int) $config->get('security.login_throttle.max_lockout_seconds', 900));
        $this->ipMaxAttempts = max($this->maxAttempts, (int) $config->get('security.login_throttle.ip_max_attempts', 25));
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function assertAllowed(string $identity, string $ip): void
    {
        $now = ($this->clock)();
        $keys = $this->keys($identity, $ip);

        foreach ($keys as $bucket) {
            $state = $this->readBucket($bucket['key'], $now);
            if ($state['locked_until'] > $now) {
                $retryAfter = $state['locked_until'] - $now;
                throw new RateLimitException($retryAfter);
            }
        }
    }

    public function recordFailure(string $identity, string $ip): void
    {
        $now = ($this->clock)();
        foreach ($this->keys($identity, $ip) as $bucket) {
            $this->mutateBucket($bucket['key'], function (?array $state) use ($now, $bucket): array {
                if ($state === null || ($now - $state['window_start']) > $this->windowSeconds) {
                    $state = [
                        'attempts' => 0,
                        'window_start' => $now,
                        'locked_until' => 0,
                        'lock_count' => 0,
                    ];
                }

                $state['attempts']++;
                if ($state['attempts'] >= $bucket['limit']) {
                    $exponent = min(4, $state['lock_count']);
                    $duration = min($this->maxLockoutSeconds, $this->lockoutSeconds * (2 ** $exponent));
                    $state['locked_until'] = $now + $duration;
                    $state['lock_count']++;
                }

                return $state;
            });
        }
    }

    public function clearSuccess(string $identity, string $ip): void
    {
        $identityKey = $this->identityKey($identity, $ip);
        $path = $this->bucketPath($identityKey);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @return list<array{key: string, limit: int}>
     */
    private function keys(string $identity, string $ip): array
    {
        $buckets = [
            ['key' => $this->ipKey($ip), 'limit' => $this->ipMaxAttempts],
        ];
        $norm = mb_strtolower(trim($identity), 'UTF-8');
        if ($norm !== '') {
            $buckets[] = ['key' => $this->identityKey($norm, $ip), 'limit' => $this->maxAttempts];
        }
        return $buckets;
    }

    private function identityKey(string $identity, string $ip): string
    {
        return 'id_' . hash('sha256', mb_strtolower(trim($identity), 'UTF-8') . '|' . trim($ip));
    }

    private function ipKey(string $ip): string
    {
        return 'ip_' . hash('sha256', trim($ip));
    }

    private function bucketPath(string $key): string
    {
        return rtrim($this->cacheDir, '/\\') . '/' . $key . '.json';
    }

    /**
     * @return array{attempts: int, window_start: int, locked_until: int, lock_count: int}
     */
    private function readBucket(string $key, int $now): array
    {
        $default = ['attempts' => 0, 'window_start' => $now, 'locked_until' => 0, 'lock_count' => 0];
        $path = $this->bucketPath($key);
        if (!is_file($path)) {
            return $default;
        }

        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return $default;
        }

        try {
            if (!flock($fp, LOCK_SH)) {
                return $default;
            }
            $raw = stream_get_contents($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
        }

        if (!is_string($raw) || $raw === '') {
            return $default;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $default;
        }

        $windowStart = (int) ($decoded['window_start'] ?? $now);
        $lockedUntil = (int) ($decoded['locked_until'] ?? 0);
        if (($now - $windowStart) > $this->windowSeconds && $lockedUntil <= $now) {
            return $default;
        }

        return [
            'attempts' => (int) ($decoded['attempts'] ?? 0),
            'window_start' => $windowStart,
            'locked_until' => $lockedUntil,
            'lock_count' => (int) ($decoded['lock_count'] ?? 0),
        ];
    }

    /**
     * @param callable(?array<string, int>): array<string, int> $updater
     */
    private function mutateBucket(string $key, callable $updater): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0700, true);
        }

        $path = $this->bucketPath($key);
        $fp = @fopen($path, 'c+b');
        if ($fp === false) {
            return;
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                return;
            }

            $raw = stream_get_contents($fp);
            $current = null;
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $current = [
                        'attempts' => (int) ($decoded['attempts'] ?? 0),
                        'window_start' => (int) ($decoded['window_start'] ?? 0),
                        'locked_until' => (int) ($decoded['locked_until'] ?? 0),
                        'lock_count' => (int) ($decoded['lock_count'] ?? 0),
                    ];
                }
            }

            $next = $updater($current);

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($next, JSON_THROW_ON_ERROR));
            fflush($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
        }
    }
}
