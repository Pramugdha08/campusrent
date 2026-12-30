<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Models\Student;
use PDO;

/**
 * UserRepository — Member 1 (M1 Auth / M2 Profile).
 *
 * Implements the shared UserRepositoryInterface from Contracts.php using
 * the centralized PDO connection from Database::getInstance().
 *
 * SQL only. Validation, hashing, and initial coin grants live in AuthService.
 */
class UserRepository implements UserRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    public function findById(int $id): ?Student
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, usn, branch, admission_year, expected_graduation_year, password_hash, coin_balance, is_verified, verified_at, created_at
             FROM students
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? Student::fromArray($row) : null;
    }

    public function findByEmail(string $email): ?Student
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, usn, branch, admission_year, expected_graduation_year, password_hash, coin_balance, is_verified, verified_at, created_at
             FROM students
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => strtolower(trim($email))]);
        $row = $stmt->fetch();

        return $row !== false ? Student::fromArray($row) : null;
    }

    public function findByUsn(string $usn): ?Student
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, usn, branch, admission_year, expected_graduation_year, password_hash, coin_balance, is_verified, verified_at, created_at
             FROM students
             WHERE usn = :usn
             LIMIT 1'
        );
        $stmt->execute([':usn' => strtoupper(trim($usn))]);
        $row = $stmt->fetch();

        return $row !== false ? Student::fromArray($row) : null;
    }

    /**
     * Persists a new Student record. Leaves coin_balance at the database default (0);
     * CoinService::grantInitialCoins() is the sole authority for crediting coins.
     */
    public function save(Student $student): Student
    {
        if ($student->getId() === null) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO students (name, email, usn, branch, admission_year, expected_graduation_year, password_hash, is_verified)
                 VALUES (:name, :email, :usn, :branch, :admission_year, :expected_graduation_year, :password_hash, :is_verified)'
            );
            $stmt->execute([
                ':name' => $student->getName(),
                ':email' => strtolower(trim($student->getEmail())),
                ':usn' => strtoupper(trim($student->getUsn())),
                ':branch' => $student->getBranch(),
                ':admission_year' => $student->getAdmissionYear(),
                ':expected_graduation_year' => $student->getExpectedGraduationYear(),
                ':password_hash' => $student->getPasswordHash(),
                ':is_verified' => (int) $student->isVerified(),
            ]);

            $id = (int) $this->pdo->lastInsertId();
            return $this->findById($id) ?? $student;
        }

        // Existing student update: intentionally never modifies coin_balance or password_hash here
        $stmt = $this->pdo->prepare(
            'UPDATE students
             SET name = :name,
                 email = :email,
                 usn = :usn,
                 branch = :branch,
                 admission_year = :admission_year,
                 expected_graduation_year = :expected_graduation_year
             WHERE id = :id'
        );
        $stmt->execute([
            ':name' => $student->getName(),
            ':email' => strtolower(trim($student->getEmail())),
            ':usn' => strtoupper(trim($student->getUsn())),
            ':branch' => $student->getBranch(),
            ':admission_year' => $student->getAdmissionYear(),
            ':expected_graduation_year' => $student->getExpectedGraduationYear(),
            ':id' => $student->getId(),
        ]);

        return $this->findById($student->getId()) ?? $student;
    }

    /**
     * Updates an unverified account's email to an eligible Cambridge email and resets verification.
     */
    public function updateInstitutionalEmail(
        int $studentId,
        string $email,
        string $branch,
        int $admissionYear,
        int $expectedGraduationYear
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE students
             SET email = :email,
                 branch = :branch,
                 admission_year = :admission_year,
                 expected_graduation_year = :expected_graduation_year,
                 is_verified = 0,
                 verified_at = NULL
             WHERE id = :id'
        );
        $stmt->execute([
            ':email' => strtolower(trim($email)),
            ':branch' => strtoupper(trim($branch)),
            ':admission_year' => $admissionYear,
            ':expected_graduation_year' => $expectedGraduationYear,
            ':id' => $studentId,
        ]);
    }

    public function markEmailVerified(int $studentId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE students
             SET is_verified = 1,
                 verified_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([':id' => $studentId]);
    }

    /**
     * Executes SELECT coin_balance FROM students WHERE id = ? FOR UPDATE
     * inside an active database transaction.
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
     * Called exclusively by CoinService inside an active transaction.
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
