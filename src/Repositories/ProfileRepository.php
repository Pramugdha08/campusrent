<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use PDO;

/**
 * ProfileRepository — Read-only queries supporting Member 1's Profile & Dashboard (M2).
 *
 * Strictly SELECT-only queries against the shared schema (database/campusrent.sql).
 * Never mutates items, rentals, purchases, or coin balances, and never selects
 * secret handover codes (handovers.code).
 *
 * Integration note: Once Member 2 merges ItemRepository and Member 3 merges
 * RentalRepository / PurchaseRepository, ProfileService can consume those
 * directly via constructor injection.
 */
class ProfileRepository
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    /**
     * Lists items owned by the given student with their category names.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findListingsByOwner(int $studentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                i.id,
                i.owner_id,
                i.category_id,
                c.name AS category_name,
                i.name,
                i.description,
                i.image_path,
                i.item_condition,
                i.rent_price_per_day,
                i.buy_price,
                i.listing_type,
                i.status,
                i.created_at
             FROM items i
             INNER JOIN categories c ON c.id = i.category_id
             WHERE i.owner_id = :owner_id
             ORDER BY i.created_at DESC, i.id DESC'
        );
        $stmt->execute([':owner_id' => $studentId]);

        return $stmt->fetchAll();
    }

    /**
     * Lists rental requests where the student is either the renter or item owner.
     * Intentionally omits handovers.code from bulk history output.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findRentalsByStudent(int $studentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                rr.id,
                rr.item_id,
                i.name AS item_name,
                rr.renter_id,
                sr.name AS renter_name,
                rr.owner_id,
                so.name AS owner_name,
                rr.start_date,
                rr.return_date,
                rr.days,
                rr.cost,
                rr.status,
                rr.created_at,
                h.id AS handover_id,
                h.verified_at AS handover_verified_at,
                CASE WHEN rr.owner_id = :sid_role THEN "Owner" ELSE "Renter" END AS my_role,
                CASE WHEN rr.owner_id = :sid_peer THEN sr.name ELSE so.name END AS counterparty_name
             FROM rental_requests rr
             INNER JOIN items i ON i.id = rr.item_id
             INNER JOIN students sr ON sr.id = rr.renter_id
             INNER JOIN students so ON so.id = rr.owner_id
             LEFT JOIN handovers h ON h.ref_type = "Rental" AND h.ref_id = rr.id
             WHERE rr.renter_id = :sid_renter OR rr.owner_id = :sid_owner
             ORDER BY rr.created_at DESC, rr.id DESC'
        );
        $stmt->execute([
            ':sid_role' => $studentId,
            ':sid_peer' => $studentId,
            ':sid_renter' => $studentId,
            ':sid_owner' => $studentId,
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Lists purchases where the student is either the buyer or seller.
     * Intentionally omits handovers.code from bulk history output.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findPurchasesByStudent(int $studentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                p.id,
                p.item_id,
                i.name AS item_name,
                p.buyer_id,
                sb.name AS buyer_name,
                p.seller_id,
                ss.name AS seller_name,
                p.amount,
                p.status,
                p.completed_at,
                p.created_at,
                h.id AS handover_id,
                h.verified_at AS handover_verified_at,
                CASE WHEN p.seller_id = :sid_role THEN "Seller" ELSE "Buyer" END AS my_role,
                CASE WHEN p.seller_id = :sid_peer THEN sb.name ELSE ss.name END AS counterparty_name
             FROM purchases p
             INNER JOIN items i ON i.id = p.item_id
             INNER JOIN students sb ON sb.id = p.buyer_id
             INNER JOIN students ss ON ss.id = p.seller_id
             LEFT JOIN handovers h ON h.ref_type = "Purchase" AND h.ref_id = p.id
             WHERE p.buyer_id = :sid_buyer OR p.seller_id = :sid_seller
             ORDER BY p.created_at DESC, p.id DESC'
        );
        $stmt->execute([
            ':sid_role' => $studentId,
            ':sid_peer' => $studentId,
            ':sid_buyer' => $studentId,
            ':sid_seller' => $studentId,
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Returns lightweight summary counts for the student dashboard and profile header.
     *
     * @return array{
     *     listings_count: int,
     *     available_listings_count: int,
     *     rentals_count: int,
     *     active_rentals_count: int,
     *     purchases_count: int,
     *     unread_notifications_count: int
     * }
     */
    public function getProfileStats(int $studentId): array
    {
        $listingStmt = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN status = "Available" THEN 1 ELSE 0 END), 0) AS available_count
             FROM items
             WHERE owner_id = :owner_id'
        );
        $listingStmt->execute([':owner_id' => $studentId]);
        $listingRow = $listingStmt->fetch() ?: [];

        $rentalStmt = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN status IN ("Requested", "Accepted", "AwaitingHandover", "Rented") THEN 1 ELSE 0 END), 0) AS active_count
             FROM rental_requests
             WHERE renter_id = :sid_renter OR owner_id = :sid_owner'
        );
        $rentalStmt->execute([
            ':sid_renter' => $studentId,
            ':sid_owner' => $studentId,
        ]);
        $rentalRow = $rentalStmt->fetch() ?: [];

        $purchaseStmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM purchases
             WHERE buyer_id = :sid_buyer OR seller_id = :sid_seller'
        );
        $purchaseStmt->execute([
            ':sid_buyer' => $studentId,
            ':sid_seller' => $studentId,
        ]);
        $purchasesCount = (int) $purchaseStmt->fetchColumn();

        $notifStmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM notifications
             WHERE student_id = :student_id AND is_read = 0'
        );
        $notifStmt->execute([':student_id' => $studentId]);
        $unreadNotifications = (int) $notifStmt->fetchColumn();

        return [
            'listings_count' => (int) ($listingRow['total_count'] ?? 0),
            'available_listings_count' => (int) ($listingRow['available_count'] ?? 0),
            'rentals_count' => (int) ($rentalRow['total_count'] ?? 0),
            'active_rentals_count' => (int) ($rentalRow['active_count'] ?? 0),
            'purchases_count' => $purchasesCount,
            'unread_notifications_count' => $unreadNotifications,
        ];
    }
}
