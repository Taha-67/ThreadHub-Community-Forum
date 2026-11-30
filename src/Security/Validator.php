<?php

declare(strict_types=1);

namespace ThreadHub\Security;

final class Validator
{
    /** @var list<string> */
    private const RESERVED_HANDLES = [
        'admin',
        'root',
        'system',
        'support',
        'moderator',
        'deleted',
        'guest',
        'threadhub',
        'api',
        'login',
        'register',
        'logout',
        'profile',
        'saved',
        'search',
        'settings',
        'media',
        'null',
        'undefined',
    ];

    /** @var array<string, mixed>|null */
    private static ?array $paletteCache = null;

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
        if (in_array(strtolower($username), self::RESERVED_HANDLES, true)) {
            return [null, 'That username is reserved and cannot be used.'];
        }
        return [$username, null];
    }

    /**
     * Validate editable handle changes (lowercase alphanumeric + underscore, 3..30 chars, reserved blocklist).
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function validateEditableUsername(mixed $raw): array
    {
        $username = is_string($raw) ? trim($raw) : '';
        if ($username === '') {
            return [null, 'Username is required.'];
        }
        if (preg_match('/^[a-z0-9_]{3,30}$/', $username) !== 1) {
            return [null, 'Username must be 3–30 characters using lowercase letters, numbers, and underscores only.'];
        }
        if (in_array($username, self::RESERVED_HANDLES, true)) {
            return [null, 'That username is reserved and cannot be used.'];
        }
        return [$username, null];
    }

    /**
     * Validate display name (2..60 UTF-8 characters, single-line, no ASCII control chars).
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function validateDisplayName(mixed $raw, int $min = 2, int $max = 60): array
    {
        if (!is_string($raw)) {
            return [null, 'Display name is required.'];
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [null, 'Display name is required.'];
        }

        if (preg_match('/[\x00-\x1F\x7F]/u', $trimmed) === 1) {
            return [null, 'Display name cannot contain control characters or line breaks.'];
        }

        $len = mb_strlen($trimmed, 'UTF-8');
        if ($len < $min || $len > $max) {
            return [null, "Display name must be between {$min} and {$max} characters."];
        }

        return [$trimmed, null];
    }

    /**
     * Validate username_color against the Obsidian Bordeaux WCAG 2.2 AA palette allowlist.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function validateUsernameColor(mixed $raw): array
    {
        if (!is_string($raw)) {
            return [null, 'Username color must be a valid hex code.'];
        }

        $hex = strtoupper(trim($raw));
        if ($hex === '') {
            return [null, 'Username color is required.'];
        }

        $palette = self::palette();
        $allowed = $palette['username_colors'] ?? [];
        if (!is_array($allowed) || !array_key_exists($hex, $allowed)) {
            return [null, 'Selected username color is not in the accessible palette.'];
        }

        return [$hex, null];
    }

    /**
     * @return list<string>
     */
    public static function reservedHandles(): array
    {
        return self::RESERVED_HANDLES;
    }

    /**
     * @return array<string, mixed>
     */
    public static function palette(): array
    {
        if (self::$paletteCache === null) {
            $path = dirname(__DIR__) . '/Config/palette.php';
            $loaded = is_file($path) ? require $path : [];
            self::$paletteCache = is_array($loaded) ? $loaded : [];
        }
        return self::$paletteCache;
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
        if ($len > 128) {
            return 'Password must not exceed 128 characters.';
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
