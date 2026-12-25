<?php

declare(strict_types=1);

namespace CampusRent\Models;

/**
 * Rental domain model (shared contract with Member 3 — M5 Rental).
 */
class Rental
{
    public function __construct(
        private ?int $id,
        private int $requestId,
        private ?int $handoverId = null,
        private ?string $handedOverAt = null,
        private ?string $returnedAt = null,
        private bool $returnConfirmed = false
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRequestId(): int
    {
        return $this->requestId;
    }

    public function getHandoverId(): ?int
    {
        return $this->handoverId;
    }

    public function getHandedOverAt(): ?string
    {
        return $this->handedOverAt;
    }

    public function getReturnedAt(): ?string
    {
        return $this->returnedAt;
    }

    public function isReturned(): bool
    {
        return $this->returnConfirmed;
    }

    public function markHandedOver(string $timestamp): void
    {
        $this->handedOverAt = $timestamp;
    }

    public function confirmReturn(string $timestamp): void
    {
        $this->returnedAt = $timestamp;
        $this->returnConfirmed = true;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            requestId: (int) $row['request_id'],
            handoverId: isset($row['handover_id']) && $row['handover_id'] !== null ? (int) $row['handover_id'] : null,
            handedOverAt: isset($row['handed_over_at']) && $row['handed_over_at'] !== null ? (string) $row['handed_over_at'] : null,
            returnedAt: isset($row['returned_at']) && $row['returned_at'] !== null ? (string) $row['returned_at'] : null,
            returnConfirmed: (bool) ($row['return_confirmed'] ?? false)
        );
    }
}
