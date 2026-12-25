<?php

declare(strict_types=1);

namespace CampusRent\Support;

/**
 * Session-bound CSRF protection helper aligned with Member 1's M10 CsrfGuard contract.
 */
class CsrfGuard
{
    private const SESSION_KEY = 'csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            Session::set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public static function verify(?string $submittedToken): bool
    {
        $expected = Session::get(self::SESSION_KEY);
        if (!is_string($expected) || !is_string($submittedToken) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $submittedToken);
    }
}
