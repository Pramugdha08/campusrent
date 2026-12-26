<?php

declare(strict_types=1);

namespace CampusRent\Support;

/**
 * Shared Session helper (M10 Common Utilities).
 *
 * Provides:
 *   - Safe session initialization with HttpOnly, SameSite=Lax, and strict mode
 *   - Idle session timeout / expiry enforcement
 *   - Session ID regeneration (session fixation defense)
 *   - Flash message helpers
 *   - Complete logout destruction including cookie cleanup
 */
class Session
{
    private const LAST_ACTIVITY_KEY = '_last_activity';
    private const EXPIRED_FLAG_KEY = '_session_expired';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');

            $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => $isHttps,
            ]);
            session_start();
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            self::enforceTimeout();
        }
    }

    /**
     * Checks whether the active authenticated session exceeded its idle timeout.
     * Clears auth state while preserving a one-time expired flag for the login screen.
     */
    public static function enforceTimeout(?int $timeoutSeconds = null, ?int $now = null): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }

        $timeout = $timeoutSeconds ?? (int) campusrent_config('session_timeout_seconds', 1800);
        if ($timeout <= 0) {
            return false;
        }

        $studentIdKey = (string) campusrent_config('session_student_id_key', 'student_id');
        if (!isset($_SESSION[$studentIdKey])) {
            return false;
        }

        $currentTime = $now ?? time();
        $lastActivity = isset($_SESSION[self::LAST_ACTIVITY_KEY]) ? (int) $_SESSION[self::LAST_ACTIVITY_KEY] : 0;

        if ($lastActivity > 0 && ($currentTime - $lastActivity) > $timeout) {
            $_SESSION = [];
            if (!headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION[self::EXPIRED_FLAG_KEY] = true;
            return true;
        }

        $_SESSION[self::LAST_ACTIVITY_KEY] = $currentTime;
        return false;
    }

    public static function touch(?int $timestamp = null): void
    {
        self::start();
        $_SESSION[self::LAST_ACTIVITY_KEY] = $timestamp ?? time();
    }

    public static function consumeExpiredFlag(): bool
    {
        self::start();
        $expired = !empty($_SESSION[self::EXPIRED_FLAG_KEY]);
        unset($_SESSION[self::EXPIRED_FLAG_KEY]);
        return $expired;
    }

    public static function has(string $key): bool
    {
        self::start();
        return array_key_exists($key, $_SESSION);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    public static function flash(string $key, mixed $value): void
    {
        self::start();
        $_SESSION['_flash'][$key] = $value;
    }

    public static function pullFlash(string $key, mixed $default = null): mixed
    {
        self::start();
        $value = $_SESSION['_flash'][$key] ?? $default;
        unset($_SESSION['_flash'][$key]);
        return $value;
    }

    public static function regenerate(): void
    {
        self::start();
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!headers_sent() && ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    [
                        'expires' => time() - 42000,
                        'path' => $params['path'] ?: '/',
                        'domain' => $params['domain'] ?: '',
                        'secure' => (bool) $params['secure'],
                        'httponly' => (bool) $params['httponly'],
                        'samesite' => $params['samesite'] ?: 'Lax',
                    ]
                );
            }
            session_destroy();
        }
    }
}
