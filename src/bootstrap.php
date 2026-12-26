<?php

declare(strict_types=1);

/**
 * CampusRent Bootstrap & PSR-4-style Autoloader
 *
 * Usage: require_once __DIR__ . '/../src/bootstrap.php';
 */
define('CAMPUSRENT_ROOT', dirname(__DIR__));

// Load app configuration
$appConfig = require CAMPUSRENT_ROOT . '/config/app.php';
date_default_timezone_set($appConfig['timezone'] ?? 'Asia/Kolkata');

// Load typed exceptions (multiple classes live in one file)
require_once CAMPUSRENT_ROOT . '/src/Exceptions/CampusRentExceptions.php';
require_once __DIR__ . '/Repositories/Contracts.php';
spl_autoload_register(static function (string $class): void {
    $prefix = 'CampusRent\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = CAMPUSRENT_ROOT . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

// Helper function to read app config values
if (!function_exists('campusrent_config')) {
    function campusrent_config(string $key, mixed $default = null): mixed
    {
        static $config = null;
        if ($config === null) {
            $config = require CAMPUSRENT_ROOT . '/config/app.php';
        }
        return $config[$key] ?? $default;
    }
}

// Helper for safe HTML escaping in views
if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

// Helper for URLs respecting XAMPP subdirectory base_url
if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = rtrim((string) campusrent_config('base_url', ''), '/');
        $path = ltrim($path, '/');
        return $path === '' ? ($base ?: '/') : ($base . '/' . $path);
    }
}
