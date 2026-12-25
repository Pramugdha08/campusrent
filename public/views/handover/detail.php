<?php
/**
 * Handover Detail & Verification View (M8 Handover Management)
 *
 * Security rule:
 *   - Renter / Buyer sees the generated 6-character code to present in person.
 *   - Owner / Seller sees the verification form (never the code itself).
 *   - Once verified, the code is permanently marked used.
 */
/** @var CampusRent\Models\Handover $handover */
/** @var array<string, mixed> $context */
/** @var bool $canViewCode */
/** @var bool $canVerify */
/** @var ?string $verifyError */
$isVerified = $handover->isVerified();
$isRental = $handover->getRefType()->value === 'Rental';
$dateFormatted = date('l, d M Y', strtotime($handover->getDate()));
$timeFormatted = date('h:i A', strtotime($handover->getTime()));
?>
<div class="cr-breadcrumb">
    <a href="<?= e(url('handover.php')) ?>">Campus Handovers</a> &rsaquo; <?= e($handover->getReferenceLabel()) ?>
</div>

<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title"><?= e($context['item_name']) ?></h1>
        <p class="cr-page-subtitle">
            <span class="cr-mono"><?= e($handover->getReferenceLabel()) ?></span> · Physical campus exchange details
        </p>
    </div>
    <div>
        <?php if ($isVerified): ?>
            <span class="cr-badge cr-badge-credit">Handover verified</span>
        <?php else: ?>
            <span class="cr-badge cr-badge-pending">Pending verification</span>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($verifyError)): ?>
    <div class="cr-alert cr-alert-error" role="alert"><?= e($verifyError) ?></div>
<?php endif; ?>

<div class="cr-detail-grid">
    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">Meeting information</h2>
        </div>
        <div class="cr-card-body">
            <dl class="cr-dl">
                <dt>Transaction</dt>
                <dd class="cr-mono"><?= e($handover->getReferenceLabel()) ?></dd>

                <dt>Item</dt>
                <dd><?= e($context['item_name']) ?></dd>

                <dt>Amount</dt>
                <dd><?= number_format((int) $context['amount']) ?> coins</dd>

                <dt>Campus location</dt>
                <dd><?= e($handover->getLocation()) ?></dd>

                <dt>Date</dt>
                <dd><?= e($dateFormatted) ?></dd>

                <dt>Time</dt>
                <dd><?= e($timeFormatted) ?></dd>

                <dt><?= $isRental ? 'Renter' : 'Buyer' ?></dt>
                <dd><?= e($context['code_holder_name']) ?></dd>

                <dt><?= $isRental ? 'Owner' : 'Seller' ?></dt>
                <dd><?= e($context['verifier_name']) ?></dd>

                <?php if ($isVerified): ?>
                    <dt>Verified on</dt>
                    <dd><?= e(date('d M Y, h:i A', strtotime((string) $handover->getVerifiedAt()))) ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </section>

    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">
                <?php if ($isVerified): ?>
                    Verification complete
                <?php elseif ($canViewCode): ?>
                    Your handover code
                <?php else: ?>
                    Verify exchange code
                <?php endif; ?>
            </h2>
        </div>
        <div class="cr-card-body">
            <?php if ($isVerified): ?>
                <div class="cr-alert cr-alert-success" style="margin-bottom: 14px;">
                    This campus handover was successfully verified using its unique 6-character code. The code can no longer be reused.
                </div>
                <p style="margin: 0; font-size: 0.875rem; color: var(--cr-text-muted);">
                    <?= $isRental
                        ? 'After the rental period ends, the owner confirms the return so held coins can be released.'
                        : 'The physical item exchange is confirmed for this purchase transaction.' ?>
                </p>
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
                <div style="margin-top: 16px;">
                    <ol class="cr-step-list">
                        <li>Meet <strong><?= e($context['verifier_name']) ?></strong> at <strong><?= e($handover->getLocation()) ?></strong>.</li>
                        <li>Inspect the item before handing over the code.</li>
                        <li>Read or show this 6-character code so they can verify the handover.</li>
                    </ol>
                </div>
            <?php elseif ($canVerify): ?>
                <form method="post" action="<?= e(url('handover.php?action=verify')) ?>" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="handover_id" value="<?= (int) $handover->getId() ?>">

                    <div class="cr-form-group">
                        <label for="handover-code-input" class="cr-label">
                            Enter code from <?= e($context['code_holder_name']) ?>
                        </label>
                        <input
                            type="text"
                            id="handover-code-input"
                            name="code"
                            class="cr-input cr-code-input"
                            maxlength="6"
                            minlength="6"
                            placeholder="XXXXXX"
                            aria-describedby="code-help"
                            required
                        >
                        <span id="code-help" class="cr-help">
                            Ask the <?= $isRental ? 'renter' : 'buyer' ?> for their 6-character code at the campus meeting point. For security, the code is never shown on this screen.
                        </span>
                    </div>

                    <div class="cr-form-actions">
                        <button type="submit" class="cr-btn cr-btn-teal" style="width: 100%;">
                            Verify handover code
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>

<div style="margin-top: 20px;">
    <a href="<?= e(url('handover.php')) ?>" class="cr-btn cr-btn-secondary">Back to all handovers</a>
</div>
