<?php

declare(strict_types=1);

namespace CampusRent\Database;

use CampusRent\Exceptions\DataAccessException;
use PDO;
use PDOException;
use Throwable;

/**
 * Shared singleton Database manager (M9 Data Access).
 *
 * Provides:
 *   - Reusable PDO connection
 *   - Nested-safe transaction boundaries (begin / commit / rollback)
 *   - Convenience transaction(callable) wrapper that guarantees rollback on failure
 *
 * Usage by all Members (M1, M2, M3, M4):
 *   $db = Database::getInstance();
 *   $pdo = $db->getConnection();
 *   $db->transaction(function () { ... });
 */
class Database
{
    private static ?self $instance = null;

    private PDO $pdo;

    /** Tracks nested transaction depth so inner services compose cleanly. */
    private int $transactionDepth = 0;

    /**
     * @param array<string, mixed>|null $config
     */
    private function __construct(?array $config = null)
    {
        $this->pdo = DatabaseConnection::create($config);
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Allows injecting a custom config or PDO instance (useful for isolated tests).
     *
     * @param array<string, mixed>|null $config
     */
    public static function configure(?array $config = null, ?PDO $pdo = null): self
    {
        if ($pdo !== null) {
            $reflection = new \ReflectionClass(self::class);
            /** @var self $instance */
            $instance = $reflection->newInstanceWithoutConstructor();
            $instance->pdo = $pdo;
            $instance->transactionDepth = 0;
            self::$instance = $instance;
            return $instance;
        }

        self::$instance = new self($config);
        return self::$instance;
    }

    /**
     * Resets the singleton instance (primarily for test isolation).
     */
    public static function reset(): void
    {
        self::$instance = null;
    }

    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * Begins a database transaction, or creates a SAVEPOINT if already inside one.
     */
    public function begin(): void
    {
        try {
            if ($this->transactionDepth === 0) {
                $this->pdo->beginTransaction();
            } else {
                $savepoint = 'sp_level_' . $this->transactionDepth;
                $this->pdo->exec("SAVEPOINT {$savepoint}");
            }
            $this->transactionDepth++;
        } catch (PDOException $e) {
            error_log('[CampusRent DB] begin() failed: ' . $e->getMessage());
            throw new DataAccessException('Failed to start database transaction.', (int) $e->getCode(), $e);
        }
    }

    /**
     * Commits the current database transaction, or releases the inner SAVEPOINT.
     */
    public function commit(): void
    {
        if ($this->transactionDepth === 0) {
            throw new DataAccessException('Cannot commit: no active database transaction.');
        }

        try {
            $this->transactionDepth--;
            if ($this->transactionDepth === 0) {
                $this->pdo->commit();
            } else {
                $savepoint = 'sp_level_' . $this->transactionDepth;
                $this->pdo->exec("RELEASE SAVEPOINT {$savepoint}");
            }
        } catch (PDOException $e) {
            error_log('[CampusRent DB] commit() failed: ' . $e->getMessage());
            throw new DataAccessException('Failed to commit database transaction.', (int) $e->getCode(), $e);
        }
    }

    /**
     * Rolls back the current database transaction, or rolls back to the inner SAVEPOINT.
     */
    public function rollback(): void
    {
        if ($this->transactionDepth === 0) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return;
        }

        try {
            $this->transactionDepth--;
            if ($this->transactionDepth === 0) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } else {
                $savepoint = 'sp_level_' . $this->transactionDepth;
                $this->pdo->exec("ROLLBACK TO SAVEPOINT {$savepoint}");
            }
        } catch (PDOException $e) {
            error_log('[CampusRent DB] rollback() failed: ' . $e->getMessage());
            throw new DataAccessException('Failed to roll back database transaction.', (int) $e->getCode(), $e);
        }
    }

    /**
     * Executes a callback inside an atomic transaction.
     * Supports nesting via SAVEPOINTs so CoinService composes safely inside
     * RentalService or PurchaseService transactions.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $this->begin();
        try {
            $result = $callback($this->pdo);
            $this->commit();
            return $result;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    private function __clone()
    {
    }
}
