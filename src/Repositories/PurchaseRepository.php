<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\PurchaseStatus;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\PurchaseTransaction;
use PDO;

/**
 * Repository for purchase transactions (M6 Purchase).
 *
 * SQL only. Business rules, authorization, and coin/handover orchestration
 * live in PurchaseService.
 */
class PurchaseRepository implements PurchaseRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    public function findById(int $purchaseId): ?PurchaseTransaction
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, item_id, buyer_id, seller_id, handover_id, amount, status, completed_at, created_at
             FROM purchases
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $purchaseId]);
        $row = $stmt->fetch();

        return $row !== false ? PurchaseTransaction::fromArray($row) : null;
    }

    /**
     * Acquires a row-level write lock (FOR UPDATE) on a purchase record.
     * MUST be invoked inside an active database transaction.
     */
    public function findByIdForUpdate(int $purchaseId): ?PurchaseTransaction
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, item_id, buyer_id, seller_id, handover_id, amount, status, completed_at, created_at
             FROM purchases
             WHERE id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $purchaseId]);
        $row = $stmt->fetch();

        return $row !== false ? PurchaseTransaction::fromArray($row) : null;
    }

    /**
     * Temporary row-level lock (FOR UPDATE) on the item's status inside an active
     * transaction until Member 2 adds lockById() to ItemRepositoryInterface.
     * Serializes concurrent purchases and rental acceptances on the same item.
     */
    public function lockItemStatus(int $itemId): ?ItemStatus
    {
        $stmt = $this->pdo->prepare(
            'SELECT status
             FROM items
             WHERE id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $itemId]);
        $status = $stmt->fetchColumn();

        return $status !== false ? ItemStatus::from((string) $status) : null;
    }

    public function save(PurchaseTransaction $purchase): PurchaseTransaction
    {
        if ($purchase->getId() === null) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO purchases (
                    item_id, buyer_id, seller_id, handover_id, amount, status, completed_at
                 ) VALUES (
                    :item_id, :buyer_id, :seller_id, :handover_id, :amount, :status, :completed_at
                 )'
            );
            $stmt->execute([
                ':item_id' => $purchase->getItemId(),
                ':buyer_id' => $purchase->getBuyerId(),
                ':seller_id' => $purchase->getSellerId(),
                ':handover_id' => $purchase->getHandoverId(),
                ':amount' => $purchase->getAmount(),
                ':status' => $purchase->getStatus()->value,
                ':completed_at' => $purchase->getCompletedAt(),
            ]);

            $id = (int) $this->pdo->lastInsertId();
            return $this->findById($id) ?? $purchase;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE purchases
             SET handover_id = :handover_id,
                 status = :status,
                 completed_at = :completed_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':handover_id' => $purchase->getHandoverId(),
            ':status' => $purchase->getStatus()->value,
            ':completed_at' => $purchase->getCompletedAt(),
            ':id' => $purchase->getId(),
        ]);

        return $this->findById($purchase->getId()) ?? $purchase;
    }

    public function updateStatus(int $purchaseId, PurchaseStatus $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE purchases
             SET status = :status
             WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status->value,
            ':id' => $purchaseId,
        ]);
    }

    /**
     * Lists purchases where the given student acts as buyer or seller, newest first.
     *
     * @return PurchaseTransaction[]
     */
    public function findByUser(int $studentId, string $role): array
    {
        $normalizedRole = strtolower(trim($role));
        $column = match ($normalizedRole) {
            'buyer' => 'buyer_id',
            'seller' => 'seller_id',
            default => throw new ValidationException('Invalid purchase role filter. Expected "buyer" or "seller".'),
        };

        $stmt = $this->pdo->prepare(
            "SELECT id, item_id, buyer_id, seller_id, handover_id, amount, status, completed_at, created_at
             FROM purchases
             WHERE {$column} = :student_id
             ORDER BY created_at DESC, id DESC"
        );
        $stmt->execute([':student_id' => $studentId]);

        $results = [];
        foreach ($stmt->fetchAll() as $row) {
            $results[] = PurchaseTransaction::fromArray($row);
        }
        return $results;
    }

    /**
     * Links a campus handover record to this purchase once.
     */
    public function linkHandover(int $purchaseId, int $handoverId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE purchases
             SET handover_id = :handover_id
             WHERE id = :id
               AND handover_id IS NULL'
        );
        $stmt->execute([
            ':handover_id' => $handoverId,
            ':id' => $purchaseId,
        ]);
    }

    /**
     * Atomically marks an AwaitingHandover purchase as Completed with a timestamp.
     * Prevents cancelled or already-completed purchases from being marked Completed.
     */
    public function markCompleted(int $purchaseId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE purchases
             SET status = :completed_status,
                 completed_at = NOW()
             WHERE id = :id
               AND status = :awaiting_handover_status
               AND completed_at IS NULL'
        );
        $stmt->execute([
            ':completed_status' => PurchaseStatus::Completed->value,
            ':id' => $purchaseId,
            ':awaiting_handover_status' => PurchaseStatus::AwaitingHandover->value,
        ]);
    }
}
