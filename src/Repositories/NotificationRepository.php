<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Models\Notification;
use PDO;

/**
 * NotificationRepository — Member 1 (M10 Common Utilities).
 *
 * Implements NotificationRepositoryInterface from Contracts.php.
 * SQL only.
 */
class NotificationRepository implements NotificationRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    public function save(Notification $notification): Notification
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO notifications (student_id, message, is_read)
             VALUES (:student_id, :message, :is_read)'
        );
        $stmt->execute([
            ':student_id' => $notification->getStudentId(),
            ':message' => $notification->getMessage(),
            ':is_read' => $notification->isRead() ? 1 : 0,
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $readStmt = $this->pdo->prepare(
            'SELECT id, student_id, message, is_read, created_at
             FROM notifications
             WHERE id = :id
             LIMIT 1'
        );
        $readStmt->execute([':id' => $id]);
        $row = $readStmt->fetch();

        return $row !== false ? Notification::fromArray($row) : $notification;
    }

    /**
     * @return Notification[]
     */
    public function findUnread(int $studentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, student_id, message, is_read, created_at
             FROM notifications
             WHERE student_id = :student_id AND is_read = 0
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([':student_id' => $studentId]);

        $results = [];
        foreach ($stmt->fetchAll() as $row) {
            $results[] = Notification::fromArray($row);
        }
        return $results;
    }

    public function markRead(int $notificationId, int $studentId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE notifications
             SET is_read = 1
             WHERE id = :id AND student_id = :student_id'
        );
        $stmt->execute([
            ':id' => $notificationId,
            ':student_id' => $studentId,
        ]);
    }
}
