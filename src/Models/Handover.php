<?php

declare(strict_types=1);

namespace CampusRent\Models;

use CampusRent\Enums\RefType;

/**
 * Handover domain model (M8 Handover Management).
 *
 * Links campus meeting details (location, date, time) and a unique 6-character
 * verification code to a Rental or Purchase transaction.
 */
class Handover
{
    public function __construct(
        private readonly ?int $id,
        private readonly RefType $refType,
        private readonly int $refId,
        private readonly string $location,
        private readonly string $date,
        private readonly string $time,
        private readonly string $code,
        private readonly ?string $verifiedAt = null,
        private readonly ?int $verifiedBy = null,
        private readonly ?string $createdAt = null
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRefType(): RefType
    {
        return $this->refType;
    }

    public function getRefId(): int
    {
        return $this->refId;
    }

    public function getLocation(): string
    {
        return $this->location;
    }

    public function getDate(): string
    {
        return $this->date;
    }

    public function getTime(): string
    {
        return $this->time;
    }

    /**
     * Formatted time without seconds for clean UI display (HH:MM).
     */
    public function getDisplayTime(): string
    {
        return substr($this->time, 0, 5);
    }

    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Explicit recipient-scoped accessor matching Detailed Component Design Section 3.8.
     */
    public function getCodeForRecipient(): string
    {
        return $this->code;
    }

    public function getVerifiedAt(): ?string
    {
        return $this->verifiedAt;
    }

    public function getVerifiedBy(): ?int
    {
        return $this->verifiedBy;
    }

    public function isVerified(): bool
    {
        return $this->verifiedAt !== null;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function getReferenceLabel(): string
    {
        return sprintf('%s #%d', $this->refType->value, $this->refId);
    }

    /**
     * Timing-safe, case-insensitive comparison against the stored 6-character code.
     */
    public function matches(string $inputCode): bool
    {
        $normalized = strtoupper(trim($inputCode));
        if ($normalized === '' || strlen($normalized) !== strlen($this->code)) {
            return false;
        }
        return hash_equals(strtoupper($this->code), $normalized);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            refType: RefType::from((string) $row['ref_type']),
            refId: (int) $row['ref_id'],
            location: (string) $row['location'],
            date: (string) $row['handover_date'],
            time: (string) $row['handover_time'],
            code: strtoupper((string) $row['code']),
            verifiedAt: isset($row['verified_at']) && $row['verified_at'] !== null ? (string) $row['verified_at'] : null,
            verifiedBy: isset($row['verified_by']) && $row['verified_by'] !== null ? (int) $row['verified_by'] : null,
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null
        );
    }
}
