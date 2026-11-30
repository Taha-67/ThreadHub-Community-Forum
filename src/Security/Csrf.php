<?php

declare(strict_types=1);

namespace ThreadHub\Security;

use ThreadHub\AuthorizationException;

final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function rotate(): string
    {
        $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        return $_SESSION[self::SESSION_KEY];
    }

    public static function verify(?string $submittedToken): bool
    {
        $sessionToken = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($sessionToken) || $sessionToken === '' || !is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $submittedToken);
    }

    public static function requireValid(?string $submittedToken): void
    {
        if (!self::verify($submittedToken)) {
            throw new AuthorizationException('Invalid or missing security token. Please refresh and try again.');
        }
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . Escape::attr(self::token()) . '">';
    }
}
