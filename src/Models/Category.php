<?php

declare(strict_types=1);

namespace CampusRent\Models;

/**
 * Category domain model (M3/M4 shared contract).
 */
class Category
{
    public function __construct(
        private readonly ?int $id,
        private readonly string $name
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            name: (string) $row['name']
        );
    }
}
