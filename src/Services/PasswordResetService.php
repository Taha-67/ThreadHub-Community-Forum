<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use ThreadHub\AppException;
use ThreadHub\Config;
use ThreadHub\Core\Mailer;
use ThreadHub\Database;
use ThreadHub\Http\Response;
use ThreadHub\Security\PasswordHasher;
use ThreadHub\Security\RateLimiter;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class PasswordResetService
{
    private const GENERIC_REQUEST_MESSAGE = 'Check your inbox and spam folder for a reset link. If nothing arrives, check the address and try again later.';

    private RateLimiter $rateLimiter;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        private readonly Mailer $mailer,
        ?RateLimiter $rateLimiter = null,
        ?Database $database = null
    ) {
        $this->rateLimiter = $rateLimiter ?? new RateLimiter($database ?? new Database($config), $config);
    }

    /**
     * Anti-enumeration password reset request: rate-limits, expires prior unused tokens atomically
     * under a user row lock, stores only SHA-256(token), and emails a 30-minute reset link.
     *
     * @return array{ok: bool, message: string}
     */
    public function requestReset(string $email, string $ip): array
    {
        [$normalizedEmail, $emailErr] = Validator::validateEmail($email);
        if ($emailErr !== null || $normalizedEmail === null) {
            throw new ValidationException(['email' => $emailErr ?? 'Please enter a valid email address.']);
        }

        $this->rateLimiter->consume('forgot_password', $normalizedEmail, $ip);

        $ttlSeconds = max(300, (int) $this->config->get('security.reset_token_ttl_seconds', 1800));
        $recipient = null;
        $rawToken = null;

        $this->pdo->beginTransaction();
        try {
            $userStmt = $this->pdo->prepare(
                'SELECT id, username, display_name, email
                 FROM users
                 WHERE email = :email AND password_hash <> :disabled
                 LIMIT 1
                 FOR UPDATE'
            );
            $userStmt->execute([':email' => $normalizedEmail, ':disabled' => '!imported']);
            $user = $userStmt->fetch();

            if (is_array($user)) {
                $userId = (int) $user['id'];

                $expireStmt = $this->pdo->prepare(
                    'UPDATE password_reset_tokens
                     SET used_at = NOW()
                     WHERE user_id = :user_id AND used_at IS NULL'
                );
                $expireStmt->execute([':user_id' => $userId]);

                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);

                $insertStmt = $this->pdo->prepare(
                    'INSERT INTO password_reset_tokens (user_id, token_hash, requested_ip, expires_at)
                     VALUES (:user_id, :token_hash, :requested_ip, DATE_ADD(NOW(), INTERVAL :ttl SECOND))'
                );
                $insertStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
                $insertStmt->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
                $insertStmt->bindValue(':requested_ip', trim($ip) !== '' ? substr(trim($ip), 0, 45) : null, PDO::PARAM_STR);
                $insertStmt->bindValue(':ttl', $ttlSeconds, PDO::PARAM_INT);
                $insertStmt->execute();

                $recipient = [
                    'email' => (string) $user['email'],
                    'name' => (string) ($user['display_name'] ?? $user['username']),
                ];
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if ($recipient !== null && $rawToken !== null) {
            $resetUrl = $this->buildResetUrl($rawToken);
            $ttlMinutes = (int) ceil($ttlSeconds / 60);
            $appName = (string) $this->config->get('app.name', 'ThreadHub');

            $textBody = implode("\n\n", [
                "Hello {$recipient['name']},",
                "We received a request to reset your {$appName} password.",
                "Open this link within {$ttlMinutes} minutes to set a new password:\n{$resetUrl}",
                'If you did not request a password reset, you can safely ignore this email.',
            ]);
            $htmlBody = $this->renderResetEmail($appName, $recipient['name'], $resetUrl, $ttlMinutes);

            try {
                $this->mailer->send(
                    $recipient['email'], "{$appName} — Reset your password", $textBody, $htmlBody, $recipient['name']
                );
            } catch (AppException) {
                error_log('ThreadHub password recovery email delivery failed.');
                try {
                    $revoke = $this->pdo->prepare(
                        'UPDATE password_reset_tokens SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL'
                    );
                    $revoke->execute([hash('sha256', $rawToken)]);
                } catch (\Throwable) {
                    // Keep the same public response even if cleanup after delivery failure also fails.
                    error_log('ThreadHub could not revoke an undelivered password reset token.');
                }
            }
        }

        return [
            'ok' => true,
            'message' => self::GENERIC_REQUEST_MESSAGE,
        ];
    }

    private function renderResetEmail(string $app, string $name, string $url, int $minutes): string
    {
        $app = htmlspecialchars($app, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $name = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $url = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
        <!doctype html><html lang="en"><body style="margin:0;padding:24px;background:#f6f4f5;color:#191214;font:16px/1.55 Arial,sans-serif">
        <main style="max-width:540px;margin:auto;background:#fff;border:1px solid #ded4d8;border-radius:12px;padding:24px">
          <p style="margin-top:0;color:#80182e;font-weight:bold">{$app}</p>
          <h1 style="font-size:24px">Reset your password</h1>
          <p>Hello {$name},</p>
          <p>We received a request to reset your {$app} password. This link expires in {$minutes} minutes and can be used once.</p>
          <p><a href="{$url}" style="display:inline-block;background:#80182e;color:#fff;padding:10px 16px;border-radius:8px;text-decoration:none">Reset password</a></p>
          <p>If the button does not work, paste this address into your browser.</p>
          <p style="overflow-wrap:anywhere"><a style="color:#80182e;word-break:break-all" href="{$url}">{$url}</a></p>
          <p>If you did not request a reset, you can ignore this email.</p>
        </main></body></html>
        HTML;
    }

    /**
     * Check whether a raw token currently matches an active, unexpired, unused token row.
     */
    public function verifyToken(string $rawToken): bool
    {
        $clean = strtolower(trim($rawToken));
        if (preg_match('/^[a-f0-9]{64}$/', $clean) !== 1) {
            return false;
        }

        $stmt = $this->pdo->prepare(
            'SELECT 1
             FROM password_reset_tokens
             WHERE token_hash = :token_hash
               AND used_at IS NULL
               AND expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => hash('sha256', $clean)]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Atomically consume a reset token, update the user's password hash, increment session_version,
     * invalidate any active session auth, and regenerate the session ID.
     *
     * @return array{ok: bool, user_id: int, message: string}
     */
    public function consumeReset(string $rawToken, string $newPassword, string $confirm): array
    {
        $cleanToken = strtolower(trim($rawToken));
        $errors = [];

        if (preg_match('/^[a-f0-9]{64}$/', $cleanToken) !== 1) {
            $errors['token'] = 'This password reset link is invalid or has expired.';
        }

        $minLen = $this->config->passwordMinLength();
        $pwErr = Validator::validatePassword($newPassword, $minLen);
        if ($pwErr !== null) {
            $errors['password'] = $pwErr;
        }

        if ($confirm === '') {
            $errors['password_confirm'] = 'Please confirm your new password.';
        } elseif ($pwErr === null && !hash_equals($newPassword, $confirm)) {
            $errors['password_confirm'] = 'Passwords do not match.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $tokenHash = hash('sha256', $cleanToken);
        $preLookupStmt = $this->pdo->prepare(
            'SELECT user_id
             FROM password_reset_tokens
             WHERE token_hash = :token_hash
               AND used_at IS NULL
               AND expires_at > NOW()
             LIMIT 1'
        );
        $preLookupStmt->execute([':token_hash' => $tokenHash]);
        $userId = (int) $preLookupStmt->fetchColumn();
        if ($userId <= 0) {
            throw new ValidationException([
                'token' => 'This password reset link is invalid or has expired.',
            ]);
        }

        $newPasswordHash = PasswordHasher::hash($newPassword);

        $this->pdo->beginTransaction();
        try {
            // Lock users BEFORE password_reset_tokens to match requestReset() lock order and avoid AB-BA deadlocks.
            $lockUserStmt = $this->pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
            $lockUserStmt->execute([':id' => $userId]);
            if ($lockUserStmt->fetchColumn() === false) {
                $this->pdo->rollBack();
                throw new ValidationException([
                    'token' => 'This password reset link is invalid or has expired.',
                ]);
            }

            $consumeStmt = $this->pdo->prepare(
                'UPDATE password_reset_tokens
                 SET used_at = NOW()
                 WHERE token_hash = :token_hash
                   AND user_id = :user_id
                   AND used_at IS NULL
                   AND expires_at > NOW()'
            );
            $consumeStmt->execute([
                ':token_hash' => $tokenHash,
                ':user_id' => $userId,
            ]);

            if ($consumeStmt->rowCount() !== 1) {
                $this->pdo->rollBack();
                throw new ValidationException([
                    'token' => 'This password reset link is invalid or has expired.',
                ]);
            }

            $updateUserStmt = $this->pdo->prepare(
                'UPDATE users
                 SET password_hash = :password_hash,
                     session_version = session_version + 1,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $updateUserStmt->execute([
                ':password_hash' => $newPasswordHash,
                ':id' => $userId,
            ]);

            $revokeRestStmt = $this->pdo->prepare(
                'UPDATE password_reset_tokens
                 SET used_at = NOW()
                 WHERE user_id = :user_id AND used_at IS NULL'
            );
            $revokeRestStmt->execute([':user_id' => $userId]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        Session::clearAuth();
        Session::clearPendingResetToken();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        return [
            'ok' => true,
            'user_id' => $userId,
            'message' => 'Your password has been reset. Please log in with your new password.',
        ];
    }

    private function buildResetUrl(string $rawToken): string
    {
        $appUrl = rtrim((string) $this->config->get('app.url', 'http://localhost'), '/');
        $relative = Response::appUrl($this->config, 'reset-password.php');
        return $appUrl . $relative . '#token=' . $rawToken;
    }
}
