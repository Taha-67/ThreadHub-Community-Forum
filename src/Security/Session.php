<?php

declare(strict_types=1);

namespace ThreadHub\Security;

use ThreadHub\Config;

final class Session
{
    private const MAX_VIEWED_CACHE = 500;

    public static function start(Config $config): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $savePath = (string) $config->get('session.save_path', '');
        if ($savePath !== '') {
            if (!is_dir($savePath)) {
                @mkdir($savePath, 0700, true);
            }
            if (is_dir($savePath) && is_writable($savePath)) {
                ini_set('session.save_path', $savePath);
            }
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');

        $name = (string) $config->get('session.name', 'THREADHUB_SESSID');
        if ($name !== '') {
            session_name($name);
        }

        $cookieParams = self::cookieParams($config);
        session_set_cookie_params($cookieParams);

        session_start();

        $now = time();
        $idleTimeout = max(60, (int) $config->get('session.idle_timeout_seconds', 7200));
        $absoluteTimeout = max($idleTimeout, (int) $config->get('session.absolute_timeout_seconds', 86400));

        if (isset($_SESSION['user_id'])) {
            $expiredIdle = isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > $idleTimeout;
            $expiredAbsolute = !isset($_SESSION['auth_at']) || ($now - (int) $_SESSION['auth_at']) > $absoluteTimeout;

            if ($expiredIdle || $expiredAbsolute) {
                self::clearAuth();
            } else {
                $_SESSION['last_activity'] = $now;
            }
        }
    }

    /**
     * @return array{lifetime: int, path: string, domain: string, secure: bool, httponly: bool, samesite: string}
     */
    public static function cookieParams(Config $config): array
    {
        $isHttps = self::isHttpsRequest();
        $basePath = self::cookiePath($config);
        $samesite = (string) $config->get('session.cookie_samesite', 'Lax');
        if (!in_array($samesite, ['Lax', 'Strict', 'None'], true)) {
            $samesite = 'Lax';
        }

        return [
            'lifetime' => 0,
            'path' => $basePath,
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => $samesite,
        ];
    }

