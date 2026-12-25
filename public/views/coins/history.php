<?php
/**
 * Coin History View (M7 Coin Management)
 *
 * Displays:
 *   - Current balance (from CoinService)
 *   - Total credits & total debits (from real ledger rows only)
 *   - Immutable transaction ledger: type, Credit/Debit label, amount, date/time, related transaction
 */
/** @var array<string, mixed> $overview */
$items = $overview['items'];
$balance = (int) $overview['balance'];
$totalCredits = (int) $overview['total_credits'];
$totalDebits = (int) $overview['total_debits'];
$totalRecords = (int) $overview['total_records'];
$page = (int) $overview['page'];
$totalPages = (int) $overview['total_pages'];
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">Coin History</h1>
        <p class="cr-page-subtitle">Your CampusRent coin balance and complete, immutable transaction ledger.</p>
    </div>
    <a href="<?= e(url('handover.php')) ?>" class="cr-btn cr-btn-secondary">View Handovers</a>
</div>

<section class="cr-summary-row" aria-label="Coin summary">
    <div class="cr-summary-card cr-summary-card--primary">
        <div class="cr-summary-label">Current balance</div>
        <div class="cr-summary-value">
            <?= number_format($balance) ?><span class="cr-summary-unit">coins</span>
        </div>
        <div class="cr-summary-meta">Available for rentals and purchases</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">Total credited</div>
        <div class="cr-summary-value cr-summary-value--credit">
            +<?= number_format($totalCredits) ?><span class="cr-summary-unit">coins</span>
        </div>
        <div class="cr-summary-meta">Signup grant, releases, refunds, sales</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">Total debited</div>
        <div class="cr-summary-value cr-summary-value--debit">
            &minus;<?= number_format($totalDebits) ?><span class="cr-summary-unit">coins</span>
        </div>
        <div class="cr-summary-meta">Rental holds and purchases</div>
    </div>
</section>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Transaction ledger</h2>
        <span class="cr-badge cr-badge-neutral"><?= number_format($totalRecords) ?> <?= $totalRecords === 1 ? 'record' : 'records' ?></span>
    </div>

    <?php if ($items === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No coin transactions yet</h3>
            <p class="cr-empty-text">
                Every coin movement—including your initial signup grant, rental holds, releases, refunds, and purchases—will be recorded here automatically.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Transaction type</th>
                        <th scope="col">Entry</th>
                        <th scope="col">Related transaction</th>
                        <th scope="col">Date &amp; time</th>
                        <th scope="col" class="cr-text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $txn): ?>
                        <?php
                        $isCredit = $txn->isCredit();
                        $formattedDate = $txn->getCreatedAt()
                            ? date('d M Y, h:i A', strtotime($txn->getCreatedAt()))
                            : '—';
                        ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary"><?= e($txn->getType()->value) ?></div>
                                <div class="cr-cell-secondary">
                                    <?= e($txn->getDescription() ?: $txn->getType()->label()) ?>
                                </div>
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
                                <?= e($formattedDate) ?>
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

        <?php if ($totalPages > 1): ?>
            <div class="cr-card-footer">
                <span style="font-size: 0.825rem; color: var(--cr-text-muted);">
                    Page <?= $page ?> of <?= $totalPages ?>
                </span>
                <nav class="cr-pagination" aria-label="Coin history pagination">
                    <?php if ($page > 1): ?>
                        <a href="<?= e(url('coins.php?page=' . ($page - 1))) ?>" class="cr-page-link">Previous</a>
                    <?php endif; ?>

                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <a
                            href="<?= e(url('coins.php?page=' . $p)) ?>"
                            class="cr-page-link <?= $p === $page ? 'is-active' : '' ?>"
                            <?= $p === $page ? 'aria-current="page"' : '' ?>
                        >
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= e(url('coins.php?page=' . ($page + 1))) ?>" class="cr-page-link">Next</a>
                    <?php endif; ?>
                </nav>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
