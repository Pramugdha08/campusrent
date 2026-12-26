<?php
/**
 * Browse Marketplace View (M4 Browse & Search)
 *
 * Displays ONLY Available items matching optional search/filter criteria.
 * Never displays handover codes, private owner credentials, or fake metrics.
 */
/** @var array<string, mixed> $catalog */
/** @var CampusRent\Models\Category[] $categories */
/** @var ?int $viewerId */

$items = $catalog['items'];
$total = (int) $catalog['total'];
$page = (int) $catalog['page'];
$totalPages = (int) $catalog['total_pages'];
$filters = $catalog['filters'];

$hasActiveFilters = $filters['q'] !== ''
    || (int) $filters['category_id'] > 0
    || $filters['listing_type'] !== ''
    || $filters['sort'] !== 'newest';

$buildPageUrl = static function (int $targetPage) use ($filters): string {
    $query = ['action' => 'browse', 'page' => $targetPage];
    if ($filters['q'] !== '') {
        $query['q'] = $filters['q'];
    }
    if ((int) $filters['category_id'] > 0) {
        $query['category_id'] = (int) $filters['category_id'];
    }
    if ($filters['listing_type'] !== '') {
        $query['listing_type'] = $filters['listing_type'];
    }
    if ($filters['sort'] !== 'newest') {
        $query['sort'] = $filters['sort'];
    }
    return url('marketplace.php?' . http_build_query($query));
};
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">Marketplace</h1>
        <p class="cr-page-subtitle">Browse available textbooks, electronics, lab gear, and hostel essentials shared by students on campus.</p>
    </div>
    <?php if ($viewerId !== null): ?>
        <a href="<?= e(url('marketplace.php?action=create')) ?>" class="cr-btn cr-btn-primary">Add item</a>
    <?php else: ?>
        <a href="<?= e(url('marketplace.php?action=my_listings')) ?>" class="cr-btn cr-btn-secondary">My listings</a>
    <?php endif; ?>
</div>

