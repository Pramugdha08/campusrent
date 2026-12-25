<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Enums\CoinTxnType;
use CampusRent\Enums\RefType;
use CampusRent\Models\CoinTransaction;
use PDO;

/**
 * Repository for the immutable coin_transactions ledger (M7 / M9).
 *
 * SQL only. No update() or delete() methods exist because the ledger is
 * strictly append-only (also enforced by database triggers).
 */
class CoinTransactionRepository
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    public function save(CoinTransaction $transaction): CoinTransaction
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO coin_transactions (student_id, amount, txn_type, ref_type, ref_id, description)
             VALUES (:student_id, :amount, :txn_type, :ref_type, :ref_id, :description)'
        );
        $stmt->execute([
            ':student_id' => $transaction->getStudentId(),
            ':amount' => $transaction->getAmount(),
            ':txn_type' => $transaction->getType()->value,
            ':ref_type' => $transaction->getRefType()?->value,
            ':ref_id' => $transaction->getRefId(),
            ':description' => $transaction->getDescription(),
        ]);

        $id = (int) $this->pdo->lastInsertId();
        return $this->findById($id) ?? $transaction;
    }

    public function findById(int $id): ?CoinTransaction
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, student_id, amount, txn_type, ref_type, ref_id, description, created_at
             FROM coin_transactions
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? CoinTransaction::fromArray($row) : null;
    }

    /**
     * Returns paginated coin history ordered newest-first.
     *
     * @return CoinTransaction[]
     */
    public function findByStudent(int $studentId, int $limit = 15, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, student_id, amount, txn_type, ref_type, ref_id, description, created_at
             FROM coin_transactions
             WHERE student_id = :student_id
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':student_id', $studentId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $results = [];
        foreach ($stmt->fetchAll() as $row) {
            $results[] = CoinTransaction::fromArray($row);
        }
        return $results;
    }

    public function countByStudent(int $studentId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM coin_transactions WHERE student_id = :student_id'
        );
        $stmt->execute([':student_id' => $studentId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array{total_credits: int, total_debits: int, txn_count: int}
     */
    public function getSummaryByStudent(int $studentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) AS total_credits,
                COALESCE(SUM(CASE WHEN amount < 0 THEN ABS(amount) ELSE 0 END), 0) AS total_debits,
                COUNT(*) AS txn_count
             FROM coin_transactions
             WHERE student_id = :student_id'
        );
        $stmt->execute([':student_id' => $studentId]);
        $row = $stmt->fetch();

        return [
            'total_credits' => (int) ($row['total_credits'] ?? 0),
            'total_debits' => (int) ($row['total_debits'] ?? 0),
            'txn_count' => (int) ($row['txn_count'] ?? 0),
        ];
    }

    public function hasSignupGrant(int $studentId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1
             FROM coin_transactions
             WHERE student_id = :student_id
               AND txn_type = :txn_type
             LIMIT 1'
        );
        $stmt->execute([
            ':student_id' => $studentId,
            ':txn_type' => CoinTxnType::Signup->value,
        ]);
        return $stmt->fetchColumn() !== false;
    }

    public function findByStudentTypeAndRef(
        int $studentId,
        CoinTxnType $type,
        RefType $refType,
        int $refId
    ): ?CoinTransaction {
        $stmt = $this->pdo->prepare(
            'SELECT id, student_id, amount, txn_type, ref_type, ref_id, description, created_at
             FROM coin_transactions
             WHERE student_id = :student_id
               AND txn_type = :txn_type
               AND ref_type = :ref_type
               AND ref_id = :ref_id
             LIMIT 1'
        );
        $stmt->execute([
            ':student_id' => $studentId,
            ':txn_type' => $type->value,
            ':ref_type' => $refType->value,
            ':ref_id' => $refId,
        ]);
        $row = $stmt->fetch();

        return $row !== false ? CoinTransaction::fromArray($row) : null;
    }

    public function existsByTypeAndRef(CoinTxnType $type, RefType $refType, int $refId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1
             FROM coin_transactions
             WHERE txn_type = :txn_type
               AND ref_type = :ref_type
               AND ref_id = :ref_id
             LIMIT 1'
        );
        $stmt->execute([
            ':txn_type' => $type->value,
            ':ref_type' => $refType->value,
            ':ref_id' => $refId,
        ]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return CoinTransaction[]
     */
    public function findByReference(RefType $refType, int $refId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, student_id, amount, txn_type, ref_type, ref_id, description, created_at
             FROM coin_transactions
             WHERE ref_type = :ref_type
               AND ref_id = :ref_id
             ORDER BY created_at ASC, id ASC'
        );
        $stmt->execute([
            ':ref_type' => $refType->value,
            ':ref_id' => $refId,
        ]);

        $results = [];
        foreach ($stmt->fetchAll() as $row) {
            $results[] = CoinTransaction::fromArray($row);
        }
        return $results;
    }
}
