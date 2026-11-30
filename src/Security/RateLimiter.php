<?php

declare(strict_types=1);

namespace ThreadHub\Security;

use PDO;
use ThreadHub\Config;
use ThreadHub\Database;
use ThreadHub\RateLimitException;

/**
 * Concurrency-safe MariaDB-backed rate limiter using a dedicated Database::rateLimitPdo() connection
 * so throttling writes commit independently of the main application transaction.
 */
final class RateLimiter
{
    private const ALLOWED_ACTIONS = [
        'login',
        'forgot_password',
        'thread_create',
        'reply_create',
    ];

    public function __construct(
        private readonly Database $database,
        private readonly Config $config
    ) {
    }

    public function assertAllowed(string $action, string $identifier = '', string $ip = ''): void
    {
        $this->assertValidAction($action);
        $buckets = $this->bucketsFor($action, $identifier, $ip);
        if ($buckets === []) {
            return;
        }

        $pdo = $this->database->rateLimitPdo();
        $stmt = $pdo->prepare(
            'SELECT TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS lock_remaining
             FROM rate_limits
             WHERE bucket_key = :bucket_key
             LIMIT 1'
        );

        foreach ($buckets as $bucket) {
            $stmt->execute([':bucket_key' => $bucket['key']]);
            $row = $stmt->fetch();
            if (is_array($row) && $row['lock_remaining'] !== null) {
                $remaining = (int) $row['lock_remaining'];
                if ($remaining > 0) {
                    throw new RateLimitException($remaining, $this->messageFor($action, $remaining));
                }
            }
        }
    }

