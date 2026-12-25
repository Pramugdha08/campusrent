<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\PurchaseStatus;
use CampusRent\Enums\RentalStatus;
use CampusRent\Models\Category;
use CampusRent\Models\Item;
use CampusRent\Models\Notification;
use CampusRent\Models\PurchaseTransaction;
use CampusRent\Models\RentalRequest;
use CampusRent\Models\Student;

/**
 * Repository contract interfaces for Members 1, 2, and 3.
 *
 * Member 4 provides these contracts so all four members integrate cleanly
 * against the shared MySQL schema without interface mismatches.
 */

/** Member 1 (M1 Auth / M2 Profile) */
interface UserRepositoryInterface
{
    public function findById(int $id): ?Student;

    public function findByEmail(string $email): ?Student;

    public function findByUsn(string $usn): ?Student;

    public function save(Student $student): Student;

    /**
     * Must execute SELECT coin_balance FROM students WHERE id = ? FOR UPDATE
     * inside an active database transaction.
     */
    public function lockBalance(int $studentId): int;

    /**
     * Called exclusively by CoinService!
     */
    public function updateBalance(int $studentId, int $newBalance): void;
}

/** Member 2 (M3 Item Listing / M4 Browse & Search) */
interface ItemRepositoryInterface
{
    public function findById(int $itemId): ?Item;

    /**
     * @param array<string, mixed> $criteria
     * @return Item[]
     */
    public function search(array $criteria): array;

    public function save(Item $item): Item;

    public function delete(int $itemId): void;

    public function updateStatus(int $itemId, ItemStatus $status): void;
}

/** Member 2 (M3/M4 Categories) */
interface CategoryRepositoryInterface
{
    /** @return Category[] */
    public function findAll(): array;

    public function findById(int $categoryId): ?Category;
}

/** Member 3 (M5 Rental) */
interface RentalRepositoryInterface
{
    public function findById(int $requestId): ?RentalRequest;

    public function save(RentalRequest $request): RentalRequest;

    public function updateStatus(int $requestId, RentalStatus $status): void;

    /** @return RentalRequest[] */
    public function findOverlapping(int $itemId, string $startDate, string $returnDate): array;

    /** @return RentalRequest[] */
    public function findByUser(int $studentId, string $role): array;
}

/** Member 3 (M6 Purchase) */
interface PurchaseRepositoryInterface
{
    public function findById(int $purchaseId): ?PurchaseTransaction;

    public function save(PurchaseTransaction $purchase): PurchaseTransaction;

    public function updateStatus(int $purchaseId, PurchaseStatus $status): void;

    /** @return PurchaseTransaction[] */
    public function findByUser(int $studentId, string $role): array;
}

/** Member 1 (M10 Notifications) */
interface NotificationRepositoryInterface
{
    public function save(Notification $notification): Notification;

    /** @return Notification[] */
    public function findUnread(int $studentId): array;

    public function markRead(int $notificationId, int $studentId): void;
}
