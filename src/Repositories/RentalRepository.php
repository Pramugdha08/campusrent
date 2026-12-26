<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\RentalStatus;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Rental;
use CampusRent\Models\RentalRequest;
use PDO;

/**
 * Repository for rental requests and active/completed rental records (M5 Rental).
 *
 * SQL only. Business rules, overlap enforcement, authorization, and coin/handover
 * orchestration live in RentalService.
 */
class RentalRepository implements RentalRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    public function findById(int $requestId): ?RentalRequest
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, item_id, renter_id, owner_id, start_date, return_date, days, cost, status, created_at
             FROM rental_requests
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $requestId]);
        $row = $stmt->fetch();

        return $row !== false ? RentalRequest::fromArray($row) : null;
    }

    /**
     * Acquires a row-level write lock (FOR UPDATE) on a rental request.
     * MUST be invoked inside an active database transaction.
     */
    public function findByIdForUpdate(int $requestId): ?RentalRequest
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, item_id, renter_id, owner_id, start_date, return_date, days, cost, status, created_at
             FROM rental_requests
             WHERE id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $requestId]);
        $row = $stmt->fetch();

        return $row !== false ? RentalRequest::fromArray($row) : null;
    }

    public function save(RentalRequest $request): RentalRequest
    {
        if ($request->getId() === null) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO rental_requests (
                    item_id, renter_id, owner_id, start_date, return_date, days, cost, status
                 ) VALUES (
                    :item_id, :renter_id, :owner_id, :start_date, :return_date, :days, :cost, :status
                 )'
            );
            $stmt->execute([
                ':item_id' => $request->getItemId(),
                ':renter_id' => $request->getRenterId(),
                ':owner_id' => $request->getOwnerId(),
                ':start_date' => $request->getStartDate(),
                ':return_date' => $request->getReturnDate(),
                ':days' => $request->getDays(),
                ':cost' => $request->getCost(),
                ':status' => $request->getStatus()->value,
            ]);

            $id = (int) $this->pdo->lastInsertId();
            return $this->findById($id) ?? $request;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE rental_requests
             SET start_date = :start_date,
                 return_date = :return_date,
                 days = :days,
                 cost = :cost,
                 status = :status
             WHERE id = :id'
        );
        $stmt->execute([
            ':start_date' => $request->getStartDate(),
            ':return_date' => $request->getReturnDate(),
            ':days' => $request->getDays(),
            ':cost' => $request->getCost(),
            ':status' => $request->getStatus()->value,
            ':id' => $request->getId(),
        ]);

        return $this->findById($request->getId()) ?? $request;
    }

    public function updateStatus(int $requestId, RentalStatus $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rental_requests
             SET status = :status
             WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status->value,
            ':id' => $requestId,
        ]);
    }

    /**
     * Temporary row-level lock (FOR UPDATE) on the item's status inside an active
     * transaction until Member 2 adds lockById() to ItemRepositoryInterface.
     * Serializes concurrent rental acceptances (and future purchases) on the same item.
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

    /**
     * Returns confirmed/active rental requests whose date ranges overlap inclusively
     * with [$startDate, $returnDate]. Excludes Requested, Rejected, Cancelled, and Returned.
     *
     * @return RentalRequest[]
     */
    public function findOverlapping(int $itemId, string $startDate, string $returnDate): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, item_id, renter_id, owner_id, start_date, return_date, days, cost, status, created_at
             FROM rental_requests
             WHERE item_id = :item_id
               AND status IN (:status_accepted, :status_awaiting_handover, :status_rented)
               AND start_date <= :return_date
               AND return_date >= :start_date
             ORDER BY start_date ASC, id ASC'
        );
        $stmt->execute([
            ':item_id' => $itemId,
            ':status_accepted' => RentalStatus::Accepted->value,
            ':status_awaiting_handover' => RentalStatus::AwaitingHandover->value,
            ':status_rented' => RentalStatus::Rented->value,
            ':return_date' => $returnDate,
            ':start_date' => $startDate,
        ]);

        $results = [];
        foreach ($stmt->fetchAll() as $row) {
            $results[] = RentalRequest::fromArray($row);
        }
        return $results;
    }

    /**
     * Locking current-read version of findOverlapping() (FOR UPDATE).
     * MUST be invoked inside an active database transaction (after lockItemStatus()).
     *
     * @return RentalRequest[]
     */
    public function findOverlappingForUpdate(int $itemId, string $startDate, string $returnDate): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, item_id, renter_id, owner_id, start_date, return_date, days, cost, status, created_at
             FROM rental_requests
             WHERE item_id = :item_id
               AND status IN (:status_accepted, :status_awaiting_handover, :status_rented)
               AND start_date <= :return_date
               AND return_date >= :start_date
             ORDER BY start_date ASC, id ASC
             FOR UPDATE'
        );
        $stmt->execute([
            ':item_id' => $itemId,
            ':status_accepted' => RentalStatus::Accepted->value,
            ':status_awaiting_handover' => RentalStatus::AwaitingHandover->value,
            ':status_rented' => RentalStatus::Rented->value,
            ':return_date' => $returnDate,
            ':start_date' => $startDate,
        ]);

        $results = [];
        foreach ($stmt->fetchAll() as $row) {
            $results[] = RentalRequest::fromArray($row);
        }
        return $results;
    }

    /**
     * Lists rental requests where the given student acts as renter or owner, newest first.
     *
     * @return RentalRequest[]
     */
    public function findByUser(int $studentId, string $role): array
    {
        $normalizedRole = strtolower(trim($role));
        $column = match ($normalizedRole) {
            'renter' => 'renter_id',
            'owner' => 'owner_id',
            default => throw new ValidationException('Invalid rental role filter. Expected "renter" or "owner".'),
        };

        $stmt = $this->pdo->prepare(
            "SELECT id, item_id, renter_id, owner_id, start_date, return_date, days, cost, status, created_at
             FROM rental_requests
             WHERE {$column} = :student_id
             ORDER BY created_at DESC, id DESC"
        );
        $stmt->execute([':student_id' => $studentId]);

        $results = [];
        foreach ($stmt->fetchAll() as $row) {
            $results[] = RentalRequest::fromArray($row);
        }
        return $results;
    }

    public function findRentalById(int $rentalId): ?Rental
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, request_id, handover_id, handed_over_at, returned_at, return_confirmed
             FROM rentals
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $rentalId]);
        $row = $stmt->fetch();

        return $row !== false ? Rental::fromArray($row) : null;
    }

    public function findRentalByRequestId(int $requestId): ?Rental
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, request_id, handover_id, handed_over_at, returned_at, return_confirmed
             FROM rentals
             WHERE request_id = :request_id
             LIMIT 1'
        );
        $stmt->execute([':request_id' => $requestId]);
        $row = $stmt->fetch();

        return $row !== false ? Rental::fromArray($row) : null;
    }

    public function saveRental(Rental $rental): Rental
    {
        if ($rental->getId() === null) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO rentals (request_id, handover_id, handed_over_at, returned_at, return_confirmed)
                 VALUES (:request_id, :handover_id, :handed_over_at, :returned_at, :return_confirmed)'
            );
            $stmt->execute([
                ':request_id' => $rental->getRequestId(),
                ':handover_id' => $rental->getHandoverId(),
                ':handed_over_at' => $rental->getHandedOverAt(),
                ':returned_at' => $rental->getReturnedAt(),
                ':return_confirmed' => (int) $rental->isReturned(),
            ]);

            $id = (int) $this->pdo->lastInsertId();
            return $this->findRentalById($id) ?? $rental;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE rentals
             SET handover_id = :handover_id,
                 handed_over_at = :handed_over_at,
                 returned_at = :returned_at,
                 return_confirmed = :return_confirmed
             WHERE id = :id'
        );
        $stmt->execute([
            ':handover_id' => $rental->getHandoverId(),
            ':handed_over_at' => $rental->getHandedOverAt(),
            ':returned_at' => $rental->getReturnedAt(),
            ':return_confirmed' => (int) $rental->isReturned(),
            ':id' => $rental->getId(),
        ]);

        return $this->findRentalById($rental->getId()) ?? $rental;
    }

    public function linkHandover(int $requestId, int $handoverId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rentals
             SET handover_id = :handover_id
             WHERE request_id = :request_id'
        );
        $stmt->execute([
            ':handover_id' => $handoverId,
            ':request_id' => $requestId,
        ]);
    }

    public function markHandedOver(int $requestId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rentals
             SET handed_over_at = NOW()
             WHERE request_id = :request_id
               AND handed_over_at IS NULL'
        );
        $stmt->execute([':request_id' => $requestId]);
    }

    /**
     * Step 1 of two-step return workflow: renter marks the item as returned.
     * Leaves return_confirmed = 0 until the owner separately confirms receipt.
     */
    public function markReturned(int $requestId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rentals
             SET returned_at = NOW()
             WHERE request_id = :request_id
               AND returned_at IS NULL
               AND return_confirmed = 0'
        );
        $stmt->execute([':request_id' => $requestId]);
    }

    /**
     * Step 2 of two-step return workflow: owner confirms receipt after the renter
     * has marked the item as returned. Preserves the original returned_at timestamp.
     */
    public function confirmReturn(int $requestId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rentals
             SET return_confirmed = 1
             WHERE request_id = :request_id
               AND returned_at IS NOT NULL
               AND return_confirmed = 0'
        );
        $stmt->execute([':request_id' => $requestId]);
    }
}
