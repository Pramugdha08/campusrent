<?php
/**
 * Purchase Detail View (M6 Purchase Module)
 *
 * Security rule:
 *   - Handover 6-character code is shown ONLY when $canViewCode is true (buyer only).
 */
/** @var CampusRent\Models\PurchaseTransaction $purchase */
/** @var ?CampusRent\Models\Handover $handover */
/** @var ?CampusRent\Models\Item $item */
/** @var bool $isBuyer */
/** @var bool $isSeller */
/** @var bool $canViewCode */
/** @var ?string $verifyError */
/** @var array<string, string> $formErrors */

$formErrors = is_array($formErrors ?? null) ? $formErrors : [];
$purchaseId = (int) $purchase->getId();
$status = $purchase->getStatus()->value;
$itemTitle = $item !== null ? $item->getName() : ('Item #' . $purchase->getItemId());
$today = date('Y-m-d');

$badgeClass = match ($status) {
    'Completed' => 'cr-badge-credit',
    'Confirmed', 'AwaitingHandover' => 'cr-badge-pending',
    'Cancelled' => 'cr-badge-debit',
    default => 'cr-badge-neutral',
};

$canCancel = in_array($status, ['Confirmed', 'AwaitingHandover'], true);
?>
<div class="cr-breadcrumb">
    <a href="<?= e(url('purchases.php')) ?>">Purchases</a> &rsaquo; Purchase #<?= $purchaseId ?>
</div>

<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title"><?= e($itemTitle) ?></h1>
        <p class="cr-page-subtitle">
            <span class="cr-mono">Purchase #<?= $purchaseId ?></span> ·
            Your role: <strong><?= $isSeller ? 'Seller' : 'Buyer' ?></strong>
        </p>
    </div>
    <div>
        <span class="cr-badge <?= e($badgeClass) ?>"><?= e($status) ?></span>
    </div>
</div>

<?php if (!empty($verifyError)): ?>
    <div class="cr-alert cr-alert-error" role="alert"><?= e($verifyError) ?></div>
<?php endif; ?>

