<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use PDOException;
use ThreadHub\AuthenticationException;
use ThreadHub\Config;
use ThreadHub\Database;
use ThreadHub\Security\LoginThrottle;
use ThreadHub\Security\PasswordHasher;
use ThreadHub\Security\RateLimiter;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class AuthService
{
    private RateLimiter|LoginThrottle $throttle;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        RateLimiter|LoginThrottle|null $throttle = null,
        ?Database $database = null
    ) {
        $this->throttle = $throttle ?? new RateLimiter($database ?? new Database($config), $config);
    }

    /**
     * Register a new member account (FR-01, NFR-02).
     *
     * @return array{
     *   id: int,
     *   username: string,
     *   display_name: string,
     *   username_color: string,
     *   reputation_xp: int,
     *   session_version: int,
     *   created_at: string
     * }
     */
    public function register(
        string $rawUsername,
        string $rawEmail,
        string $password,
        string $passwordConfirm,
        ?string $rawDisplayName = null
    ): array {
        $errors = [];

        [$username, $usernameErr] = Validator::validateUsername($rawUsername);
        if ($usernameErr !== null) {
            $errors['username'] = $usernameErr;
        }

        $displayName = $username;
        if ($rawDisplayName !== null && trim($rawDisplayName) !== '') {
            $minDisplay = (int) $this->config->get('forum.display_name_min_length', 2);
            $maxDisplay = (int) $this->config->get('forum.display_name_max_length', 60);
            [$validatedDisplay, $displayErr] = Validator::validateDisplayName($rawDisplayName, $minDisplay, $maxDisplay);
            if ($displayErr !== null) {
                $errors['display_name'] = $displayErr;
            } else {
                $displayName = $validatedDisplay;
            }
        }

        [$email, $emailErr] = Validator::validateEmail($rawEmail);
        if ($emailErr !== null) {
            $errors['email'] = $emailErr;
        }

        $minLen = $this->config->passwordMinLength();
        $pwErr = Validator::validatePassword($password, $minLen);
        if ($pwErr !== null) {
            $errors['password'] = $pwErr;
        }

        if ($passwordConfirm === '') {
            $errors['password_confirm'] = 'Please confirm your password.';
        } elseif ($pwErr === null && !hash_equals($password, $passwordConfirm)) {
            $errors['password_confirm'] = 'Passwords do not match.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $stmt = $this->pdo->prepare('SELECT username, email FROM users WHERE username = :username OR email = :email LIMIT 2');
        $stmt->execute([
            ':username' => $username,
            ':email' => $email,
        ]);

        foreach ($stmt->fetchAll() as $existing) {
            if (strcasecmp((string) $existing['username'], (string) $username) === 0) {
                $errors['username'] = 'That username is already taken.';
            }
            if (strcasecmp((string) $existing['email'], (string) $email) === 0) {
                $errors['email'] = 'An account with this email already exists.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $hash = PasswordHasher::hash($password);
        $palette = Validator::palette();
        $defaultColor = is_string($palette['default'] ?? null) ? $palette['default'] : '#F3ECEE';

        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO users (username, display_name, email, password_hash, username_color)
                 VALUES (:username, :display_name, :email, :password_hash, :username_color)'
            );
            $insert->execute([
                ':username' => $username,
                ':display_name' => $displayName ?? $username,
                ':email' => $email,
                ':password_hash' => $hash,
                ':username_color' => $defaultColor,
            ]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new ValidationException([
                    'username' => 'That username or email is already registered.',
                ]);
            }
            throw $e;
        }

        $userId = (int) $this->pdo->lastInsertId();
        $created = $this->pdo->prepare(
            'SELECT id, username, display_name, username_color, reputation_xp, session_version, created_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $created->execute([':id' => $userId]);
        $row = $created->fetch();

        return [
            'id' => (int) ($row['id'] ?? $userId),
            'username' => (string) ($row['username'] ?? $username),
            'display_name' => (string) ($row['display_name'] ?? $displayName ?? $username),
            'username_color' => (string) ($row['username_color'] ?? $defaultColor),
            'reputation_xp' => (int) ($row['reputation_xp'] ?? 0),
            'session_version' => (int) ($row['session_version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? gmdate('Y-m-d H:i:s')),
        ];
    }

    /**
     * Authenticate with username or email, throttle repeated failures, upgrade legacy hashes,
     * and regenerate session ID (FR-02, NFR-02).
     *
     * @return array{
     *   id: int,
     *   username: string,
     *   display_name: string,
     *   email: string,
     *   avatar_path: ?string,
     *   avatar_url: ?string,
     *   bio: ?string,
     *   username_color: string,
     *   reputation_xp: int,
     *   session_version: int,
     *   created_at: string
     * }
     */
    public function login(string $rawIdentity, string $password, string $ip, bool $startWebSession = true): array
    {
        $identity = trim($rawIdentity);
        $errors = [];

        if ($identity === '') {
            $errors['identity'] = 'Enter your username or email address.';
        }
        if ($password === '') {
            $errors['password'] = 'Enter your password.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->assertLoginAllowed($identity, $ip);

        $isEmail = str_contains($identity, '@');
        $sql = $isEmail
            ? 'SELECT id, username, display_name, email, password_hash, avatar_path, bio, username_color, reputation_xp, session_version, created_at, role
               FROM users WHERE email = :identity LIMIT 1'
            : 'SELECT id, username, display_name, email, password_hash, avatar_path, bio, username_color, reputation_xp, session_version, created_at, role
               FROM users WHERE username = :identity LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':identity' => $isEmail ? mb_strtolower($identity, 'UTF-8') : $identity,
        ]);
        $user = $stmt->fetch();

        if (!is_array($user)) {
            PasswordHasher::dummyVerify($password);
            $this->recordLoginFailure($identity, $ip);
            throw new AuthenticationException('Invalid username/email or password.');
        }

        $storedHash = (string) $user['password_hash'];
        if ($storedHash === '!imported') {
            PasswordHasher::dummyVerify($password);
            $this->recordLoginFailure($identity, $ip);
            throw new AuthenticationException('Invalid username/email or password.');
        }
        if (!PasswordHasher::verify($password, $storedHash)) {
            $this->recordLoginFailure($identity, $ip);
            throw new AuthenticationException('Invalid username/email or password.');
        }

        if (PasswordHasher::needsRehash($storedHash)) {
            $upgradedHash = PasswordHasher::hash($password);
            $rehashStmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id AND password_hash = :old');
            $rehashStmt->execute([
                ':hash' => $upgradedHash,
                ':id' => (int) $user['id'],
                ':old' => $storedHash,
            ]);
        }

        $this->clearLoginFailures($identity, $ip);
        $this->clearLoginFailures((string) $user['username'], $ip);
        $this->clearLoginFailures((string) $user['email'], $ip);

        $userId = (int) $user['id'];
        $sessionVersion = max(1, (int) ($user['session_version'] ?? 1));
        if ($startWebSession) {
            Session::regenerateAfterAuth($userId, $sessionVersion, (string) $user['username']);
        }

        return $this->formatSelfUser($user);
    }

    public function changePassword(int $userId, string $current, string $password, string $confirm, string $ip): void
    {
        $errors = [];
        if ($current === '') {
            $errors['current_password'] = 'Enter your current password.';
        }
        $passwordError = Validator::validatePassword($password, $this->config->passwordMinLength());
        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        }
        if ($password !== $confirm) {
            $errors['password_confirm'] = 'Passwords do not match.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $identifier = 'password-change:' . $userId;
        $this->assertLoginAllowed($identifier, $ip);

        $this->pdo->beginTransaction();
        try {
            $select = $this->pdo->prepare('SELECT username, password_hash, session_version FROM users WHERE id = ? FOR UPDATE');
            $select->execute([$userId]);
            $user = $select->fetch();
            if (!is_array($user) || !PasswordHasher::verify($current, (string) $user['password_hash'])) {
                $this->recordLoginFailure($identifier, $ip);
                throw new ValidationException(['current_password' => 'Current password is incorrect.']);
            }
            $version = (int) $user['session_version'] + 1;
            $update = $this->pdo->prepare('UPDATE users SET password_hash = ?, session_version = ?, updated_at = NOW() WHERE id = ?');
            $update->execute([PasswordHasher::hash($password), $version, $userId]);
            $revoke = $this->pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
            $revoke->execute([$userId]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }

        Session::clearPendingResetToken();
        Session::regenerateAfterAuth($userId, $version, (string) $user['username']);
        $this->clearLoginFailures($identifier, $ip);
    }

    public function logout(): void
    {
        Session::destroy($this->config);
    }

    /**
     * Load the authenticated user for the current session, enforcing session_version,
     * or null when unauthenticated or invalidated.
     *
     * @return array{
     *   id: int,
     *   username: string,
     *   display_name: string,
     *   email: string,
     *   avatar_path: ?string,
     *   avatar_url: ?string,
     *   bio: ?string,
     *   username_color: string,
     *   reputation_xp: int,
     *   session_version: int,
     *   created_at: string
     * }|null
     */
    public function currentUser(): ?array
    {
        $userId = Session::userId();
        if ($userId === null) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, username, display_name, email, avatar_path, bio, username_color, reputation_xp, session_version, created_at, role
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!is_array($user)) {
            Session::clearAuth();
            return null;
        }

        $dbSessionVersion = max(1, (int) ($user['session_version'] ?? 1));
        if (!Session::verifySessionVersion($dbSessionVersion)) {
            return null;
        }

        Session::setUsername((string) $user['username']);
        return $this->formatSelfUser($user);
    }

    /**
     * @return array{
     *   id: int,
     *   username: string,
     *   display_name: string,
     *   email: string,
     *   avatar_path: ?string,
     *   avatar_url: ?string,
     *   bio: ?string,
     *   username_color: string,
     *   reputation_xp: int,
     *   session_version: int,
     *   created_at: string
     * }
     */
    public function requireAuth(): array
    {
        $user = $this->currentUser();
        if ($user === null) {
            throw new AuthenticationException('Please log in to continue.');
        }
        return $user;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{
     *   id: int,
     *   username: string,
     *   display_name: string,
     *   email: string,
     *   avatar_path: ?string,
     *   avatar_url: ?string,
     *   bio: ?string,
     *   username_color: string,
     *   reputation_xp: int,
     *   session_version: int,
     *   created_at: string
     * }
     */
    private function formatSelfUser(array $row): array
    {
        $avatarPath = $row['avatar_path'] !== null ? (string) $row['avatar_path'] : null;
        return [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'display_name' => (string) ($row['display_name'] ?? $row['username']),
            'email' => (string) $row['email'],
            'avatar_path' => $avatarPath,
            'avatar_url' => MediaService::publicUrl($this->config, $avatarPath, 'image'),
            'bio' => $row['bio'] !== null ? (string) $row['bio'] : null,
            'username_color' => (string) ($row['username_color'] ?? '#F3ECEE'),
            'reputation_xp' => (int) ($row['reputation_xp'] ?? 0),
            'session_version' => max(1, (int) ($row['session_version'] ?? 1)),
            'role' => $row['role'] ?? 'member',
            'created_at' => (string) $row['created_at'],
        ];
    }

    private function assertLoginAllowed(string $identity, string $ip): void
    {
        if ($this->throttle instanceof RateLimiter) {
            $this->throttle->assertAllowed('login', $identity, $ip);
            return;
        }
        $this->throttle->assertAllowed($identity, $ip);
    }

    private function recordLoginFailure(string $identity, string $ip): void
    {
        if ($this->throttle instanceof RateLimiter) {
            $this->throttle->recordFailure('login', $identity, $ip);
            return;
        }
        $this->throttle->recordFailure($identity, $ip);
    }

    private function clearLoginFailures(string $identity, string $ip): void
    {
        if ($this->throttle instanceof RateLimiter) {
            $this->throttle->clearIdentifier('login', $identity, $ip);
            return;
        }
        $this->throttle->clearSuccess($identity, $ip);
    }
}
