<?php
/**
 * Student Dashboard View (M1 / M2)
 *
 * Expected variables:
 *   - $profile (array{student: \CampusRent\Models\Student, coin_balance: int, stats: array<string, int>, unread_notifications: \CampusRent\Models\Notification[]})
 *   - $recentCoinHistory (array<string, mixed>)
 *   - $csrfToken (string)
 */
/** @var \CampusRent\Models\Student $student */
$student = $profile['student'];
$coinBalance = (int) $profile['coin_balance'];
$stats = $profile['stats'];
$unreadNotifications = $profile['unread_notifications'];
$recentTxns = $recentCoinHistory['items'] ?? [];
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">Welcome, <?= e($student->getName()) ?></h1>
        <p class="cr-page-subtitle">
            <span class="cr-mono"><?= e($student->getUsn()) ?></span> · <?= e($student->getEmail()) ?>
        </p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="<?= e(url('profile.php')) ?>" class="cr-btn cr-btn-primary">My Profile</a>
        <a href="<?= e(url('coins.php')) ?>" class="cr-btn cr-btn-secondary">Coin History</a>
    </div>
</div>

<?php if (!$student->isVerified()): ?>
    <div class="cr-alert cr-alert-error" role="alert" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
        <span>Please update your account email to an eligible <span class="cr-mono">@cambridge.edu.in</span> address to access marketplace, rentals, purchases, coins, and handovers.</span>
        <a href="<?= e(url('update_email.php')) ?>" class="cr-btn cr-btn-primary cr-btn-sm">Update Email</a>
    </div>
<?php endif; ?>

<section class="cr-summary-row cr-summary-row--4" aria-label="Account summary">
    <div class="cr-summary-card cr-summary-card--primary">
        <div class="cr-summary-label">Coin balance</div>
        <div class="cr-summary-value">
            <?= number_format($coinBalance) ?><span class="cr-summary-unit">coins</span>
        </div>
        <div class="cr-summary-meta">Available for rentals and purchases</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">My listings</div>
        <div class="cr-summary-value"><?= number_format((int) $stats['listings_count']) ?></div>
        <div class="cr-summary-meta"><?= number_format((int) $stats['available_listings_count']) ?> available</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">Rentals</div>
        <div class="cr-summary-value"><?= number_format((int) $stats['rentals_count']) ?></div>
        <div class="cr-summary-meta"><?= number_format((int) $stats['active_rentals_count']) ?> active</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">Purchases</div>
        <div class="cr-summary-value"><?= number_format((int) $stats['purchases_count']) ?></div>
        <div class="cr-summary-meta">Bought or sold</div>
    </div>
</section>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Quick navigation</h2>
    </div>
    <div class="cr-card-body">
        <div class="cr-quick-grid">
            <div class="cr-quick-item is-disabled" aria-disabled="true">
                <div class="cr-quick-title-row">
                    <span class="cr-quick-title">Browse Marketplace</span>
                </div>
                <p class="cr-quick-desc">Search available items to rent or buy.</p>
            </div>

            <div class="cr-quick-item is-disabled" aria-disabled="true">
                <div class="cr-quick-title-row">
                    <span class="cr-quick-title">Add Listing</span>
                </div>
                <p class="cr-quick-desc">List textbooks, calculators, or lab gear.</p>
            </div>

            <a href="<?= e(url('profile.php#my-listings')) ?>" class="cr-quick-item">
                <div class="cr-quick-title-row">
                    <span class="cr-quick-title">My Listings</span>
                </div>
                <p class="cr-quick-desc">Review items you have listed and their current status.</p>
            </a>

            <a href="<?= e(url('profile.php#rental-history')) ?>" class="cr-quick-item">
                <div class="cr-quick-title-row">
                    <span class="cr-quick-title">My Rentals</span>
                </div>
                <p class="cr-quick-desc">Track items you rented or lent out on campus.</p>
            </a>

            <a href="<?= e(url('profile.php#purchase-history')) ?>" class="cr-quick-item">
                <div class="cr-quick-title-row">
                    <span class="cr-quick-title">My Purchases</span>
                </div>
                <p class="cr-quick-desc">View completed and pending campus purchases or sales.</p>
            </a>

            <a href="<?= e(url('coins.php')) ?>" class="cr-quick-item">
                <div class="cr-quick-title-row">
                    <span class="cr-quick-title">Coin History</span>
                </div>
                <p class="cr-quick-desc">Inspect your complete immutable coin ledger.</p>
            </a>

            <a href="<?= e(url('profile.php')) ?>" class="cr-quick-item">
                <div class="cr-quick-title-row">
                    <span class="cr-quick-title">Profile</span>
                </div>
                <p class="cr-quick-desc">View student details, USN, balance, and full history.</p>
            </a>

            <form method="post" action="<?= e(url('logout.php')) ?>" class="cr-quick-item-form">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <button type="submit" class="cr-quick-item cr-quick-item-btn">
                    <div class="cr-quick-title-row">
                        <span class="cr-quick-title">Logout</span>
                    </div>
                    <p class="cr-quick-desc">Sign out and end your active session securely.</p>
                </button>
            </form>
        </div>
    </div>
</section>

<?php if ($unreadNotifications !== []): ?>
    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">Unread notifications</h2>
            <span class="cr-badge cr-badge-pending"><?= count($unreadNotifications) ?> new</span>
        </div>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <tbody>
                    <?php foreach ($unreadNotifications as $notification): ?>
                        <tr>
                            <td><?= e($notification->getMessage()) ?></td>
                            <td class="cr-text-right" style="color: var(--cr-text-muted); white-space: nowrap;">
                                <?= e($notification->getCreatedAt() ? date('d M Y, h:i A', strtotime($notification->getCreatedAt())) : '—') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Recent coin activity</h2>
        <a href="<?= e(url('coins.php')) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">View full ledger</a>
    </div>

    <?php if ($recentTxns === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No coin transactions yet</h3>
            <p class="cr-empty-text">
                Your welcome grant, rental holds, releases, refunds, and purchases will appear here.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Transaction</th>
                        <th scope="col">Entry</th>
                        <th scope="col">Reference</th>
                        <th scope="col">Date</th>
                        <th scope="col" class="cr-text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentTxns as $txn): ?>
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
    <?php endif; ?>
</section>