<section class="cr-card cr-filter-card" aria-label="Search and filter marketplace">
    <form method="get" action="<?= e(url('marketplace.php')) ?>" class="cr-filter-form">
        <input type="hidden" name="action" value="browse">

        <div class="cr-filter-grid">
            <div class="cr-form-group cr-filter-search">
                <label for="mp-search" class="cr-label">Search</label>
                <input
                    type="search"
                    id="mp-search"
                    name="q"
                    class="cr-input"
                    maxlength="100"
                    placeholder="Item name, description, or category…"
                    value="<?= e($filters['q']) ?>"
                >
            </div>

            <div class="cr-form-group">
                <label for="mp-category" class="cr-label">Category</label>
                <select id="mp-category" name="category_id" class="cr-select">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= (int) $category->getId() ?>"
                            <?= (int) $filters['category_id'] === (int) $category->getId() ? 'selected' : '' ?>
                        >
                            <?= e($category->getName()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="cr-form-group">
                <label for="mp-type" class="cr-label">Listing type</label>
                <select id="mp-type" name="listing_type" class="cr-select">
                    <option value="">All types</option>
                    <option value="Rent" <?= $filters['listing_type'] === 'Rent' ? 'selected' : '' ?>>Rent</option>
                    <option value="Buy" <?= $filters['listing_type'] === 'Buy' ? 'selected' : '' ?>>Buy</option>
                    <option value="Both" <?= $filters['listing_type'] === 'Both' ? 'selected' : '' ?>>Both (Rent &amp; Buy)</option>
                </select>
            </div>

            <div class="cr-form-group">
                <label for="mp-sort" class="cr-label">Sort by</label>
                <select id="mp-sort" name="sort" class="cr-select">
                    <option value="newest" <?= $filters['sort'] === 'newest' ? 'selected' : '' ?>>Newest first</option>
                    <option value="rent_asc" <?= $filters['sort'] === 'rent_asc' ? 'selected' : '' ?>>Lowest rent / day</option>
                    <option value="buy_asc" <?= $filters['sort'] === 'buy_asc' ? 'selected' : '' ?>>Lowest buy price</option>
                    <option value="name_asc" <?= $filters['sort'] === 'name_asc' ? 'selected' : '' ?>>Name (A–Z)</option>
                </select>
            </div>
        </div>

        <div class="cr-filter-actions">
            <div class="cr-filter-count">
                <?= number_format($total) ?> available <?= $total === 1 ? 'item' : 'items' ?>
                <?php if ($filters['q'] !== ''): ?>
                    matching “<?= e($filters['q']) ?>”
                <?php endif; ?>
            </div>
            <div class="cr-filter-btns">
                <?php if ($hasActiveFilters): ?>
                    <a href="<?= e(url('marketplace.php')) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">Clear filters</a>
                <?php endif; ?>
                <button type="submit" class="cr-btn cr-btn-teal cr-btn-sm">Apply filters</button>
            </div>
        </div>
    </form>
</section>

<?php if ($items === []): ?>
    <section class="cr-card">
        <div class="cr-empty">
            <h2 class="cr-empty-title">No matching listings found</h2>
            <p class="cr-empty-text">
                <?php if ($hasActiveFilters): ?>
                    No available items match your current search or filter settings. Try a broader keyword, choose another category, or clear your filters.
                <?php else: ?>
                    There are currently no available items listed on the marketplace. Check back soon or list an item you are ready to rent or sell on campus.
                <?php endif; ?>
            </p>
            <div class="cr-empty-actions">
                <?php if ($hasActiveFilters): ?>
                    <a href="<?= e(url('marketplace.php')) ?>" class="cr-btn cr-btn-secondary">Clear filters</a>
                <?php endif; ?>
                <?php if ($viewerId !== null): ?>
                    <a href="<?= e(url('marketplace.php?action=create')) ?>" class="cr-btn cr-btn-primary">Add item</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php else: ?>
    <section class="cr-item-grid" aria-label="Available marketplace items">
        <?php foreach ($items as $item): ?>
            <?php
            $listingType = (string) $item['listing_type'];
            $rentPrice = (int) $item['rent_price_per_day'];
            $buyPrice = (int) $item['buy_price'];
            $imagePath = isset($item['image_path']) && $item['image_path'] !== '' ? (string) $item['image_path'] : null;
            $typeBadgeClass = match ($listingType) {
                'Rent' => 'cr-badge-type-rent',
                'Buy' => 'cr-badge-type-buy',
                default => 'cr-badge-type-both',
            };
            ?>
            <article class="cr-item-card">
                <a href="<?= e(url('marketplace.php?action=view&id=' . (int) $item['id'])) ?>" class="cr-item-media" tabindex="-1" aria-hidden="true">
                    <?php if ($imagePath !== null): ?>
                        <img
                            src="<?= e(url($imagePath)) ?>"
                            alt="<?= e($item['name']) ?>"
                            class="cr-item-img"
                            loading="lazy"
                        >
                    <?php else: ?>
                        <div class="cr-item-placeholder">
                            <span>No photo</span>
                        </div>
                    <?php endif; ?>
                </a>

                <div class="cr-item-body">
                    <div class="cr-item-badges">
                        <span class="cr-badge <?= e($typeBadgeClass) ?>"><?= e($listingType === 'Both' ? 'Rent / Buy' : $listingType) ?></span>
                        <span class="cr-badge cr-badge-credit"><?= e($item['status']) ?></span>
                    </div>

                    <h2 class="cr-item-title">
                        <a href="<?= e(url('marketplace.php?action=view&id=' . (int) $item['id'])) ?>">
                            <?= e($item['name']) ?>
                        </a>
                    </h2>

                    <div class="cr-item-meta">
                        <span><?= e($item['category_name']) ?></span>
                        <span aria-hidden="true">&middot;</span>
                        <span><?= e($item['item_condition']) ?></span>
                    </div>

                    <div class="cr-item-prices">
                        <?php if ($listingType === 'Rent' || $listingType === 'Both'): ?>
                            <div class="cr-price-line">
                                <span class="cr-price-value"><?= number_format($rentPrice) ?> coins</span>
                                <span class="cr-price-unit">/ day rent</span>
                            </div>
                        <?php endif; ?>
                        <?php if ($listingType === 'Buy' || $listingType === 'Both'): ?>
                            <div class="cr-price-line">
                                <span class="cr-price-value"><?= number_format($buyPrice) ?> coins</span>
                                <span class="cr-price-unit">buy</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="cr-item-footer">
                        <a href="<?= e(url('marketplace.php?action=view&id=' . (int) $item['id'])) ?>" class="cr-btn cr-btn-secondary cr-btn-sm cr-btn-block">
                            View details
                        </a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <?php if ($totalPages > 1): ?>
        <div class="cr-card cr-pagination-bar">
            <span class="cr-pagination-info">
                Page <?= $page ?> of <?= $totalPages ?> &middot; <?= number_format($total) ?> items
            </span>
            <nav class="cr-pagination" aria-label="Marketplace pages">
                <?php if ($page > 1): ?>
                    <a href="<?= e($buildPageUrl($page - 1)) ?>" class="cr-page-link">&lsaquo; Prev</a>
                <?php endif; ?>

                <?php
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);
                for ($p = $startPage; $p <= $endPage; $p++):
                ?>
                    <a
                        href="<?= e($buildPageUrl($p)) ?>"
                        class="cr-page-link <?= $p === $page ? 'is-active' : '' ?>"
                        <?= $p === $page ? 'aria-current="page"' : '' ?>
                    >
                        <?= $p ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= e($buildPageUrl($page + 1)) ?>" class="cr-page-link">Next &rsaquo;</a>
                <?php endif; ?>
            </nav>
        </div>
    <?php endif; ?>
<?php endif; ?>
