<?php

declare(strict_types=1);

namespace ThreadHub\Security;

final class Validator
{
    public static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]{0,18}$/', trim($value)) === 1) {
            $int = (int) trim($value);
            return $int > 0 ? $int : null;
        }
        return null;
    }

    public static function nullablePositiveInt(mixed $value): array
    {
        if ($value === null || $value === '') {
            return ['valid' => true, 'value' => null];
        }
        $parsed = self::positiveInt($value);
        if ($parsed === null) {
            return ['valid' => false, 'value' => null];
        }
        return ['valid' => true, 'value' => $parsed];
    }

    public static function cleanText(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        // Normalize CRLF -> LF and strip ASCII NUL bytes without altering valid Unicode/emoji.
        $text = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $value);
        return trim($text);
    }

    public static function length(string $value): int
    {
        return mb_strlen($value, 'UTF-8');
    }

    public static function validateUsername(mixed $raw): array
    {
        $username = is_string($raw) ? trim($raw) : '';
        if ($username === '') {
            return [null, 'Username is required.'];
        }
        if (preg_match('/^[A-Za-z0-9_-]{3,50}$/', $username) !== 1) {
            return [null, 'Username must be 3–50 characters using letters, numbers, underscores, or hyphens.'];
        }
        return [$username, null];
    }

    public static function validateEmail(mixed $raw): array
    {
        $email = is_string($raw) ? mb_strtolower(trim($raw), 'UTF-8') : '';
        if ($email === '') {
            return [null, 'Email address is required.'];
        }
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return [null, 'Please enter a valid email address.'];
        }
        return [$email, null];
    }

    public static function validatePassword(mixed $raw, int $minLength = 12): ?string
    {
        if (!is_string($raw) || $raw === '') {
            return 'Password is required.';
        }
        if (str_contains($raw, "\0")) {
            return 'Password contains invalid characters.';
        }
        $len = mb_strlen($raw, 'UTF-8');
        if ($len < $minLength) {
            return "Password must be at least {$minLength} characters long.";
        }
        if (defined('PASSWORD_ARGON2ID')) {
            if ($len > 128) {
                return 'Password must not exceed 128 characters.';
            }
        } elseif (strlen($raw) > 72) {
            return 'Password must not exceed 72 bytes.';
        }
        return null;
    }

    public static function parseBool(mixed $value, ?bool $default = null): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 1 || $value === '1' || $value === 'true' || $value === 'on' || $value === 'yes') {
            return true;
        }
        if ($value === 0 || $value === '0' || $value === 'false' || $value === 'off' || $value === 'no') {
            return false;
        }
        return $default;
    }
}
