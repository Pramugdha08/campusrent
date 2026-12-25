<?php

declare(strict_types=1);

namespace CampusRent\Models;

/**
 * Abstract base class for rental and purchase transactions (shared domain model).
 */
abstract class Transaction
{
    public function __construct(
        protected ?int $id,
        protected int $itemId,
        protected ?string $createdAt = null
    ) {
    }

    abstract public function complete(): void;

    abstract public function cancel(): void;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getItemId(): int
    {
        return $this->itemId;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }
}
