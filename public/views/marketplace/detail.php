<?php
/**
 * Item Details View (M4 Browse & Item Details)
 *
 * Shows full listing details, owner identity (name & USN only), pricing,
 * availability status, and permitted actions:
 *   - Request Rent / Buy (only when Available, allowed by listing_type, and viewer is not owner)
 *   - Unavailable (when Reserved, Rented, or Sold)
 *   - Owner management links (Edit / My Listings — self-rental & self-purchase blocked)
 */
/** @var CampusRent\Models\Item $item */
/** @var array<string, mixed> $details */
/** @var bool $isOwner */
/** @var bool $isAvailable */
/** @var bool $isLocked */
/** @var array{can_rent: bool, can_buy: bool, show_unavailable: bool, can_manage: bool} $actions */
/** @var ?int $viewerId */
/** @var string $rentalUrl */
/** @var string $purchaseUrl */

$status = $item->getStatus()->value;
$listingType = $item->getListingType()->value;
$imagePath = $item->getImagePath();
$statusBadgeClass = match ($status) {
    'Available' => 'cr-badge-credit',
    'Reserved' => 'cr-badge-pending',
    'Rented' => 'cr-badge-pending',
    default => 'cr-badge-debit',
};
$typeBadgeClass = match ($listingType) {
    'Rent' => 'cr-badge-type-rent',
    'Buy' => 'cr-badge-type-buy',
    default => 'cr-badge-type-both',
};
$postedDate = !empty($details['created_at']) ? date('d M Y', strtotime((string) $details['created_at'])) : null;
$memberSince = !empty($details['owner_joined_at']) ? date('M Y', strtotime((string) $details['owner_joined_at'])) : null;
?>
<div class="cr-breadcrumb">
    <a href="<?= e(url('marketplace.php')) ?>">Marketplace</a> &rsaquo; <?= e($item->getName()) ?>
</div>

<div class="cr-item-detail-grid">
    <section class="cr-card cr-detail-media-card">
        <div class="cr-detail-media-frame">
            <?php if ($imagePath !== null && $imagePath !== ''): ?>
                <img
                    src="<?= e(url($imagePath)) ?>"
                    alt="<?= e($item->getName()) ?>"
                    class="cr-detail-img"
                >
            <?php else: ?>
                <div class="cr-item-placeholder cr-item-placeholder--lg">
                    <span>No item photo uploaded</span>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="cr-card">
        <div class="cr-card-body">
            <div class="cr-item-badges" style="margin-bottom: 10px;">
                <span class="cr-badge <?= e($typeBadgeClass) ?>"><?= e($listingType === 'Both' ? 'Rent or Buy' : $listingType) ?></span>
                <span class="cr-badge <?= e($statusBadgeClass) ?>"><?= e($status) ?></span>
            </div>

            <h1 class="cr-detail-title"><?= e($item->getName()) ?></h1>

            <div class="cr-item-meta" style="margin-bottom: 18px;">
                <span><?= e($details['category_name']) ?></span>
                <span aria-hidden="true">&middot;</span>
                <span>Condition: <?= e($item->getCondition()) ?></span>
            </div>

            <div class="cr-price-panel">
                <?php if ($item->allowsRent()): ?>
                    <div class="cr-price-panel-row">
                        <span class="cr-price-panel-label">Rental price</span>
                        <span class="cr-price-panel-value">
                            <?= number_format($item->getRentPricePerDay()) ?> coins
                            <span class="cr-price-unit">/ day</span>
                        </span>
                    </div>
                <?php endif; ?>
                <?php if ($item->allowsBuy()): ?>
                    <div class="cr-price-panel-row">
                        <span class="cr-price-panel-label">Purchase price</span>
                        <span class="cr-price-panel-value">
                            <?= number_format($item->getBuyPrice()) ?> coins
                        </span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="cr-detail-actions">
                <?php if ($isOwner): ?>
                    <div class="cr-alert cr-alert-info" style="margin-bottom: 12px;">
                        This is your listing. Students cannot rent or buy their own items.
                    </div>
                    <div class="cr-action-row">
                        <?php if ($actions['can_manage']): ?>
                            <a href="<?= e(url('marketplace.php?action=edit&id=' . (int) $item->getId())) ?>" class="cr-btn cr-btn-primary">Edit listing</a>
                        <?php else: ?>
                            <button type="button" class="cr-btn cr-btn-secondary" disabled>Editing locked</button>
                        <?php endif; ?>
                        <a href="<?= e(url('marketplace.php?action=my_listings')) ?>" class="cr-btn cr-btn-secondary">Manage in My Listings</a>
                    </div>
                <?php elseif ($actions['show_unavailable']): ?>
                    <div class="cr-alert cr-alert-info" style="margin-bottom: 12px;">
                        This item is currently <strong><?= e($status) ?></strong> and cannot be requested right now.
                    </div>
                    <button type="button" class="cr-btn cr-btn-secondary cr-btn-block" disabled>Unavailable</button>
                <?php else: ?>
                    <div class="cr-action-row">
                        <?php if ($actions['can_rent']): ?>
                            <a href="<?= e($rentalUrl) ?>" class="cr-btn cr-btn-teal">Request Rent</a>
                        <?php endif; ?>
                        <?php if ($actions['can_buy']): ?>
                            <form method="post" action="<?= e(url((string) campusrent_config('purchase_route', 'purchases.php?action=buy'))) ?>" style="display: inline;">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="item_id" value="<?= (int) $item->getId() ?>">
                                <button type="submit" class="cr-btn cr-btn-primary">Buy</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if ($viewerId === null): ?>
                        <p class="cr-help" style="margin: 10px 0 0;">
                            Sign in with your campus account to proceed with a rental request or purchase.
                        </p>
                    <?php else: ?>
                        <p class="cr-help" style="margin: 10px 0 0;">
                            All exchanges are completed in person on campus using a 6-character handover verification code.
                        </p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="cr-owner-box">
                <div class="cr-owner-label">Listed by</div>
                <div class="cr-owner-name"><?= e($details['owner_name']) ?></div>
                <div class="cr-owner-meta">
                    <span class="cr-mono"><?= e($details['owner_usn']) ?></span>
                    <?php if ($memberSince !== null): ?>
                        <span aria-hidden="true">&middot;</span>
                        <span>Member since <?= e($memberSince) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<section class="cr-card" style="margin-top: 20px;">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Item description</h2>
        <?php if ($postedDate !== null): ?>
            <span class="cr-help">Listed on <?= e($postedDate) ?></span>
        <?php endif; ?>
    </div>
    <div class="cr-card-body">
        <p class="cr-description-text"><?= nl2br(e($item->getDescription())) ?></p>

        <dl class="cr-dl" style="margin-top: 22px; padding-top: 18px; border-top: 1px solid var(--cr-border);">
            <dt>Category</dt>
            <dd><?= e($details['category_name']) ?></dd>

            <dt>Condition</dt>
            <dd><?= e($item->getCondition()) ?></dd>

            <dt>Listing type</dt>
            <dd><?= e($listingType === 'Both' ? 'Rent & Buy' : $listingType) ?></dd>

            <dt>Availability</dt>
            <dd><?= e($status) ?></dd>
        </dl>
    </div>
</section>

<div style="margin-top: 20px;">
    <a href="<?= e(url('marketplace.php')) ?>" class="cr-btn cr-btn-secondary">Back to Marketplace</a>
</div>
