<?php

declare(strict_types=1);

namespace CampusRent\Repositories;

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Models\Item;
use PDO;

/**
 * ItemRepository — Member 2 (M3 Item Listing / M4 Browse & Search).
 *
 * SQL only. Business rules, validation, image handling, and authorization
 * live strictly in ItemService and CatalogService.
 *
 * Privacy rule: Queries in this repository never join or reveal handovers.code.
 */
class ItemRepository implements ItemRepositoryInterface
{
    private PDO $pdo;

    public function __construct(?Database $database = null)
    {
        $this->pdo = ($database ?? Database::getInstance())->getConnection();
    }

    public function findById(int $itemId): ?Item
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                id,
                owner_id,
                category_id,
                name,
                description,
                image_path,
                item_condition,
                rent_price_per_day,
                buy_price,
                listing_type,
                status
             FROM items
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $itemId]);
        $row = $stmt->fetch();

        return $row !== false ? Item::fromArray($row) : null;
    }

    /**
     * Fetches a single item joined with its category and public owner info.
     * Omits sensitive columns (password_hash, email, handover codes).
     *
     * @return array<string, mixed>|null
     */
    public function findDetailsById(int $itemId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                i.id,
                i.owner_id,
                i.category_id,
                i.name,
                i.description,
                i.image_path,
                i.item_condition,
                i.rent_price_per_day,
                i.buy_price,
                i.listing_type,
                i.status,
                i.created_at,
                i.updated_at,
                c.name AS category_name,
                s.name AS owner_name,
                s.usn AS owner_usn,
                s.created_at AS owner_joined_at,
                (
                    SELECT COUNT(*)
                    FROM rental_requests rr
                    WHERE rr.item_id = i.id
                      AND rr.status IN ("Requested", "Accepted", "AwaitingHandover", "Rented")
                ) AS active_rental_count,
                (
                    SELECT COUNT(*)
                    FROM purchases p
                    WHERE p.item_id = i.id
                      AND p.status IN ("Confirmed", "AwaitingHandover")
                ) AS pending_purchase_count
             FROM items i
             INNER JOIN categories c ON c.id = i.category_id
             INNER JOIN students s ON s.id = i.owner_id
             WHERE i.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $itemId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Shared ItemRepositoryInterface::search() returning Item domain objects.
     * Defaults to Available items unless an explicit status or owner_id is given.
     *
     * @param array<string, mixed> $criteria
     * @return Item[]
     */
    public function search(array $criteria): array
    {
        $where = [];
        $params = [];

        if (isset($criteria['owner_id']) && (int) $criteria['owner_id'] > 0) {
            $where[] = 'i.owner_id = :owner_id';
            $params[':owner_id'] = (int) $criteria['owner_id'];
        }

        if (array_key_exists('status', $criteria) && $criteria['status'] !== null && $criteria['status'] !== '') {
            $where[] = 'i.status = :status';
            $params[':status'] = $criteria['status'] instanceof ItemStatus
                ? $criteria['status']->value
                : (string) $criteria['status'];
        } elseif (!isset($criteria['owner_id'])) {
            $where[] = 'i.status = :status';
            $params[':status'] = ItemStatus::Available->value;
        }

        $this->appendCatalogFilters($criteria, $where, $params);

        $orderBy = $this->resolveOrderBy((string) ($criteria['sort'] ?? 'newest'));
        $sql = 'SELECT
                    i.id,
                    i.owner_id,
                    i.category_id,
                    i.name,
                    i.description,
                    i.image_path,
                    i.item_condition,
                    i.rent_price_per_day,
                    i.buy_price,
                    i.listing_type,
                    i.status
                FROM items i
                INNER JOIN categories c ON c.id = i.category_id';

        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY ' . $orderBy;

        $limit = isset($criteria['limit']) ? max(1, (int) $criteria['limit']) : null;
        $offset = isset($criteria['offset']) ? max(0, (int) $criteria['offset']) : 0;

        if ($limit !== null) {
            $sql .= ' LIMIT :limit OFFSET :offset';
        }

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        if ($limit !== null) {
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        }
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = Item::fromArray($row);
        }

        return $items;
    }

    /**
     * Searches ONLY Available marketplace items with category and owner metadata.
     * Supports keyword search, category filter, listing type filter, sort, and pagination.
     *
     * @param array<string, mixed> $criteria
     * @return array<int, array<string, mixed>>
     */
    public function searchAvailableWithMeta(array $criteria, int $limit = 12, int $offset = 0): array
    {
        $where = ['i.status = :status'];
        $params = [':status' => ItemStatus::Available->value];

        $this->appendCatalogFilters($criteria, $where, $params);

        $orderBy = $this->resolveOrderBy((string) ($criteria['sort'] ?? 'newest'));
        $sql = 'SELECT
                    i.id,
                    i.owner_id,
                    i.category_id,
                    i.name,
                    i.description,
                    i.image_path,
                    i.item_condition,
                    i.rent_price_per_day,
                    i.buy_price,
                    i.listing_type,
                    i.status,
                    i.created_at,
                    c.name AS category_name,
                    s.name AS owner_name,
                    s.usn AS owner_usn
                FROM items i
                INNER JOIN categories c ON c.id = i.category_id
                INNER JOIN students s ON s.id = i.owner_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY ' . $orderBy . '
                LIMIT :limit OFFSET :offset';

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Counts ONLY Available marketplace items matching the given filter criteria.
     *
     * @param array<string, mixed> $criteria
     */
    public function countAvailable(array $criteria): int
    {
        $where = ['i.status = :status'];
        $params = [':status' => ItemStatus::Available->value];

        $this->appendCatalogFilters($criteria, $where, $params);

        $sql = 'SELECT COUNT(*)
                FROM items i
                INNER JOIN categories c ON c.id = i.category_id
                WHERE ' . implode(' AND ', $where);

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Lists all items owned by a student as Item models.
     *
     * @return Item[]
     */
    public function findByOwner(int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                id,
                owner_id,
                category_id,
                name,
                description,
                image_path,
                item_condition,
                rent_price_per_day,
                buy_price,
                listing_type,
                status
             FROM items
             WHERE owner_id = :owner_id
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([':owner_id' => $ownerId]);

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = Item::fromArray($row);
        }

        return $items;
    }

    /**
     * Lists all items owned by a student with category name and active
     * rental/purchase lock counts for the My Listings page.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByOwnerWithMeta(int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                i.id,
                i.owner_id,
                i.category_id,
                i.name,
                i.description,
                i.image_path,
                i.item_condition,
                i.rent_price_per_day,
                i.buy_price,
                i.listing_type,
                i.status,
                i.created_at,
                i.updated_at,
                c.name AS category_name,
                (
                    SELECT COUNT(*)
                    FROM rental_requests rr
                    WHERE rr.item_id = i.id
                      AND rr.status IN ("Requested", "Accepted", "AwaitingHandover", "Rented")
                ) AS active_rental_count,
                (
                    SELECT COUNT(*)
                    FROM purchases p
                    WHERE p.item_id = i.id
                      AND p.status IN ("Confirmed", "AwaitingHandover")
                ) AS pending_purchase_count
             FROM items i
             INNER JOIN categories c ON c.id = i.category_id
             WHERE i.owner_id = :owner_id
             ORDER BY i.created_at DESC, i.id DESC'
        );
        $stmt->execute([':owner_id' => $ownerId]);

        return $stmt->fetchAll();
    }

    /**
     * Checks whether the item has any active rental request/rental or pending purchase.
     */
    public function hasActiveRentalOrPendingPurchase(int $itemId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1
             WHERE EXISTS (
                 SELECT 1
                 FROM rental_requests rr
                 WHERE rr.item_id = :item_id_rental
                   AND rr.status IN ("Requested", "Accepted", "AwaitingHandover", "Rented")
             )
             OR EXISTS (
                 SELECT 1
                 FROM purchases p
                 WHERE p.item_id = :item_id_purchase
                   AND p.status IN ("Confirmed", "AwaitingHandover")
             )
             LIMIT 1'
        );
        $stmt->execute([
            ':item_id_rental' => $itemId,
            ':item_id_purchase' => $itemId,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Persists a new item (INSERT) or updates an existing item (UPDATE).
     */
    public function save(Item $item): Item
    {
        if ($item->getId() === null) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO items (
                    owner_id,
                    category_id,
                    name,
                    description,
                    image_path,
                    item_condition,
                    rent_price_per_day,
                    buy_price,
                    listing_type,
                    status
                ) VALUES (
                    :owner_id,
                    :category_id,
                    :name,
                    :description,
                    :image_path,
                    :item_condition,
                    :rent_price_per_day,
                    :buy_price,
                    :listing_type,
                    :status
                )'
            );
            $stmt->execute([
                ':owner_id' => $item->getOwnerId(),
                ':category_id' => $item->getCategoryId(),
                ':name' => $item->getName(),
                ':description' => $item->getDescription(),
                ':image_path' => $item->getImagePath(),
                ':item_condition' => $item->getCondition(),
                ':rent_price_per_day' => $item->getRentPricePerDay(),
                ':buy_price' => $item->getBuyPrice(),
                ':listing_type' => $item->getListingType()->value,
                ':status' => $item->getStatus()->value,
            ]);

            $id = (int) $this->pdo->lastInsertId();
            return $this->findById($id) ?? $item;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE items
             SET
                category_id = :category_id,
                name = :name,
                description = :description,
                image_path = :image_path,
                item_condition = :item_condition,
                rent_price_per_day = :rent_price_per_day,
                buy_price = :buy_price,
                listing_type = :listing_type
             WHERE id = :id'
        );
        $stmt->execute([
            ':category_id' => $item->getCategoryId(),
            ':name' => $item->getName(),
            ':description' => $item->getDescription(),
            ':image_path' => $item->getImagePath(),
            ':item_condition' => $item->getCondition(),
            ':rent_price_per_day' => $item->getRentPricePerDay(),
            ':buy_price' => $item->getBuyPrice(),
            ':listing_type' => $item->getListingType()->value,
            ':id' => $item->getId(),
        ]);

        return $this->findById($item->getId()) ?? $item;
    }

    public function delete(int $itemId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM items WHERE id = :id');
        $stmt->execute([':id' => $itemId]);
    }

    public function updateStatus(int $itemId, ItemStatus $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE items
             SET status = :status
             WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status->value,
            ':id' => $itemId,
        ]);
    }

    /**
     * @param array<string, mixed> $criteria
     * @param list<string> $where
     * @param array<string, mixed> $params
     */
    private function appendCatalogFilters(array $criteria, array &$where, array &$params): void
    {
        $query = trim((string) ($criteria['q'] ?? $criteria['query'] ?? ''));
        if ($query !== '') {
            $escaped = addcslashes($query, '%_\\');
            $pattern = '%' . $escaped . '%';
            $where[] = "(i.name LIKE :q_name ESCAPE '\\\\' OR i.description LIKE :q_desc ESCAPE '\\\\' OR c.name LIKE :q_cat ESCAPE '\\\\')";
            $params[':q_name'] = $pattern;
            $params[':q_desc'] = $pattern;
            $params[':q_cat'] = $pattern;
        }

        $categoryId = (int) ($criteria['category_id'] ?? 0);
        if ($categoryId > 0) {
            $where[] = 'i.category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }

        $listingType = trim((string) ($criteria['listing_type'] ?? ''));
        if ($listingType === 'Rent') {
            $where[] = 'i.listing_type IN ("Rent", "Both")';
        } elseif ($listingType === 'Buy') {
            $where[] = 'i.listing_type IN ("Buy", "Both")';
        } elseif ($listingType === 'Both') {
            $where[] = 'i.listing_type = "Both"';
        }
    }

    private function resolveOrderBy(string $sort): string
    {
        return match ($sort) {
            'rent_asc' => 'CASE WHEN i.listing_type IN ("Rent", "Both") THEN 0 ELSE 1 END ASC, i.rent_price_per_day ASC, i.id DESC',
            'buy_asc' => 'CASE WHEN i.listing_type IN ("Buy", "Both") THEN 0 ELSE 1 END ASC, i.buy_price ASC, i.id DESC',
            'name_asc' => 'i.name ASC, i.id DESC',
            default => 'i.created_at DESC, i.id DESC',
        };
    }
}
