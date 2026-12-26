<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\ListingType;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Models\Category;
use CampusRent\Models\Item;
use CampusRent\Repositories\CategoryRepository;
use CampusRent\Repositories\ItemRepository;

/**
 * CatalogService — Member 2 (M4 Browse, Search & Item Details).
 *
 * Read-only marketplace queries:
 *   - Browse available items with pagination
 *   - Search by item name, description keywords, or category name
 *   - Filter by category and listing type
 *   - Retrieve full item details with permitted action flags (Request Rent,
 *     Buy, Unavailable) while preventing self-rental and self-purchase
 *
 * Privacy rule: Never exposes handover codes or student passwords/emails.
 */
class CatalogService
{
    private const ALLOWED_SORTS = ['newest', 'rent_asc', 'buy_asc', 'name_asc'];

    private ItemRepository $itemRepository;
    private CategoryRepository $categoryRepository;
    private int $defaultPageSize;

    public function __construct(
        ?Database $db = null,
        ?ItemRepository $itemRepository = null,
        ?CategoryRepository $categoryRepository = null
    ) {
        $database = $db ?? Database::getInstance();
        $this->itemRepository = $itemRepository ?? new ItemRepository($database);
        $this->categoryRepository = $categoryRepository ?? new CategoryRepository($database);

        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $this->defaultPageSize = max(1, (int) ($config['marketplace_page_size'] ?? 12));
    }

    /**
     * Returns paginated Available items matching optional filters.
     *
     * @param array<string, mixed> $filters Keys: q, category_id, listing_type, sort
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     page_size: int,
     *     total_pages: int,
     *     filters: array{q: string, category_id: int, listing_type: string, sort: string}
     * }
     */
    public function getAvailableItems(array $filters = [], int $page = 1, ?int $pageSize = null): array
    {
        $normalizedFilters = $this->normalizeFilters($filters);
        $perPage = $pageSize !== null ? max(1, min(48, $pageSize)) : $this->defaultPageSize;
        $total = $this->itemRepository->countAvailable($normalizedFilters);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, min($page, $totalPages));
        $offset = ($currentPage - 1) * $perPage;

        $items = $total > 0
            ? $this->itemRepository->searchAvailableWithMeta($normalizedFilters, $perPage, $offset)
            : [];

        return [
            'items' => $items,
            'total' => $total,
            'page' => $currentPage,
            'page_size' => $perPage,
            'total_pages' => $totalPages,
            'filters' => $normalizedFilters,
        ];
    }

    /**
     * Searches available items by name or keyword with optional additional filters.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function searchItems(string $query, array $filters = [], int $page = 1, ?int $pageSize = null): array
    {
        $filters['q'] = $query;
        return $this->getAvailableItems($filters, $page, $pageSize);
    }

    /**
     * Filters available items by category ID.
     *
     * @return array<string, mixed>
     */
    public function filterByCategory(int $categoryId, int $page = 1, ?int $pageSize = null): array
    {
        return $this->getAvailableItems(['category_id' => $categoryId], $page, $pageSize);
    }

    /**
     * Retrieves enriched details for a single item and computes which actions
     * are allowed for the current viewer.
     *
     * @return array{
     *     item: Item,
     *     details: array<string, mixed>,
     *     is_owner: bool,
     *     is_available: bool,
     *     is_locked: bool,
     *     actions: array{can_rent: bool, can_buy: bool, show_unavailable: bool, can_manage: bool}
     * }
     */
    public function getItemDetails(int $itemId, ?int $viewerId = null): array
    {
        if ($itemId <= 0) {
            throw new NotFoundException('Item not found.');
        }

        $row = $this->itemRepository->findDetailsById($itemId);
        if ($row === null) {
            throw new NotFoundException('Item not found.');
        }

        $item = Item::fromArray($row);
        $isOwner = $viewerId !== null && $item->isOwnedBy($viewerId);
        $activeRentals = (int) ($row['active_rental_count'] ?? 0);
        $pendingPurchases = (int) ($row['pending_purchase_count'] ?? 0);
        $isLocked = $item->isLocked() || $activeRentals > 0 || $pendingPurchases > 0;
        $isAvailable = $item->getStatus() === ItemStatus::Available;

        // Owners can never rent or buy their own items.
        $canRent = !$isOwner && $isAvailable && $item->allowsRent();
        $canBuy = !$isOwner && $isAvailable && $item->allowsBuy();
        $showUnavailable = !$isOwner && !$isAvailable;

        return [
            'item' => $item,
            'details' => $row,
            'is_owner' => $isOwner,
            'is_available' => $isAvailable,
            'is_locked' => $isLocked,
            'actions' => [
                'can_rent' => $canRent,
                'can_buy' => $canBuy,
                'show_unavailable' => $showUnavailable,
                'can_manage' => $isOwner && !$isLocked,
            ],
        ];
    }

    /**
     * @return Category[]
     */
    public function getCategories(): array
    {
        return $this->categoryRepository->findAll();
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{q: string, category_id: int, listing_type: string, sort: string}
     */
    private function normalizeFilters(array $filters): array
    {
        $query = trim((string) ($filters['q'] ?? $filters['query'] ?? ''));
        if (mb_strlen($query) > 100) {
            $query = mb_substr($query, 0, 100);
        }

        $rawCategory = $filters['category_id'] ?? $filters['category'] ?? 0;
        $categoryId = (is_scalar($rawCategory) && ctype_digit(trim((string) $rawCategory)))
            ? (int) trim((string) $rawCategory)
            : 0;

        $rawType = trim((string) ($filters['listing_type'] ?? $filters['type'] ?? ''));
        $listingType = ListingType::tryFrom($rawType)?->value ?? '';

        $rawSort = trim((string) ($filters['sort'] ?? 'newest'));
        $sort = in_array($rawSort, self::ALLOWED_SORTS, true) ? $rawSort : 'newest';

        return [
            'q' => $query,
            'category_id' => $categoryId,
            'listing_type' => $listingType,
            'sort' => $sort,
        ];
    }
}
