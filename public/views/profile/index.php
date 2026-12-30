<?php
/**
 * Student Profile View (M2 Profile — Read-Only)
 *
 * Displays:
 *   - Student name, email, USN, member since, current coin balance (via CoinService)
 *   - My listed items
 *   - Rental history (no handover codes exposed)
 *   - Purchase history (no handover codes exposed)
 *   - Coin transaction history (paginated via CoinService)
 *
 * Intentionally contains NO profile edit form and NO balance mutation controls.
 *
 * @var array<string, mixed> $profile
 * @var array<int, array<string, mixed>> $listings
 * @var array<int, array<string, mixed>> $rentals
 * @var array<int, array<string, mixed>> $purchases
 * @var array<string, mixed> $coinHistory
 */
/** @var \CampusRent\Models\Student $student */
$student = $profile['student'];
$coinBalance = (int) $profile['coin_balance'];
$stats = $profile['stats'];

$coinItems = $coinHistory['items'] ?? [];
$coinPage = (int) ($coinHistory['page'] ?? 1);
$coinTotalPages = (int) ($coinHistory['total_pages'] ?? 1);
$coinTotalRecords = (int) ($coinHistory['total_records'] ?? 0);

$statusBadgeClass = static function (string $status): string {
    return match ($status) {
        'Available', 'Returned', 'Completed' => 'cr-badge-credit',
        'Rejected', 'Cancelled', 'Sold' => 'cr-badge-debit',
        'Requested', 'Accepted', 'AwaitingHandover', 'Rented', 'Confirmed', 'Reserved' => 'cr-badge-pending',
        default => 'cr-badge-neutral',
    };
};

$memberSince = $student->getCreatedAt()
    ? date('d M Y', strtotime($student->getCreatedAt()))
    : '—';
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">My Profile</h1>
        <p class="cr-page-subtitle">Your student account details, coin balance, listings, and transaction history.</p>
    </div>
    <a href="<?= e(url('dashboard.php')) ?>" class="cr-btn cr-btn-secondary">Back to Dashboard</a>
</div>

<?php if (!$student->isVerified()): ?>
    <div class="cr-alert cr-alert-error" role="alert" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
        <span>Please update your account email to an eligible <span class="cr-mono">@cambridge.edu.in</span> address to access CampusRent features.</span>
        <a href="<?= e(url('update_email.php')) ?>" class="cr-btn cr-btn-primary cr-btn-sm">Update Email</a>
    </div>
<?php endif; ?>

<section class="cr-card" aria-label="Student account details">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Student details</h2>
        <span class="cr-badge <?= $student->isVerified() ? 'cr-badge-credit' : 'cr-badge-pending' ?>">
            <?= $student->isVerified() ? 'Active Student' : 'Email Update Required' ?>
        </span>
    </div>
    <div class="cr-card-body">
        <div class="cr-detail-grid">
            <dl class="cr-dl">
                <dt>Full name</dt>
                <dd><?= e($student->getName()) ?></dd>

                <dt>Email address</dt>
                <dd><?= e($student->getEmail()) ?></dd>

                <dt>USN</dt>
                <dd class="cr-mono"><?= e($student->getUsn()) ?></dd>

                <dt>Member since</dt>
                <dd><?= e($memberSince) ?></dd>
            </dl>

            <div class="cr-summary-card cr-summary-card--primary">
                <div class="cr-summary-label">Current coin balance</div>
                <div class="cr-summary-value">
                    <?= number_format($coinBalance) ?><span class="cr-summary-unit">coins</span>
                </div>
                <div class="cr-summary-meta">Available for rentals and purchases</div>
            </div>
        </div>
    </div>
</section>

<nav class="cr-section-tabs" aria-label="Profile sections">
    <a href="#my-listings" class="cr-section-tab">My Listed Items (<?= count($listings) ?>)</a>
    <a href="#rental-history" class="cr-section-tab">Rental History (<?= count($rentals) ?>)</a>
    <a href="#purchase-history" class="cr-section-tab">Purchase History (<?= count($purchases) ?>)</a>
    <a href="#coin-history" class="cr-section-tab">Coin History (<?= number_format($coinTotalRecords) ?>)</a>
</nav>

