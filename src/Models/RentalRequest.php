<?php

declare(strict_types=1);

namespace CampusRent\Models;

use CampusRent\Enums\RentalStatus;
use CampusRent\Exceptions\InvalidStateException;

/**
 * RentalRequest domain model (shared contract with Member 3 — M5 Rental).
 * Enforces approved RentalStatus transitions from Design Doc Section 5.1.
 */
class RentalRequest extends Transaction
{
    /** @var array<string, list<string>> */
    private const ALLOWED_TRANSITIONS = [
        'Requested' => ['Accepted', 'Rejected', 'Cancelled'],
        'Accepted' => ['AwaitingHandover', 'Cancelled'],
        'AwaitingHandover' => ['Rented', 'Cancelled'],
        'Rented' => ['Returned'],
        'Returned' => [],
        'Rejected' => [],
        'Cancelled' => [],
    ];

    public function __construct(
        ?int $id,
        int $itemId,
        private int $renterId,
        private int $ownerId,
        private string $startDate,
        private string $returnDate,
        private int $days,
        private int $cost,
        private RentalStatus $status = RentalStatus::Requested,
        ?string $createdAt = null
    ) {
        parent::__construct($id, $itemId, $createdAt);
    }

    public function getRenterId(): int
    {
        return $this->renterId;
    }

    public function getOwnerId(): int
    {
        return $this->ownerId;
    }

    public function getStartDate(): string
    {
        return $this->startDate;
    }

    public function getReturnDate(): string
    {
        return $this->returnDate;
    }

    public function getDays(): int
    {
        return $this->days;
    }

    public function getCost(): int
    {
        return $this->cost;
    }

    public function getStatus(): RentalStatus
    {
        return $this->status;
    }

    public function assertTransition(RentalStatus $newStatus): void
    {
        $allowed = self::ALLOWED_TRANSITIONS[$this->status->value] ?? [];
        if (!in_array($newStatus->value, $allowed, true)) {
            throw new InvalidStateException(
                sprintf('Cannot transition rental status from %s to %s.', $this->status->value, $newStatus->value)
            );
        }
    }

    public function accept(): void
    {
        $this->assertTransition(RentalStatus::Accepted);
        $this->status = RentalStatus::Accepted;
    }

    public function reject(): void
    {
        $this->assertTransition(RentalStatus::Rejected);
        $this->status = RentalStatus::Rejected;
    }

    public function markAwaitingHandover(): void
    {
        $this->assertTransition(RentalStatus::AwaitingHandover);
        $this->status = RentalStatus::AwaitingHandover;
    }

    public function markRented(): void
    {
        $this->assertTransition(RentalStatus::Rented);
        $this->status = RentalStatus::Rented;
    }

    public function complete(): void
    {
        $this->assertTransition(RentalStatus::Returned);
        $this->status = RentalStatus::Returned;
    }

    public function cancel(): void
    {
        $this->assertTransition(RentalStatus::Cancelled);
        $this->status = RentalStatus::Cancelled;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            itemId: (int) $row['item_id'],
            renterId: (int) $row['renter_id'],
            ownerId: (int) $row['owner_id'],
            startDate: (string) $row['start_date'],
            returnDate: (string) $row['return_date'],
            days: (int) $row['days'],
            cost: (int) $row['cost'],
            status: RentalStatus::from((string) $row['status']),
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null
        );
    }
}
