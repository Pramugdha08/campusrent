<?php

declare(strict_types=1);

namespace CampusRent\Models;

use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\ListingType;
use CampusRent\Exceptions\InvalidStateException;

/**
 * Item domain model (M3/M4/M5/M6 shared contract).
 * Enforces the approved ItemStatus transition graph from Design Doc Section 5.2.
 */
class Item
{
    /** @var array<string, list<string>> */
    private const ALLOWED_TRANSITIONS = [
        'Available' => ['Reserved'],
        'Reserved' => ['Rented', 'Sold', 'Available'],
        'Rented' => ['Available'],
        'Sold' => [],
    ];

    public function __construct(
        private ?int $id,
        private int $ownerId,
        private int $categoryId,
        private string $name,
        private string $description,
        private ?string $imagePath,
        private string $condition,
        private int $rentPricePerDay,
        private int $buyPrice,
        private ListingType $listingType,
        private ItemStatus $status = ItemStatus::Available
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwnerId(): int
    {
        return $this->ownerId;
    }

    public function getCategoryId(): int
    {
        return $this->categoryId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getImagePath(): ?string
    {
        return $this->imagePath;
    }

    public function getCondition(): string
    {
        return $this->condition;
    }

    public function getRentPricePerDay(): int
    {
        return $this->rentPricePerDay;
    }

    public function getBuyPrice(): int
    {
        return $this->buyPrice;
    }

    public function getListingType(): ListingType
    {
        return $this->listingType;
    }

    public function getStatus(): ItemStatus
    {
        return $this->status;
    }

    public function isAvailable(): bool
    {
        return $this->status === ItemStatus::Available;
    }

    public function allowsRent(): bool
    {
        return $this->listingType === ListingType::Rent || $this->listingType === ListingType::Both;
    }

    public function allowsBuy(): bool
    {
        return $this->listingType === ListingType::Buy || $this->listingType === ListingType::Both;
    }

    public function isOwnedBy(int $studentId): bool
    {
        return $this->ownerId === $studentId;
    }

    public function isLocked(): bool
    {
        return $this->status !== ItemStatus::Available;
    }

    public function changeStatus(ItemStatus $newStatus): void
    {
        $allowed = self::ALLOWED_TRANSITIONS[$this->status->value] ?? [];
        if (!in_array($newStatus->value, $allowed, true)) {
            throw new InvalidStateException(
                sprintf('Cannot transition item status from %s to %s.', $this->status->value, $newStatus->value)
            );
        }
        $this->status = $newStatus;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            ownerId: (int) $row['owner_id'],
            categoryId: (int) $row['category_id'],
            name: (string) $row['name'],
            description: (string) $row['description'],
            imagePath: isset($row['image_path']) ? (string) $row['image_path'] : null,
            condition: (string) ($row['item_condition'] ?? $row['condition'] ?? ''),
            rentPricePerDay: (int) ($row['rent_price_per_day'] ?? 0),
            buyPrice: (int) ($row['buy_price'] ?? 0),
            listingType: ListingType::from((string) $row['listing_type']),
            status: ItemStatus::from((string) $row['status'])
        );
    }
}
