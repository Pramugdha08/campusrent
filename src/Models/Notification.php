<?php

declare(strict_types=1);

namespace CampusRent\Models;

/**
 * Notification domain model (shared contract with Member 1 — M10).
 */
class Notification
{
    public function __construct(
        private ?int $id,
        private int $studentId,
        private string $message,
        private bool $isRead = false,
        private ?string $createdAt = null
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStudentId(): int
    {
        return $this->studentId;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function isRead(): bool
    {
        return $this->isRead;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function markRead(): void
    {
        $this->isRead = true;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            studentId: (int) $row['student_id'],
            message: (string) $row['message'],
            isRead: (bool) ($row['is_read'] ?? false),
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null
        );
    }
}
