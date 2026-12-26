<?php

declare(strict_types=1);

namespace CampusRent\Support;

/**
 * Shared input normalization and validation helpers (M10 Common Utilities).
 */
class Validator
{
    public static function cleanString(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function normalizeUsn(string $usn): string
    {
        return strtoupper(trim($usn));
    }

    public static function isValidEmail(string $email): bool
    {
        return strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Validates a college USN (alphanumeric, 5 to 20 chars, e.g. 1CD24CS185).
     */
    public static function isValidUsn(string $usn): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{5,20}$/', $usn);
    }

    /**
     * Prevents open redirects by allowing only local relative application paths.
     */
    public static function sanitizeRedirectPath(?string $target, string $fallback = 'dashboard.php'): string
    {
        if ($target === null) {
            return $fallback;
        }

        $trimmed = trim($target);
        if ($trimmed === '') {
            return $fallback;
        }

        // Strip configured base_url prefix when present so url() never doubles it
        $base = rtrim((string) campusrent_config('base_url', ''), '/');
        if ($base !== '' && str_starts_with($trimmed, $base . '/')) {
            $trimmed = substr($trimmed, strlen($base) + 1);
        }

        // Reject absolute URLs, protocol-relative URLs, backslashes, or control characters
        if (
            str_contains($trimmed, '://') ||
            str_starts_with($trimmed, '//') ||
            str_contains($trimmed, '\\') ||
            str_contains($trimmed, '..') ||
            preg_match('/[\r\n\0]/', $trimmed) === 1
        ) {
            return $fallback;
        }

        // Only allow known simple local PHP paths (optional query/fragment)
        if (preg_match('/^\/?[a-zA-Z0-9_\-]+\.php(\?[a-zA-Z0-9_\-=&%]+)?(#[a-zA-Z0-9_\-]+)?$/', $trimmed) !== 1) {
            return $fallback;
        }

        return ltrim($trimmed, '/');
    }
}