    /**
     * Record a failed attempt (e.g. failed login). Locks the bucket once attempts reach its limit.
     */
    public function recordFailure(string $action, string $identifier = '', string $ip = ''): void
    {
        $this->assertValidAction($action);
        $buckets = $this->bucketsFor($action, $identifier, $ip);
        if ($buckets === []) {
            return;
        }

        $policy = $this->policyFor($action);
        $pdo = $this->database->rateLimitPdo();

        $pdo->beginTransaction();
        try {
            $insertStmt = $pdo->prepare(
                'INSERT IGNORE INTO rate_limits (bucket_key, action, attempts, window_started_at, locked_until)
                 VALUES (:bucket_key, :action, 0, NOW(), NULL)'
            );
            $selectStmt = $pdo->prepare(
                'SELECT attempts,
                        TIMESTAMPDIFF(SECOND, window_started_at, NOW()) AS window_age,
                        locked_until,
                        TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS lock_remaining
                 FROM rate_limits
                 WHERE bucket_key = :bucket_key
                 FOR UPDATE'
            );
            $updateStmt = $pdo->prepare(
                'UPDATE rate_limits
                 SET action = :action,
                     attempts = :attempts,
                     window_started_at = IF(:reset_window = 1, NOW(), window_started_at),
                     locked_until = IF(:lock_secs > 0, DATE_ADD(NOW(), INTERVAL :lock_secs_val SECOND), IF(:clear_lock = 1, NULL, locked_until))
                 WHERE bucket_key = :bucket_key'
            );

            foreach ($buckets as $bucket) {
                $insertStmt->execute([
                    ':bucket_key' => $bucket['key'],
                    ':action' => $action,
                ]);
                $selectStmt->execute([':bucket_key' => $bucket['key']]);
                $row = $selectStmt->fetch();

                $attempts = is_array($row) ? (int) $row['attempts'] : 0;
                $windowAge = is_array($row) && $row['window_age'] !== null ? (int) $row['window_age'] : 0;
                $lockRemaining = is_array($row) && $row['lock_remaining'] !== null ? (int) $row['lock_remaining'] : 0;
                $isLocked = is_array($row) && $row['locked_until'] !== null && $lockRemaining > 0;

                $resetWindow = (!$isLocked && $windowAge > $policy['window_seconds']) ? 1 : 0;
                $nextAttempts = $resetWindow === 1 ? 1 : ($attempts + 1);
                $lockSecs = 0;
                $clearLock = ($resetWindow === 1 || !$isLocked) ? 1 : 0;

                if ($nextAttempts >= $bucket['limit']) {
                    $excess = $nextAttempts - $bucket['limit'];
                    $exponent = min(4, max(0, $excess));
                    $lockSecs = min($policy['max_lockout_seconds'], $policy['lockout_seconds'] * (2 ** $exponent));
                    $clearLock = 0;
                }

                $updateStmt->execute([
                    ':action' => $action,
                    ':attempts' => $nextAttempts,
                    ':reset_window' => $resetWindow,
                    ':lock_secs' => $lockSecs,
                    ':lock_secs_val' => $lockSecs,
                    ':clear_lock' => $clearLock,
                    ':bucket_key' => $bucket['key'],
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Atomically check and consume one quota unit for rate-limited write/reset actions.
     * Allows up to `limit` calls per window; blocks subsequent calls with RateLimitException.
     */
    public function consume(string $action, string $identifier = '', string $ip = ''): void
    {
        $this->assertValidAction($action);
        $buckets = $this->bucketsFor($action, $identifier, $ip);
        if ($buckets === []) {
            return;
        }

        $policy = $this->policyFor($action);
        $pdo = $this->database->rateLimitPdo();

        $blockedSeconds = null;

        $pdo->beginTransaction();
        try {
            $insertStmt = $pdo->prepare(
                'INSERT IGNORE INTO rate_limits (bucket_key, action, attempts, window_started_at, locked_until)
                 VALUES (:bucket_key, :action, 0, NOW(), NULL)'
            );
            $selectStmt = $pdo->prepare(
                'SELECT attempts,
                        TIMESTAMPDIFF(SECOND, window_started_at, NOW()) AS window_age,
                        locked_until,
                        TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS lock_remaining
                 FROM rate_limits
                 WHERE bucket_key = :bucket_key
                 FOR UPDATE'
            );
            $updateStmt = $pdo->prepare(
                'UPDATE rate_limits
                 SET action = :action,
                     attempts = :attempts,
                     window_started_at = IF(:reset_window = 1, NOW(), window_started_at),
                     locked_until = IF(:lock_secs > 0, DATE_ADD(NOW(), INTERVAL :lock_secs_val SECOND), IF(:clear_lock = 1, NULL, locked_until))
                 WHERE bucket_key = :bucket_key'
            );

            $lockedRows = [];
            foreach ($buckets as $bucket) {
                $insertStmt->execute([
                    ':bucket_key' => $bucket['key'],
                    ':action' => $action,
                ]);
                $selectStmt->execute([':bucket_key' => $bucket['key']]);
                $row = $selectStmt->fetch() ?: [];
                $lockedRows[] = ['bucket' => $bucket, 'row' => $row];

                $lockRemaining = isset($row['lock_remaining']) ? (int) $row['lock_remaining'] : 0;
                if (isset($row['locked_until']) && $row['locked_until'] !== null && $lockRemaining > 0) {
                    $blockedSeconds = max($blockedSeconds ?? 0, $lockRemaining);
                }
            }

            if ($blockedSeconds !== null && $blockedSeconds > 0) {
                $pdo->rollBack();
                throw new RateLimitException($blockedSeconds, $this->messageFor($action, $blockedSeconds));
            }

            foreach ($lockedRows as $entry) {
                $bucket = $entry['bucket'];
                $row = $entry['row'];

                $attempts = (int) ($row['attempts'] ?? 0);
                $windowAge = isset($row['window_age']) ? (int) $row['window_age'] : 0;

                $resetWindow = $windowAge > $policy['window_seconds'] ? 1 : 0;
                $nextAttempts = $resetWindow === 1 ? 1 : ($attempts + 1);
                $lockSecs = 0;

                if ($nextAttempts > $bucket['limit']) {
                    $excess = $nextAttempts - $bucket['limit'] - 1;
                    $exponent = min(4, max(0, $excess));
                    $lockSecs = min($policy['max_lockout_seconds'], $policy['lockout_seconds'] * (2 ** $exponent));
                    $blockedSeconds = max($blockedSeconds ?? 0, $lockSecs);
                }

                $updateStmt->execute([
                    ':action' => $action,
                    ':attempts' => $nextAttempts,
                    ':reset_window' => $resetWindow,
                    ':lock_secs' => $lockSecs,
                    ':lock_secs_val' => $lockSecs,
                    ':clear_lock' => 1,
                    ':bucket_key' => $bucket['key'],
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        if ($blockedSeconds !== null && $blockedSeconds > 0) {
            throw new RateLimitException($blockedSeconds, $this->messageFor($action, $blockedSeconds));
        }
    }

    /**
     * Clear the identifier bucket (e.g., on successful login) while preserving the IP bucket.
     */
    public function clearIdentifier(string $action, string $identifier, string $ip = ''): void
    {
        $this->assertValidAction($action);
        $key = $this->identifierBucketKey($action, $identifier, $ip);
        if ($key === null) {
            return;
        }

        $pdo = $this->database->rateLimitPdo();
        $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE bucket_key = :bucket_key');
        $stmt->execute([':bucket_key' => $key]);
    }

    /**
     * Remove stale expired rate_limits buckets in a small bounded batch.
     */
    public function purgeExpired(int $maxAgeSeconds = 86400): int
    {
        $pdo = $this->database->rateLimitPdo();
        $stmt = $pdo->prepare(
            'DELETE FROM rate_limits
             WHERE (locked_until IS NULL OR locked_until < NOW())
               AND window_started_at < DATE_SUB(NOW(), INTERVAL :age SECOND)
             LIMIT 500'
        );
        $stmt->bindValue(':age', max(300, $maxAgeSeconds), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }

    private function assertValidAction(string $action): void
    {
        if (!in_array($action, self::ALLOWED_ACTIONS, true)) {
            throw new \InvalidArgumentException("Unsupported rate-limit action '{$action}'.");
        }
    }

    /**
     * @return array{max_attempts: int, window_seconds: int, lockout_seconds: int, max_lockout_seconds: int, ip_max_attempts: int}
     */
    private function policyFor(string $action): array
    {
        $defaults = match ($action) {
            'login' => ['max_attempts' => 5, 'window_seconds' => 900, 'lockout_seconds' => 60, 'max_lockout_seconds' => 900, 'ip_max_attempts' => 25],
            'forgot_password' => ['max_attempts' => 3, 'window_seconds' => 900, 'lockout_seconds' => 120, 'max_lockout_seconds' => 900, 'ip_max_attempts' => 15],
            'thread_create' => ['max_attempts' => 10, 'window_seconds' => 3600, 'lockout_seconds' => 60, 'max_lockout_seconds' => 600, 'ip_max_attempts' => 30],
            'reply_create' => ['max_attempts' => 30, 'window_seconds' => 3600, 'lockout_seconds' => 30, 'max_lockout_seconds' => 300, 'ip_max_attempts' => 60],
        };

        $raw = $this->config->get("security.rate_limits.{$action}");
        if (!is_array($raw) && $action === 'login') {
            $raw = $this->config->get('security.login_throttle');
        }
        $cfg = is_array($raw) ? $raw : [];

        $maxAttempts = max(1, (int) ($cfg['max_attempts'] ?? $defaults['max_attempts']));
        $windowSeconds = max(60, (int) ($cfg['window_seconds'] ?? $defaults['window_seconds']));
        $lockoutSeconds = max(5, (int) ($cfg['lockout_seconds'] ?? $defaults['lockout_seconds']));
        $maxLockoutSeconds = max($lockoutSeconds, (int) ($cfg['max_lockout_seconds'] ?? $defaults['max_lockout_seconds']));
        $ipMaxAttempts = max($maxAttempts, (int) ($cfg['ip_max_attempts'] ?? $defaults['ip_max_attempts']));

        return [
            'max_attempts' => $maxAttempts,
            'window_seconds' => $windowSeconds,
            'lockout_seconds' => $lockoutSeconds,
            'max_lockout_seconds' => $maxLockoutSeconds,
            'ip_max_attempts' => $ipMaxAttempts,
        ];
    }

    /**
     * @return list<array{key: string, limit: int}>
     */
    private function bucketsFor(string $action, string $identifier, string $ip): array
    {
        $policy = $this->policyFor($action);
        $buckets = [];

        $cleanIp = trim($ip);
        if ($cleanIp !== '') {
            $buckets[] = [
                'key' => sprintf('%s:ip:%s', $action, hash('sha256', $cleanIp)),
                'limit' => $policy['ip_max_attempts'],
            ];
        }

        $idKey = $this->identifierBucketKey($action, $identifier, $cleanIp);
        if ($idKey !== null) {
            $buckets[] = [
                'key' => $idKey,
                'limit' => $policy['max_attempts'],
            ];
        }

        // Deterministic lock acquisition order prevents AB-BA deadlocks under concurrent requests.
        usort($buckets, static fn (array $a, array $b): int => strcmp($a['key'], $b['key']));
        return $buckets;
    }

    private function identifierBucketKey(string $action, string $identifier, string $ip): ?string
    {
        $norm = mb_strtolower(trim($identifier), 'UTF-8');
        if ($norm === '') {
            return null;
        }

        $material = in_array($action, ['login', 'forgot_password'], true)
            ? $norm . '|' . trim($ip)
            : $norm;

        return sprintf('%s:id:%s', $action, hash('sha256', $material));
    }

    private function messageFor(string $action, int $retryAfter): string
    {
        return match ($action) {
            'login' => "Too many failed login attempts. Try again in {$retryAfter} seconds.",
            'forgot_password' => "Too many password reset requests. Try again in {$retryAfter} seconds.",
            'thread_create' => "You are creating threads too quickly. Try again in {$retryAfter} seconds.",
            'reply_create' => "You are posting replies too quickly. Try again in {$retryAfter} seconds.",
        };
    }
}
