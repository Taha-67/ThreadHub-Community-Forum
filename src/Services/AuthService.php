<?php

declare(strict_types=1);

namespace ThreadHub\Services;

use PDO;
use PDOException;
use ThreadHub\AuthenticationException;
use ThreadHub\Config;
use ThreadHub\Security\LoginThrottle;
use ThreadHub\Security\Session;
use ThreadHub\Security\Validator;
use ThreadHub\ValidationException;

final class AuthService
{
    // Precomputed dummy bcrypt hash to equalize timing when a login identifier does not exist.
    private const DUMMY_HASH = '$2y$12$eImiTXuWVxfM37uY4JANjQ.W2C5m7xB0lS6j7hL4p1uM1eY4oW8Ke';

    private LoginThrottle $throttle;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
        ?LoginThrottle $throttle = null
    ) {
        $this->throttle = $throttle ?? new LoginThrottle($config);
    }

    /**
     * Register a new member account (FR-01, NFR-02).
     *
     * @return array{id: int, username: string, created_at: string}
     */
    public function register(string $rawUsername, string $rawEmail, string $password, string $passwordConfirm): array
    {
        $errors = [];

        [$username, $usernameErr] = Validator::validateUsername($rawUsername);
        if ($usernameErr !== null) {
            $errors['username'] = $usernameErr;
        }

        [$email, $emailErr] = Validator::validateEmail($rawEmail);
        if ($emailErr !== null) {
            $errors['email'] = $emailErr;
        }

        $minLen = (int) $this->config->get('security.password_min_length', 12);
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

        $hash = $this->hashPassword($password);

        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO users (username, email, password_hash) VALUES (:username, :email, :password_hash)'
            );
            $insert->execute([
                ':username' => $username,
                ':email' => $email,
                ':password_hash' => $hash,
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
        $created = $this->pdo->prepare('SELECT id, username, created_at FROM users WHERE id = :id LIMIT 1');
        $created->execute([':id' => $userId]);
        $row = $created->fetch();

        return [
            'id' => (int) ($row['id'] ?? $userId),
            'username' => (string) ($row['username'] ?? $username),
            'created_at' => (string) ($row['created_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    /**
     * Authenticate with username or email, throttle repeated failures, and regenerate session ID (FR-02, NFR-02).
     *
     * @return array{id: int, username: string, email: string, avatar_path: ?string, avatar_url: ?string, bio: ?string, created_at: string}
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

        $this->throttle->assertAllowed($identity, $ip);

        $isEmail = str_contains($identity, '@');
        $sql = $isEmail
            ? 'SELECT id, username, email, password_hash, avatar_path, bio, created_at FROM users WHERE email = :identity LIMIT 1'
            : 'SELECT id, username, email, password_hash, avatar_path, bio, created_at FROM users WHERE username = :identity LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':identity' => $isEmail ? mb_strtolower($identity, 'UTF-8') : $identity,
        ]);
        $user = $stmt->fetch();

        if (!is_array($user)) {
            password_verify($password, self::DUMMY_HASH);
            $this->throttle->recordFailure($identity, $ip);
            throw new AuthenticationException('Invalid username/email or password.');
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $this->throttle->recordFailure($identity, $ip);
            throw new AuthenticationException('Invalid username/email or password.');
        }

        $this->throttle->clearSuccess($identity, $ip);
        $this->throttle->clearSuccess((string) $user['username'], $ip);
        $this->throttle->clearSuccess((string) $user['email'], $ip);

        $userId = (int) $user['id'];
        if ($startWebSession) {
            Session::regenerateAfterAuth($userId);
        }

        return $this->formatSelfUser($user);
    }

    public function logout(): void
    {
        Session::destroy($this->config);
    }

    /**
     * Load the authenticated user for the current session, or null when unauthenticated.
     *
     * @return array{id: int, username: string, email: string, avatar_path: ?string, avatar_url: ?string, bio: ?string, created_at: string}|null
     */
    public function currentUser(): ?array
    {
        $userId = Session::userId();
        if ($userId === null) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, username, email, avatar_path, bio, created_at FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!is_array($user)) {
            Session::clearAuth();
            return null;
        }

        return $this->formatSelfUser($user);
    }

    /**
     * @return array{id: int, username: string, email: string, avatar_path: ?string, avatar_url: ?string, bio: ?string, created_at: string}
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
     * @return array{id: int, username: string, email: string, avatar_path: ?string, avatar_url: ?string, bio: ?string, created_at: string}
     */
    private function formatSelfUser(array $row): array
    {
        $avatarPath = $row['avatar_path'] !== null ? (string) $row['avatar_path'] : null;
        return [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'email' => (string) $row['email'],
            'avatar_path' => $avatarPath,
            'avatar_url' => MediaService::publicUrl($this->config, $avatarPath, 'image'),
            'bio' => $row['bio'] !== null ? (string) $row['bio'] : null,
            'created_at' => (string) $row['created_at'],
        ];
    }

    private function hashPassword(string $password): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($password, PASSWORD_ARGON2ID);
        }
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}
