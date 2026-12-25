<?php

declare(strict_types=1);

namespace CampusRent\Models;

use CampusRent\Enums\PurchaseStatus;
use CampusRent\Exceptions\InvalidStateException;

/**
 * PurchaseTransaction domain model (shared contract with Member 3 — M6 Purchase).
 * Enforces approved PurchaseStatus transitions from Design Doc Section 5.3.
 */
class PurchaseTransaction extends Transaction
{
    /** @var array<string, list<string>> */
    private const ALLOWED_TRANSITIONS = [
        'Confirmed' => ['AwaitingHandover', 'Cancelled'],
        'AwaitingHandover' => ['Completed', 'Cancelled'],
        'Completed' => [],
        'Cancelled' => [],
    ];

    public function __construct(
        ?int $id,
        int $itemId,
        private int $buyerId,
        private int $sellerId,
        private int $amount,
        private PurchaseStatus $status = PurchaseStatus::Confirmed,
        private ?int $handoverId = null,
        private ?string $completedAt = null,
        ?string $createdAt = null
    ) {
        parent::__construct($id, $itemId, $createdAt);
    }

    public function getBuyerId(): int
    {
        return $this->buyerId;
    }

    public function getSellerId(): int
    {
        return $this->sellerId;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getStatus(): PurchaseStatus
    {
        return $this->status;
    }

    public function getHandoverId(): ?int
    {
        return $this->handoverId;
    }

    public function getCompletedAt(): ?string
    {
        return $this->completedAt;
    }

    public function assertTransition(PurchaseStatus $newStatus): void
    {
        $allowed = self::ALLOWED_TRANSITIONS[$this->status->value] ?? [];
        if (!in_array($newStatus->value, $allowed, true)) {
            throw new InvalidStateException(
                sprintf('Cannot transition purchase status from %s to %s.', $this->status->value, $newStatus->value)
            );
        }
    }

    public function markAwaitingHandover(): void
    {
        $this->assertTransition(PurchaseStatus::AwaitingHandover);
        $this->status = PurchaseStatus::AwaitingHandover;
    }

    public function complete(): void
    {
        $this->assertTransition(PurchaseStatus::Completed);
        $this->status = PurchaseStatus::Completed;
    }

    public function cancel(): void
    {
        $this->assertTransition(PurchaseStatus::Cancelled);
        $this->status = PurchaseStatus::Cancelled;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            itemId: (int) $row['item_id'],
            buyerId: (int) $row['buyer_id'],
            sellerId: (int) $row['seller_id'],
            amount: (int) $row['amount'],
            status: PurchaseStatus::from((string) $row['status']),
            handoverId: isset($row['handover_id']) && $row['handover_id'] !== null ? (int) $row['handover_id'] : null,
            completedAt: isset($row['completed_at']) && $row['completed_at'] !== null ? (string) $row['completed_at'] : null,
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null
        );
    }
}
