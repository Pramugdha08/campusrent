<?php

declare(strict_types=1);

namespace CampusRent\Database;

use CampusRent\Exceptions\DataAccessException;
use PDO;
use PDOException;

/**
 * Factory responsible for creating a properly configured PDO connection
 * from the centralized config/database.php configuration.
 */
class DatabaseConnection
{
    /**
     * @param array<string, mixed>|null $config Optional override configuration array
     */
    public static function create(?array $config = null): PDO
    {
        $cfg = $config ?? require dirname(__DIR__, 2) . '/config/database.php';

        $driver = (string) ($cfg['driver'] ?? 'mysql');
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (int) ($cfg['port'] ?? 3306);
        $database = (string) ($cfg['database'] ?? 'campusrent');
        $username = (string) ($cfg['username'] ?? 'root');
        $password = (string) ($cfg['password'] ?? '');
        $charset = (string) ($cfg['charset'] ?? 'utf8mb4');

        $options = $cfg['options'] ?? [];
        $options[PDO::ATTR_ERRMODE] = PDO::ERRMODE_EXCEPTION;
        $options[PDO::ATTR_DEFAULT_FETCH_MODE] = PDO::FETCH_ASSOC;
        $options[PDO::ATTR_EMULATE_PREPARES] = false;

        try {
            if ($driver === 'mysql') {
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $host,
                    $port,
                    $database,
                    $charset
                );
                $pdo = new PDO($dsn, $username, $password, $options);
                // Enforce UTF-8 collation and strict SQL mode (prevents XAMPP from silently clamping negative coin_balance to 0)
                $pdo->exec("SET NAMES {$charset} COLLATE utf8mb4_unicode_ci");
                $pdo->exec(
                    "SET SESSION sql_mode = IF(" .
                    "FIND_IN_SET('STRICT_TRANS_TABLES', @@SESSION.sql_mode) = 0, " .
                    "CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_TRANS_TABLES'), " .
                    "@@SESSION.sql_mode)"
                );
                return $pdo;
            }

            if ($driver === 'sqlite') {
                $dsn = 'sqlite:' . $database;
                $pdo = new PDO($dsn, null, null, $options);
                $pdo->exec('PRAGMA foreign_keys = ON;');
                return $pdo;
            }

            throw new DataAccessException('Unsupported database driver configured.');
        } catch (PDOException $e) {
            error_log('[CampusRent DB] Connection failed: ' . $e->getMessage());
            throw new DataAccessException(
                'Unable to connect to the database. Please verify database configuration and try again.',
                (int) $e->getCode(),
                $e
            );
        }
    }
}
