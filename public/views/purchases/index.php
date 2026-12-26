<?php
/**
 * Purchases List View (M6 Purchase Module)
 * Shows the signed-in student's purchases (as buyer) and sales (as seller).
 */
/** @var int $studentId */
/** @var CampusRent\Models\PurchaseTransaction[] $myPurchases */
/** @var CampusRent\Models\PurchaseTransaction[] $mySales */
$purchaseBadgeClass = static function (string $status): string {
    return match ($status) {
        'Completed' => 'cr-badge-credit',
        'Confirmed', 'AwaitingHandover' => 'cr-badge-pending',
        'Cancelled' => 'cr-badge-debit',
        default => 'cr-badge-neutral',
    };
};
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">Purchases</h1>
        <p class="cr-page-subtitle">View items you have purchased and manage sales for items other students bought from you.</p>
    </div>
</div>

<section class="cr-summary-row" aria-label="Purchase summary">
    <div class="cr-summary-card cr-summary-card--primary">
        <div class="cr-summary-label">Total purchase activity</div>
        <div class="cr-summary-value"><?= number_format(count($myPurchases) + count($mySales)) ?></div>
        <div class="cr-summary-meta">Purchases as buyer and sales as seller</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">My purchases (as buyer)</div>
        <div class="cr-summary-value"><?= number_format(count($myPurchases)) ?></div>
        <div class="cr-summary-meta">Items you bought</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">My sales (as seller)</div>
        <div class="cr-summary-value"><?= number_format(count($mySales)) ?></div>
        <div class="cr-summary-meta">Items sold to other students</div>
    </div>
</section>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">My purchases (as buyer)</h2>
        <span class="cr-badge cr-badge-neutral"><?= count($myPurchases) ?> <?= count($myPurchases) === 1 ? 'purchase' : 'purchases' ?></span>
    </div>

    <?php if ($myPurchases === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No purchases yet</h3>
            <p class="cr-empty-text">
                When you buy an available campus item, its status, campus handover details, and verification code will appear here.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Purchase</th>
                        <th scope="col">Date</th>
                        <th scope="col">Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="cr-text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($myPurchases as $purchase): ?>
                        <?php
                        $statusValue = $purchase->getStatus()->value;
                        $createdLabel = $purchase->getCreatedAt()
                            ? date('d M Y, h:i A', strtotime($purchase->getCreatedAt()))
                            : '—';
                        ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary cr-mono">Purchase #<?= (int) $purchase->getId() ?></div>
                                <div class="cr-cell-secondary">Item #<?= (int) $purchase->getItemId() ?> · Seller #<?= (int) $purchase->getSellerId() ?></div>
                            </td>
                            <td style="white-space: nowrap; color: var(--cr-text-muted);"><?= e($createdLabel) ?></td>
                            <td style="white-space: nowrap;">
                                <span class="cr-cell-primary"><?= number_format($purchase->getAmount()) ?> coins</span>
                            </td>
                            <td>
                                <span class="cr-badge <?= e($purchaseBadgeClass($statusValue)) ?>"><?= e($statusValue) ?></span>
                            </td>
                            <td class="cr-text-right">
                                <a href="<?= e(url('purchases.php?action=view&id=' . (int) $purchase->getId())) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">View details</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">My sales (as seller)</h2>
        <span class="cr-badge cr-badge-neutral"><?= count($mySales) ?> <?= count($mySales) === 1 ? 'sale' : 'sales' ?></span>
    </div>

    <?php if ($mySales === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No sales yet</h3>
            <p class="cr-empty-text">
                When another student purchases one of your listed items, you can coordinate handover and verify completion here.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Sale</th>
                        <th scope="col">Date</th>
                        <th scope="col">Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="cr-text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mySales as $purchase): ?>
                        <?php
                        $statusValue = $purchase->getStatus()->value;
                        $createdLabel = $purchase->getCreatedAt()
                            ? date('d M Y, h:i A', strtotime($purchase->getCreatedAt()))
                            : '—';
                        ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary cr-mono">Purchase #<?= (int) $purchase->getId() ?></div>
                                <div class="cr-cell-secondary">Item #<?= (int) $purchase->getItemId() ?> · Buyer #<?= (int) $purchase->getBuyerId() ?></div>
                            </td>
                            <td style="white-space: nowrap; color: var(--cr-text-muted);"><?= e($createdLabel) ?></td>
                            <td style="white-space: nowrap;">
                                <span class="cr-cell-primary"><?= number_format($purchase->getAmount()) ?> coins</span>
                            </td>
                            <td>
                                <span class="cr-badge <?= e($purchaseBadgeClass($statusValue)) ?>"><?= e($statusValue) ?></span>
                            </td>
                            <td class="cr-text-right">
                                <a href="<?= e(url('purchases.php?action=view&id=' . (int) $purchase->getId())) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">
                                    <?= $statusValue === 'AwaitingHandover' ? 'Verify code' : 'View details' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
