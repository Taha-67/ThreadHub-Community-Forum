<?php

declare(strict_types=1);

namespace ThreadHub\Security;

/**
 * Password hashing utility with Argon2id primary and non-truncating b64sha256$ + bcrypt cost-12 fallback.
 * Supports verifying Argon2id, b64sha256$ prehashed bcrypt, and raw $2y$/$2a$/$2b$ seed hashes.
 */
final class PasswordHasher
{
    public const ARGON2ID_OPTIONS = [
        'memory_cost' => 65536,
        'time_cost' => 3,
        'threads' => 1,
    ];

    public const BCRYPT_COST = 12;

    // Precomputed bcrypt hash used solely to equalize timing on unknown login identifiers.
    private const DUMMY_HASH = '$2y$12$eImiTXuWVxfM37uY4JANjQ.W2C5m7xB0lS6j7hL4p1uM1eY4oW8Ke';

    public static function hash(string $password, bool $forceBcryptFallback = false): string
    {
        if (!$forceBcryptFallback && defined('PASSWORD_ARGON2ID')) {
            $hash = password_hash($password, PASSWORD_ARGON2ID, self::ARGON2ID_OPTIONS);
            if (is_string($hash) && $hash !== '') {
                return $hash;
            }
        }

        return self::hashBcryptFallback($password);
    }

    public static function hashBcryptFallback(string $password): string
    {
        $digest = base64_encode(hash('sha256', $password, true));
        return 'b64sha256$' . password_hash($digest, PASSWORD_BCRYPT, ['cost' => self::BCRYPT_COST]);
    }

    public static function verify(string $password, string $storedHash): bool
    {
        if ($storedHash === '') {
            return false;
        }

        if (str_starts_with($storedHash, 'b64sha256$')) {
            $bcryptHash = substr($storedHash, strlen('b64sha256$'));
            if ($bcryptHash === '') {
                return false;
            }
            $digest = base64_encode(hash('sha256', $password, true));
            return password_verify($digest, $bcryptHash);
        }

        // Handles Argon2id ($argon2id$...) and raw bcrypt seed hashes ($2y$..., $2a$..., $2b$...).
        return password_verify($password, $storedHash);
    }

    public static function needsRehash(string $storedHash): bool
    {
        if ($storedHash === '') {
            return true;
        }

        if (defined('PASSWORD_ARGON2ID')) {
            if (str_starts_with($storedHash, 'b64sha256$')) {
                return true;
            }
            return password_needs_rehash($storedHash, PASSWORD_ARGON2ID, self::ARGON2ID_OPTIONS);
        }

        if (!str_starts_with($storedHash, 'b64sha256$')) {
            return true;
        }

        $bcryptHash = substr($storedHash, strlen('b64sha256$'));
        return $bcryptHash === '' || password_needs_rehash($bcryptHash, PASSWORD_BCRYPT, ['cost' => self::BCRYPT_COST]);
    }

    public static function dummyVerify(string $password): void
    {
        password_verify($password, self::DUMMY_HASH);
    }
}
