<?php

declare(strict_types=1);

namespace CampusRent\Support;

/**
 * Session-bound CSRF protection helper (M10 Common Utilities).
 */
class CsrfGuard
{
    private const DEFAULT_SESSION_KEY = 'csrf_token';

    private static function sessionKey(): string
    {
        return (string) campusrent_config('session_csrf_token_key', self::DEFAULT_SESSION_KEY);
    }

    public static function token(): string
    {
        $key = self::sessionKey();
        $token = Session::get($key);
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            Session::set($key, $token);
        }
        return $token;
    }

    public static function rotate(): string
    {
        $key = self::sessionKey();
        $token = bin2hex(random_bytes(32));
        Session::set($key, $token);
        return $token;
    }

    public static function verify(?string $submittedToken): bool
    {
        $expected = Session::get(self::sessionKey());
        if (!is_string($expected) || !is_string($submittedToken) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $submittedToken);
    }

    public static function field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(self::token()) . '">';
    }
}
