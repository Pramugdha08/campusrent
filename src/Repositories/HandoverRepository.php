<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Enums\RefType;
use CampusRent\Models\Handover;
use PDO;

/**
 * Repository for campus handovers (M8 / M9).
 * SQL only. Business rules and code generation live in HandoverService.
 */
class HandoverRepository
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    public function save(Handover $handover): Handover
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO handovers (ref_type, ref_id, location, handover_date, handover_time, code)
             VALUES (:ref_type, :ref_id, :location, :handover_date, :handover_time, :code)'
        );
        $stmt->execute([
            ':ref_type' => $handover->getRefType()->value,
            ':ref_id' => $handover->getRefId(),
            ':location' => $handover->getLocation(),
            ':handover_date' => $handover->getDate(),
            ':handover_time' => $handover->getTime(),
            ':code' => strtoupper($handover->getCode()),
        ]);

        $id = (int) $this->pdo->lastInsertId();
        return $this->findById($id) ?? $handover;
    }

    public function findById(int $id): ?Handover
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, ref_type, ref_id, location, handover_date, handover_time, code, verified_at, verified_by, created_at
             FROM handovers
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? Handover::fromArray($row) : null;
    }

    public function findByRef(RefType $refType, int $refId): ?Handover
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, ref_type, ref_id, location, handover_date, handover_time, code, verified_at, verified_by, created_at
             FROM handovers
             WHERE ref_type = :ref_type
               AND ref_id = :ref_id
             LIMIT 1'
        );
        $stmt->execute([
            ':ref_type' => $refType->value,
            ':ref_id' => $refId,
        ]);
        $row = $stmt->fetch();

        return $row !== false ? Handover::fromArray($row) : null;
    }

    public function codeExists(string $code): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM handovers WHERE code = :code LIMIT 1'
        );
        $stmt->execute([':code' => strtoupper(trim($code))]);
        return $stmt->fetchColumn() !== false;
    }

    public function markVerified(int $handoverId, ?int $verifiedBy = null): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE handovers
             SET verified_at = NOW(), verified_by = :verified_by
             WHERE id = :id AND verified_at IS NULL'
        );
        $stmt->execute([
            ':verified_by' => $verifiedBy,
            ':id' => $handoverId,
        ]);
    }

    /**
     * Checks whether the referenced RentalRequest or Purchase exists and
     * returns its item and participant details for authorization checks.
     *
     * @return array{
     *     ref_type: string,
     *     ref_id: int,
     *     item_id: int,
     *     item_name: string,
     *     status: string,
     *     code_holder_id: int,
     *     code_holder_name: string,
     *     verifier_id: int,
     *     verifier_name: string,
     *     amount: int
     * }|null
     */
    public function getReferenceContext(RefType $refType, int $refId): ?array
    {
        if ($refType === RefType::Rental) {
            $stmt = $this->pdo->prepare(
                'SELECT
                    "Rental" AS ref_type,
                    rr.id AS ref_id,
                    rr.item_id,
                    i.name AS item_name,
                    rr.status,
                    rr.renter_id AS code_holder_id,
                    sr.name AS code_holder_name,
                    rr.owner_id AS verifier_id,
                    so.name AS verifier_name,
                    rr.cost AS amount
                 FROM rental_requests rr
                 INNER JOIN items i ON i.id = rr.item_id
                 INNER JOIN students sr ON sr.id = rr.renter_id
                 INNER JOIN students so ON so.id = rr.owner_id
                 WHERE rr.id = :ref_id
                 LIMIT 1'
            );
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT
                    "Purchase" AS ref_type,
                    p.id AS ref_id,
                    p.item_id,
                    i.name AS item_name,
                    p.status,
                    p.buyer_id AS code_holder_id,
                    sb.name AS code_holder_name,
                    p.seller_id AS verifier_id,
                    ss.name AS verifier_name,
                    p.amount
                 FROM purchases p
                 INNER JOIN items i ON i.id = p.item_id
                 INNER JOIN students sb ON sb.id = p.buyer_id
                 INNER JOIN students ss ON ss.id = p.seller_id
                 WHERE p.id = :ref_id
                 LIMIT 1'
            );
        }

        $stmt->execute([':ref_id' => $refId]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'ref_type' => (string) $row['ref_type'],
            'ref_id' => (int) $row['ref_id'],
            'item_id' => (int) $row['item_id'],
            'item_name' => (string) $row['item_name'],
            'status' => (string) $row['status'],
            'code_holder_id' => (int) $row['code_holder_id'],
            'code_holder_name' => (string) $row['code_holder_name'],
            'verifier_id' => (int) $row['verifier_id'],
            'verifier_name' => (string) $row['verifier_name'],
            'amount' => (int) $row['amount'],
        ];
    }

    /**
     * Lists all handovers where the given student is either participant.
     * Note: Does NOT expose handover codes in bulk listing output; codes are
     * only revealed on the authorized single-handover detail page.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByParticipant(int $studentId): array
    {
        $sql = '
            SELECT
                h.id,
                h.ref_type,
                h.ref_id,
                h.location,
                h.handover_date,
                h.handover_time,
                h.verified_at,
                h.verified_by,
                h.created_at,
                i.name AS item_name,
                rr.status AS txn_status,
                rr.renter_id AS code_holder_id,
                sr.name AS code_holder_name,
                rr.owner_id AS verifier_id,
                so.name AS verifier_name
            FROM handovers h
            INNER JOIN rental_requests rr ON h.ref_type = "Rental" AND h.ref_id = rr.id
            INNER JOIN items i ON i.id = rr.item_id
            INNER JOIN students sr ON sr.id = rr.renter_id
            INNER JOIN students so ON so.id = rr.owner_id
            WHERE rr.renter_id = :student_id_1 OR rr.owner_id = :student_id_2

            UNION ALL

            SELECT
                h.id,
                h.ref_type,
                h.ref_id,
                h.location,
                h.handover_date,
                h.handover_time,
                h.verified_at,
                h.verified_by,
                h.created_at,
                i.name AS item_name,
                p.status AS txn_status,
                p.buyer_id AS code_holder_id,
                sb.name AS code_holder_name,
                p.seller_id AS verifier_id,
                ss.name AS verifier_name
            FROM handovers h
            INNER JOIN purchases p ON h.ref_type = "Purchase" AND h.ref_id = p.id
            INNER JOIN items i ON i.id = p.item_id
            INNER JOIN students sb ON sb.id = p.buyer_id
            INNER JOIN students ss ON ss.id = p.seller_id
            WHERE p.buyer_id = :student_id_3 OR p.seller_id = :student_id_4

            ORDER BY handover_date ASC, handover_time ASC, id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':student_id_1' => $studentId,
            ':student_id_2' => $studentId,
            ':student_id_3' => $studentId,
            ':student_id_4' => $studentId,
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Lists student transactions that do not yet have a handover scheduled,
     * so the schedule form only offers valid references belonging to the user.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findEligibleTransactionsWithoutHandover(int $studentId): array
    {
        $sql = '
            SELECT
                "Rental" AS ref_type,
                rr.id AS ref_id,
                i.name AS item_name,
                rr.status AS txn_status,
                rr.cost AS amount,
                CASE WHEN rr.owner_id = :sid1 THEN "Owner" ELSE "Renter" END AS my_role
            FROM rental_requests rr
            INNER JOIN items i ON i.id = rr.item_id
            LEFT JOIN handovers h ON h.ref_type = "Rental" AND h.ref_id = rr.id
            WHERE h.id IS NULL
              AND (rr.renter_id = :sid2 OR rr.owner_id = :sid3)
              AND rr.status IN ("Accepted", "AwaitingHandover")

            UNION ALL

            SELECT
                "Purchase" AS ref_type,
                p.id AS ref_id,
                i.name AS item_name,
                p.status AS txn_status,
                p.amount AS amount,
                CASE WHEN p.seller_id = :sid4 THEN "Seller" ELSE "Buyer" END AS my_role
            FROM purchases p
            INNER JOIN items i ON i.id = p.item_id
            LEFT JOIN handovers h ON h.ref_type = "Purchase" AND h.ref_id = p.id
            WHERE h.id IS NULL
              AND (p.buyer_id = :sid5 OR p.seller_id = :sid6)
              AND p.status IN ("Confirmed", "AwaitingHandover")

            ORDER BY ref_type ASC, ref_id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':sid1' => $studentId,
            ':sid2' => $studentId,
            ':sid3' => $studentId,
            ':sid4' => $studentId,
            ':sid5' => $studentId,
            ':sid6' => $studentId,
        ]);

        return $stmt->fetchAll();
    }
}
