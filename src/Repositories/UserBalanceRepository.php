<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Models\Student;
use PDO;

/**
 * Data-access repository for reading and row-locking student coin balances.
 *
 * SQL only. Business rules live strictly in CoinService.
 * Member 1's full UserRepository (findByEmail, save, etc.) can extend or reuse
 * the same lockBalance() / updateBalance() SQL convention.
 */
class UserBalanceRepository
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    public function findById(int $studentId): ?Student
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, usn, branch, admission_year, expected_graduation_year, password_hash, coin_balance, is_verified, verified_at, created_at
             FROM students
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $studentId]);
        $row = $stmt->fetch();

        return $row !== false ? Student::fromArray($row) : null;
    }

    public function exists(int $studentId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM students WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $studentId]);
        return $stmt->fetchColumn() !== false;
    }

    public function getBalance(int $studentId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT coin_balance FROM students WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $studentId]);
        $balance = $stmt->fetchColumn();

        if ($balance === false) {
            throw new NotFoundException('Student account not found.');
        }

        return (int) $balance;
    }

    /**
     * Acquires a row-level write lock (FOR UPDATE) on the student's balance row.
     * MUST be invoked inside an active database transaction.
     */
    public function lockBalance(int $studentId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT coin_balance FROM students WHERE id = :id FOR UPDATE'
        );
        $stmt->execute([':id' => $studentId]);
        $balance = $stmt->fetchColumn();

        if ($balance === false) {
            throw new NotFoundException('Student account not found.');
        }

        return (int) $balance;
    }

    /**
     * Persists a new coin balance. Must ONLY be called by CoinService
     * inside an active transaction after acquiring lockBalance().
     */
    public function updateBalance(int $studentId, int $newBalance): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE students SET coin_balance = :balance WHERE id = :id'
        );
        $stmt->execute([
            ':balance' => $newBalance,
            ':id' => $studentId,
        ]);
    }
}
