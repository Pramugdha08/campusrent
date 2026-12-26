<?php
/**
 * My Listings View (M3 Item Management)
 *
 * Allows the logged-in student to view, edit, and delete their own listings.
 * Items that are Reserved, Rented, Sold, or have active rentals / pending
 * purchases are clearly marked as locked and cannot be edited or deleted.
 */
/** @var array<int, array<string, mixed>> $listings */
/** @var int $totalCount */
/** @var int $availableCount */
/** @var int $lockedCount */
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">My Listings</h1>
        <p class="cr-page-subtitle">Manage the items you have posted for rent or sale on CampusRent.</p>
    </div>
    <a href="<?= e(url('marketplace.php?action=create')) ?>" class="cr-btn cr-btn-primary">Add item</a>
</div>

<section class="cr-summary-row" aria-label="Listing summary">
    <div class="cr-summary-card cr-summary-card--primary">
        <div class="cr-summary-label">Total listings</div>
        <div class="cr-summary-value"><?= number_format($totalCount) ?></div>
        <div class="cr-summary-meta">Posted from your account</div>
    </div>
    <div class="cr-summary-card">
        <div class="cr-summary-label">Editable / Available</div>
        <div class="cr-summary-value cr-summary-value--credit"><?= number_format($availableCount) ?></div>
        <div class="cr-summary-meta">Open for updates or removal</div>
    </div>
    <div class="cr-summary-card">
        <div class="cr-summary-label">Locked</div>
        <div class="cr-summary-value"><?= number_format($lockedCount) ?></div>
        <div class="cr-summary-meta">Active rental, pending purchase, or sold</div>
    </div>
</section>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Your items</h2>
        <span class="cr-badge cr-badge-neutral"><?= $totalCount ?> <?= $totalCount === 1 ? 'listing' : 'listings' ?></span>
    </div>

    <?php if ($listings === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">You have no listings yet</h3>
            <p class="cr-empty-text">
                Share textbooks, calculators, lab equipment, or hostel essentials with other students on campus.
            </p>
            <a href="<?= e(url('marketplace.php?action=create')) ?>" class="cr-btn cr-btn-teal">Add your first item</a>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Item</th>
                        <th scope="col">Type</th>
                        <th scope="col">Price</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="cr-text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($listings as $row): ?>
                        <?php
                        $itemId = (int) $row['id'];
                        $status = (string) $row['status'];
                        $listingType = (string) $row['listing_type'];
                        $isLocked = !empty($row['is_locked']);
                        $lockReason = (string) ($row['lock_reason'] ?? '');
                        $imagePath = isset($row['image_path']) && $row['image_path'] !== '' ? (string) $row['image_path'] : null;

                        $statusBadgeClass = match ($status) {
                            'Available' => $isLocked ? 'cr-badge-pending' : 'cr-badge-credit',
                            'Reserved', 'Rented' => 'cr-badge-pending',
                            default => 'cr-badge-debit',
                        };
                        ?>
                        <tr>
                            <td>
                                <div class="cr-listing-cell">
                                    <a href="<?= e(url('marketplace.php?action=view&id=' . $itemId)) ?>" class="cr-listing-thumb-link" tabindex="-1" aria-hidden="true">
                                        <?php if ($imagePath !== null): ?>
                                            <img src="<?= e(url($imagePath)) ?>" alt="" class="cr-listing-thumb">
                                        <?php else: ?>
                                            <div class="cr-listing-thumb cr-listing-thumb--empty">No photo</div>
                                        <?php endif; ?>
                                    </a>
                                    <div>
                                        <div class="cr-cell-primary">
                                            <a href="<?= e(url('marketplace.php?action=view&id=' . $itemId)) ?>"><?= e($row['name']) ?></a>
                                        </div>
                                        <div class="cr-cell-secondary">
                                            <?= e($row['category_name']) ?> &middot; <?= e($row['item_condition']) ?>
                                        </div>
                                        <?php if ($isLocked && $lockReason !== ''): ?>
                                            <div class="cr-cell-secondary cr-lock-note"><?= e($lockReason) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="cr-badge cr-badge-neutral"><?= e($listingType === 'Both' ? 'Rent / Buy' : $listingType) ?></span>
                            </td>
                            <td style="white-space: nowrap;">
                                <?php if ($listingType === 'Rent' || $listingType === 'Both'): ?>
                                    <div class="cr-cell-primary" style="font-size: 0.85rem;"><?= number_format((int) $row['rent_price_per_day']) ?> / day</div>
                                <?php endif; ?>
                                <?php if ($listingType === 'Buy' || $listingType === 'Both'): ?>
                                    <div class="cr-cell-secondary"><?= number_format((int) $row['buy_price']) ?> buy</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cr-badge <?= e($statusBadgeClass) ?>"><?= e($status) ?></span>
                            </td>
                            <td class="cr-text-right">
                                <div class="cr-table-actions">
                                    <a href="<?= e(url('marketplace.php?action=view&id=' . $itemId)) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">View</a>
                                    <?php if ($isLocked): ?>
                                        <button type="button" class="cr-btn cr-btn-secondary cr-btn-sm" disabled title="<?= e($lockReason) ?>">Edit</button>
                                        <button type="button" class="cr-btn cr-btn-danger-outline cr-btn-sm" disabled title="<?= e($lockReason) ?>">Delete</button>
                                    <?php else: ?>
                                        <a href="<?= e(url('marketplace.php?action=edit&id=' . $itemId)) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">Edit</a>
                                        <button
                                            type="button"
                                            class="cr-btn cr-btn-danger-outline cr-btn-sm js-delete-listing"
                                            data-item-id="<?= $itemId ?>"
                                            data-item-name="<?= e($row['name']) ?>"
                                        >
                                            Delete
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Delete Confirmation Modal -->
<div id="mp-delete-modal" class="cr-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="mp-delete-modal-title">
    <div class="cr-modal">
        <div class="cr-modal-header">
            <h2 id="mp-delete-modal-title" class="cr-card-title">Delete listing?</h2>
        </div>
        <div class="cr-modal-body">
            <p style="margin: 0; font-size: 0.925rem; color: var(--cr-text-muted);">
                Are you sure you want to permanently delete <strong id="mp-delete-item-name" style="color: var(--cr-navy);"></strong>? This action cannot be undone.
            </p>
        </div>
        <div class="cr-modal-footer">
            <button type="button" id="mp-delete-cancel" class="cr-btn cr-btn-secondary cr-btn-sm">Cancel</button>
            <form method="post" action="<?= e(url('marketplace.php?action=delete')) ?>" id="mp-delete-form" style="margin: 0;">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="item_id" id="mp-delete-item-id" value="">
                <button type="submit" class="cr-btn cr-btn-danger cr-btn-sm">Delete listing</button>
            </form>
        </div>
    </div>
</div>