<div class="cr-detail-grid">
    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">Purchase details</h2>
        </div>
        <div class="cr-card-body">
            <dl class="cr-dl">
                <dt>Purchase ID</dt>
                <dd class="cr-mono">Purchase #<?= $purchaseId ?></dd>

                <dt>Item</dt>
                <dd><?= e($itemTitle) ?> <span class="cr-cell-secondary">(Item #<?= (int) $purchase->getItemId() ?>)</span></dd>

                <dt>Buyer</dt>
                <dd>Student #<?= (int) $purchase->getBuyerId() ?></dd>

                <dt>Seller</dt>
                <dd>Student #<?= (int) $purchase->getSellerId() ?></dd>

                <dt>Amount</dt>
                <dd><?= number_format($purchase->getAmount()) ?> coins</dd>

                <dt>Status</dt>
                <dd><?= e($status) ?></dd>

                <?php if ($purchase->getCreatedAt() !== null): ?>
                    <dt>Purchased on</dt>
                    <dd><?= e(date('d M Y, h:i A', strtotime($purchase->getCreatedAt()))) ?></dd>
                <?php endif; ?>

                <?php if ($purchase->getCompletedAt() !== null): ?>
                    <dt>Completed on</dt>
                    <dd><?= e(date('d M Y, h:i A', strtotime($purchase->getCompletedAt()))) ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </section>

    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">
                <?php if ($status === 'Confirmed'): ?>
                    Schedule campus handover
                <?php elseif ($status === 'AwaitingHandover'): ?>
                    <?= $canViewCode ? 'Your handover code' : 'Verify handover code' ?>
                <?php else: ?>
                    Purchase summary
                <?php endif; ?>
            </h2>
        </div>
        <div class="cr-card-body">
            <?php if ($status === 'Confirmed'): ?>
                <form method="post" action="<?= e(url('purchases.php?action=schedule_handover')) ?>" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="purchase_id" value="<?= $purchaseId ?>">

                    <p style="margin: 0 0 14px; font-size: 0.875rem; color: var(--cr-text-muted);">
                        Payment has been settled and the item is reserved. Either the buyer or seller can schedule the campus meeting point below.
                    </p>

                    <div class="cr-form-group" style="margin-bottom: 12px;">
                        <label for="purchase-location" class="cr-label">Campus meeting location</label>
                        <input
                            type="text"
                            id="purchase-location"
                            name="location"
                            maxlength="120"
                            class="cr-input <?= isset($formErrors['location']) ? 'is-invalid' : '' ?>"
                            placeholder="e.g., Central Library Entrance"
                            required
                        >
                        <?php if (isset($formErrors['location'])): ?>
                            <span class="cr-field-error"><?= e($formErrors['location']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cr-form-grid">
                        <div class="cr-form-group">
                            <label for="purchase-date" class="cr-label">Handover date</label>
                            <input
                                type="date"
                                id="purchase-date"
                                name="handover_date"
                                min="<?= e($today) ?>"
                                value="<?= e($today) ?>"
                                class="cr-input <?= isset($formErrors['handover_date']) ? 'is-invalid' : '' ?>"
                                required
                            >
                            <?php if (isset($formErrors['handover_date'])): ?>
                                <span class="cr-field-error"><?= e($formErrors['handover_date']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="cr-form-group">
                            <label for="purchase-time" class="cr-label">Handover time</label>
                            <input
                                type="time"
                                id="purchase-time"
                                name="handover_time"
                                value="13:30"
                                class="cr-input <?= isset($formErrors['handover_time']) ? 'is-invalid' : '' ?>"
                                required
                            >
                            <?php if (isset($formErrors['handover_time'])): ?>
                                <span class="cr-field-error"><?= e($formErrors['handover_time']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="cr-form-actions">
                        <button type="submit" class="cr-btn cr-btn-teal">Schedule handover &amp; generate code</button>
                    </div>
                </form>

            <?php elseif ($status === 'AwaitingHandover'): ?>
                <?php if ($handover === null): ?>
                    <div class="cr-alert cr-alert-info">Handover details are not available yet.</div>
                <?php else: ?>
                    <dl class="cr-dl" style="margin-bottom: 16px;">
                        <dt>Location</dt>
                        <dd><?= e($handover->getLocation()) ?></dd>

                        <dt>Date</dt>
                        <dd><?= e(date('d M Y', strtotime($handover->getDate()))) ?></dd>

                        <dt>Time</dt>
                        <dd><?= e(date('h:i A', strtotime($handover->getTime()))) ?></dd>
                    </dl>

                    <?php if ($handover->isVerified()): ?>
                        <div class="cr-alert cr-alert-success">This handover code has already been verified.</div>
                    <?php elseif ($canViewCode): ?>
                        <div class="cr-code-box">
                            <div style="font-size: 0.78rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; color: var(--cr-text-muted);">
                                6-character code
                            </div>
                            <div id="handover-code-display" class="cr-code-value"><?= e($handover->getCodeForRecipient()) ?></div>
                            <button
                                type="button"
                                id="copy-handover-code"
                                class="cr-btn cr-btn-secondary cr-btn-sm"
                                data-copy-target="handover-code-display"
                            >
                                Copy code
                            </button>
                        </div>
                        <ol class="cr-step-list" style="margin-top: 14px;">
                            <li>Meet the seller at <strong><?= e($handover->getLocation()) ?></strong>.</li>
                            <li>Inspect the item before sharing this code.</li>
                            <li>The seller enters it to complete the purchase.</li>
                        </ol>
                    <?php elseif ($isSeller): ?>
                        <form method="post" action="<?= e(url('purchases.php?action=confirm_handover')) ?>" autocomplete="off">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="purchase_id" value="<?= $purchaseId ?>">

                            <div class="cr-form-group">
                                <label for="handover-code-input" class="cr-label">Enter code from buyer</label>
                                <input
                                    type="text"
                                    id="handover-code-input"
                                    name="code"
                                    class="cr-input cr-code-input"
                                    maxlength="6"
                                    minlength="6"
                                    placeholder="XXXXXX"
                                    required
                                >
                                <span class="cr-help">For security, the handover code is shown only to the buyer.</span>
                            </div>

                            <div class="cr-form-actions">
                                <button type="submit" class="cr-btn cr-btn-teal" style="width: 100%;">Verify handover &amp; complete sale</button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>

            <?php elseif ($status === 'Completed'): ?>
                <div class="cr-alert cr-alert-success">
                    This purchase is complete. The physical handover has been verified and the item is marked as sold.
                </div>

            <?php elseif ($status === 'Cancelled'): ?>
                <div class="cr-alert cr-alert-error">
                    This purchase was cancelled before completion. The coin settlement was reversed and the item was returned to available status.
                </div>
            <?php endif; ?>

            <?php if ($canCancel): ?>
                <div style="margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--cr-border);">
                    <form method="post" action="<?= e(url('purchases.php?action=cancel')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="purchase_id" value="<?= $purchaseId ?>">
                        <button type="submit" class="cr-btn cr-btn-secondary cr-btn-sm">Cancel purchase &amp; refund coins</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php if ($handover !== null && $status === 'Completed'): ?>
    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">Completed campus handover</h2>
            <span class="cr-badge cr-badge-credit">Verified</span>
        </div>
        <div class="cr-card-body">
            <dl class="cr-dl">
                <dt>Location</dt>
                <dd><?= e($handover->getLocation()) ?></dd>

                <dt>Date</dt>
                <dd><?= e(date('d M Y', strtotime($handover->getDate()))) ?></dd>

                <dt>Time</dt>
                <dd><?= e(date('h:i A', strtotime($handover->getTime()))) ?></dd>

                <?php if ($handover->getVerifiedAt() !== null): ?>
                    <dt>Verified on</dt>
                    <dd><?= e(date('d M Y, h:i A', strtotime($handover->getVerifiedAt()))) ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </section>
<?php endif; ?>

<div style="margin-top: 20px;">
    <a href="<?= e(url('purchases.php')) ?>" class="cr-btn cr-btn-secondary">Back to purchases</a>
</div>