<!-- My Listed Items -->
<section class="cr-card" id="my-listings">
    <div class="cr-card-header">
        <h2 class="cr-card-title">My listed items</h2>
        <span class="cr-badge cr-badge-neutral"><?= number_format((int) $stats['listings_count']) ?> total</span>
    </div>

    <?php if ($listings === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No items listed yet</h3>
            <p class="cr-empty-text">
                Once you list textbooks, electronics, or lab equipment, they will appear here.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Item</th>
                        <th scope="col">Category</th>
                        <th scope="col">Type</th>
                        <th scope="col">Pricing</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($listings as $item): ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary"><?= e($item['name']) ?></div>
                                <div class="cr-cell-secondary">Condition: <?= e($item['item_condition']) ?></div>
                            </td>
                            <td><?= e($item['category_name']) ?></td>
                            <td><span class="cr-badge cr-badge-neutral"><?= e($item['listing_type']) ?></span></td>
                            <td style="white-space: nowrap;">
                                <?php if ($item['listing_type'] === 'Rent' || $item['listing_type'] === 'Both'): ?>
                                    <div><?= number_format((int) $item['rent_price_per_day']) ?> coins/day</div>
                                <?php endif; ?>
                                <?php if ($item['listing_type'] === 'Buy' || $item['listing_type'] === 'Both'): ?>
                                    <div class="cr-cell-secondary">Buy: <?= number_format((int) $item['buy_price']) ?> coins</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cr-badge <?= e($statusBadgeClass((string) $item['status'])) ?>">
                                    <?= e($item['status']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Rental History -->
<section class="cr-card" id="rental-history">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Rental history</h2>
        <span class="cr-badge cr-badge-neutral"><?= count($rentals) ?> <?= count($rentals) === 1 ? 'record' : 'records' ?></span>
    </div>

    <?php if ($rentals === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No rental history yet</h3>
            <p class="cr-empty-text">
                Items you request to rent or lend out to other students will be tracked here.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Item</th>
                        <th scope="col">Role</th>
                        <th scope="col">Dates</th>
                        <th scope="col" class="cr-text-right">Cost</th>
                        <th scope="col">Status</th>
                        <th scope="col">Handover</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rentals as $rental): ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary"><?= e($rental['item_name']) ?></div>
                                <div class="cr-cell-secondary">
                                    With <?= e($rental['counterparty_name']) ?> · #<?= (int) $rental['id'] ?>
                                </div>
                            </td>
                            <td><span class="cr-badge cr-badge-neutral"><?= e($rental['my_role']) ?></span></td>
                            <td style="white-space: nowrap;">
                                <div><?= e(date('d M', strtotime((string) $rental['start_date']))) ?> – <?= e(date('d M Y', strtotime((string) $rental['return_date']))) ?></div>
                                <div class="cr-cell-secondary"><?= (int) $rental['days'] ?> <?= (int) $rental['days'] === 1 ? 'day' : 'days' ?></div>
                            </td>
                            <td class="cr-text-right">
                                <span class="cr-amount"><?= number_format((int) $rental['cost']) ?> coins</span>
                            </td>
                            <td>
                                <span class="cr-badge <?= e($statusBadgeClass((string) $rental['status'])) ?>">
                                    <?= e($rental['status']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($rental['handover_id'])): ?>
                                    <a href="<?= e(url('handover.php?action=view&id=' . (int) $rental['handover_id'])) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">
                                        <?= !empty($rental['handover_verified_at']) ? 'Verified' : 'View' ?>
                                    </a>
                                <?php else: ?>
                                    <span style="color: var(--cr-text-light);">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Purchase History -->
<section class="cr-card" id="purchase-history">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Purchase history</h2>
        <span class="cr-badge cr-badge-neutral"><?= count($purchases) ?> <?= count($purchases) === 1 ? 'record' : 'records' ?></span>
    </div>

    <?php if ($purchases === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No purchase history yet</h3>
            <p class="cr-empty-text">
                Items you buy or sell on CampusRent will appear here with their handover status.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Item</th>
                        <th scope="col">Role</th>
                        <th scope="col">Date</th>
                        <th scope="col" class="cr-text-right">Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col">Handover</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($purchases as $purchase): ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary"><?= e($purchase['item_name']) ?></div>
                                <div class="cr-cell-secondary">
                                    With <?= e($purchase['counterparty_name']) ?> · #<?= (int) $purchase['id'] ?>
                                </div>
                            </td>
                            <td><span class="cr-badge cr-badge-neutral"><?= e($purchase['my_role']) ?></span></td>
                            <td style="white-space: nowrap; color: var(--cr-text-muted);">
                                <?= e(date('d M Y', strtotime((string) $purchase['created_at']))) ?>
                            </td>
                            <td class="cr-text-right">
                                <span class="cr-amount"><?= number_format((int) $purchase['amount']) ?> coins</span>
                            </td>
                            <td>
                                <span class="cr-badge <?= e($statusBadgeClass((string) $purchase['status'])) ?>">
                                    <?= e($purchase['status']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($purchase['handover_id'])): ?>
                                    <a href="<?= e(url('handover.php?action=view&id=' . (int) $purchase['handover_id'])) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">
                                        <?= !empty($purchase['handover_verified_at']) ? 'Verified' : 'View' ?>
                                    </a>
                                <?php else: ?>
                                    <span style="color: var(--cr-text-light);">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Coin Transaction History -->
<section class="cr-card" id="coin-history">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Coin transaction history</h2>
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <span class="cr-badge cr-badge-neutral"><?= number_format($coinTotalRecords) ?> <?= $coinTotalRecords === 1 ? 'record' : 'records' ?></span>
            <a href="<?= e(url('coins.php')) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">Full ledger</a>
        </div>
    </div>

    <?php if ($coinItems === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No coin transactions yet</h3>
            <p class="cr-empty-text">
                Your immutable coin transaction history will appear here automatically.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Transaction type</th>
                        <th scope="col">Entry</th>
                        <th scope="col">Reference</th>
                        <th scope="col">Date &amp; time</th>
                        <th scope="col" class="cr-text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($coinItems as $txn): ?>
                        <?php $isCredit = $txn->isCredit(); ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary"><?= e($txn->getType()->value) ?></div>
                                <div class="cr-cell-secondary"><?= e($txn->getDescription() ?: $txn->getType()->label()) ?></div>
                            </td>
                            <td>
                                <span class="cr-badge <?= $isCredit ? 'cr-badge-credit' : 'cr-badge-debit' ?>">
                                    <?= e($txn->getDirectionLabel()) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($txn->getRefType() !== null && $txn->getRefId() !== null): ?>
                                    <span class="cr-mono"><?= e($txn->getReferenceLabel()) ?></span>
                                <?php else: ?>
                                    <span style="color: var(--cr-text-light);">Account</span>
                                <?php endif; ?>
                            </td>
                            <td style="white-space: nowrap; color: var(--cr-text-muted);">
                                <?= e($txn->getCreatedAt() ? date('d M Y, h:i A', strtotime($txn->getCreatedAt())) : '—') ?>
                            </td>
                            <td class="cr-text-right">
                                <span class="cr-amount <?= $isCredit ? 'cr-amount--credit' : 'cr-amount--debit' ?>">
                                    <?= $isCredit ? '+' : '&minus;' ?><?= number_format($txn->getAbsoluteAmount()) ?> coins
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($coinTotalPages > 1): ?>
            <div class="cr-card-footer">
                <span style="font-size: 0.825rem; color: var(--cr-text-muted);">
                    Page <?= $coinPage ?> of <?= $coinTotalPages ?>
                </span>
                <nav class="cr-pagination" aria-label="Profile coin history pagination">
                    <?php if ($coinPage > 1): ?>
                        <a href="<?= e(url('profile.php?coin_page=' . ($coinPage - 1) . '#coin-history')) ?>" class="cr-page-link">Previous</a>
                    <?php endif; ?>
                    <?php for ($p = 1; $p <= $coinTotalPages; $p++): ?>
                        <a
                            href="<?= e(url('profile.php?coin_page=' . $p . '#coin-history')) ?>"
                            class="cr-page-link <?= $p === $coinPage ? 'is-active' : '' ?>"
                            <?= $p === $coinPage ? 'aria-current="page"' : '' ?>
                        >
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($coinPage < $coinTotalPages): ?>
                        <a href="<?= e(url('profile.php?coin_page=' . ($coinPage + 1) . '#coin-history')) ?>" class="cr-page-link">Next</a>
                    <?php endif; ?>
                </nav>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