    public static function regenerateAfterAuth(int $userId, int $sessionVersion = 1, ?string $username = null): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $now = time();
        $_SESSION['user_id'] = $userId;
        $_SESSION['session_version'] = max(1, $sessionVersion);
        if ($username !== null && $username !== '') {
            $_SESSION['username'] = $username;
        } else {
            unset($_SESSION['username']);
        }
        $_SESSION['auth_at'] = $now;
        $_SESSION['last_activity'] = $now;
        Csrf::rotate();
    }

    public static function clearAuth(): void
    {
        unset(
            $_SESSION['user_id'],
            $_SESSION['session_version'],
            $_SESSION['username'],
            $_SESSION['auth_at'],
            $_SESSION['last_activity']
        );
        Csrf::rotate();
    }

    public static function destroy(Config $config): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies') && session_status() === PHP_SESSION_ACTIVE) {
            $params = self::cookieParams($config);
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'],
            ]);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            // Ensure any fresh guest session started later in the same request gets a new ID.
            @session_id('');
        }
    }

    public static function userId(): ?int
    {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }
        $id = (int) $_SESSION['user_id'];
        return $id > 0 ? $id : null;
    }

    public static function sessionVersion(): ?int
    {
        if (!isset($_SESSION['user_id'], $_SESSION['session_version'])) {
            return null;
        }
        $ver = (int) $_SESSION['session_version'];
        return $ver > 0 ? $ver : null;
    }

    public static function verifySessionVersion(int $expectedVersion): bool
    {
        $current = self::sessionVersion();
        if ($current === null || $current !== $expectedVersion) {
            self::clearAuth();
            return false;
        }
        return true;
    }

    public static function username(): ?string
    {
        if (!isset($_SESSION['username']) || !is_string($_SESSION['username'])) {
            return null;
        }
        $trimmed = trim($_SESSION['username']);
        return $trimmed !== '' ? $trimmed : null;
    }

    public static function setUsername(string $username): void
    {
        if (isset($_SESSION['user_id'])) {
            $_SESSION['username'] = $username;
        }
    }

    public static function setPendingResetToken(string $token): void
    {
        $clean = trim($token);
        if ($clean !== '') {
            $_SESSION['pending_reset_token'] = $clean;
        }
    }

    public static function getPendingResetToken(): ?string
    {
        if (!isset($_SESSION['pending_reset_token']) || !is_string($_SESSION['pending_reset_token'])) {
            return null;
        }
        $token = trim($_SESSION['pending_reset_token']);
        return $token !== '' ? $token : null;
    }

    public static function consumePendingResetToken(): ?string
    {
        $token = self::getPendingResetToken();
        unset($_SESSION['pending_reset_token']);
        return $token;
    }

    public static function clearPendingResetToken(): void
    {
        unset($_SESSION['pending_reset_token']);
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flashes'][] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    /**
     * @return list<array{type: string, message: string}>
     */
    public static function consumeFlashes(): array
    {
        $flashes = $_SESSION['_flashes'] ?? [];
        unset($_SESSION['_flashes']);
        return is_array($flashes) ? array_values($flashes) : [];
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed> $old
     */
    public static function setFormFeedback(string $formKey, array $errors, array $old = []): void
    {
        $_SESSION['_form_errors'][$formKey] = $errors;
        $_SESSION['_form_old'][$formKey] = self::stripSensitiveFields($old);
    }

    /**
     * @return array{errors: array<string, string>, old: array<string, mixed>}
     */
    public static function consumeFormFeedback(string $formKey): array
    {
        $errors = $_SESSION['_form_errors'][$formKey] ?? [];
        $old = $_SESSION['_form_old'][$formKey] ?? [];
        unset($_SESSION['_form_errors'][$formKey], $_SESSION['_form_old'][$formKey]);

        return [
            'errors' => is_array($errors) ? $errors : [],
            'old' => is_array($old) ? $old : [],
        ];
    }

    public static function markThreadViewedIfNew(int $threadId): bool
    {
        if ($threadId <= 0) {
            return false;
        }

        if (!isset($_SESSION['viewed_threads']) || !is_array($_SESSION['viewed_threads'])) {
            $_SESSION['viewed_threads'] = [];
        }

        if (isset($_SESSION['viewed_threads'][$threadId])) {
            return false;
        }

        if (count($_SESSION['viewed_threads']) >= self::MAX_VIEWED_CACHE) {
            array_shift($_SESSION['viewed_threads']);
        }
        $_SESSION['viewed_threads'][$threadId] = true;

        return true;
    }

    public static function isHttpsRequest(): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';
        if ($https !== '' && strtolower((string) $https) !== 'off') {
            return true;
        }
        return ((int) ($_SERVER['SERVER_PORT'] ?? 80)) === 443;
    }

    private static function cookiePath(Config $config): string
    {
        $configured = $config->get('app.base_path');
        if (is_string($configured) && $configured !== '') {
            $normalized = '/' . trim($configured, '/');
            return $normalized === '/' ? '/' : $normalized . '/';
        }

        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '/');
        $dir = str_replace('\\', '/', dirname($scriptName));
        if (str_ends_with($dir, '/api')) {
            $dir = dirname($dir);
        }
        $dir = '/' . trim($dir, '/');
        return $dir === '/' ? '/' : $dir . '/';
    }

    /**
     * Never persist password inputs or reset tokens into session draft storage.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function stripSensitiveFields(array $input): array
    {
        unset(
            $input['password'],
            $input['password_confirm'],
            $input['current_password'],
            $input['new_password'],
            $input['new_password_confirm'],
            $input['token'],
            $input['_csrf_token'],
            $input['csrf_token']
        );
        return $input;
    }
}
