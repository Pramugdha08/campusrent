<?php

declare(strict_types=1);

namespace CampusRent\Models;

/**
 * Immutable CoinTransaction ledger model (M7 Coin Management).
 *
 * Represents a single balance mutation. Positive amount = credit, negative = debit.
 * No setters exist: coin history records must remain immutable after creation.
 */
final class CoinTransaction
{
    public function __construct(
        private readonly ?int $id,
        private readonly int $studentId,
        private readonly int $amount,
        private readonly \CampusRent\Enums\CoinTxnType $type,
        private readonly ?\CampusRent\Enums\RefType $refType,
        private readonly ?int $refId,
        private readonly ?string $description,
        private readonly ?string $createdAt = null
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

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getAbsoluteAmount(): int
    {
        return abs($this->amount);
    }

    public function isCredit(): bool
    {
        return $this->amount > 0;
    }

    public function isDebit(): bool
    {
        return $this->amount < 0;
    }

    public function getDirectionLabel(): string
    {
        return $this->amount >= 0 ? 'Credit' : 'Debit';
    }

    public function getType(): \CampusRent\Enums\CoinTxnType
    {
        return $this->type;
    }

    public function getRefType(): ?\CampusRent\Enums\RefType
    {
        return $this->refType;
    }

    public function getRefId(): ?int
    {
        return $this->refId;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function getReferenceLabel(): string
    {
        if ($this->refType === null || $this->refId === null) {
            return '—';
        }
        return sprintf('%s #%d', $this->refType->value, $this->refId);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            studentId: (int) $row['student_id'],
            amount: (int) $row['amount'],
            type: \CampusRent\Enums\CoinTxnType::from((string) $row['txn_type']),
            refType: isset($row['ref_type']) && $row['ref_type'] !== null
                ? \CampusRent\Enums\RefType::from((string) $row['ref_type'])
                : null,
            refId: isset($row['ref_id']) && $row['ref_id'] !== null ? (int) $row['ref_id'] : null,
            description: isset($row['description']) ? (string) $row['description'] : null,
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->studentId,
            'amount' => $this->amount,
            'direction' => $this->getDirectionLabel(),
            'txn_type' => $this->type->value,
            'ref_type' => $this->refType?->value,
            'ref_id' => $this->refId,
            'description' => $this->description,
            'created_at' => $this->createdAt,
        ];
    }
}
