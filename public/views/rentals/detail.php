<?php
/**
 * Rental Detail View (M5 Rental Module)
 *
 * Security rule:
 *   - Handover 6-character code is shown ONLY when $canViewCode is true (renter only).
 *   - Two-step return: renter marks returned first, owner separately confirms return.
 */
/** @var CampusRent\Models\RentalRequest $request */
/** @var ?CampusRent\Models\Rental $rental */
/** @var ?CampusRent\Models\Handover $handover */
/** @var ?CampusRent\Models\Item $item */
/** @var bool $isRenter */
/** @var bool $isOwner */
/** @var bool $canViewCode */
/** @var bool $returnPending */
/** @var ?string $verifyError */
/** @var array<string, string> $formErrors */

$formErrors = is_array($formErrors ?? null) ? $formErrors : [];
$requestId = (int) $request->getId();
$status = $request->getStatus()->value;
$itemTitle = $item !== null ? $item->getName() : ('Item #' . $request->getItemId());
$today = date('Y-m-d');

$badgeClass = match ($status) {
    'Rented', 'Returned' => 'cr-badge-credit',
    'Requested', 'Accepted', 'AwaitingHandover' => 'cr-badge-pending',
    'Rejected', 'Cancelled' => 'cr-badge-debit',
    default => 'cr-badge-neutral',
};

$canCancel = ($isRenter && in_array($status, ['Requested', 'Accepted', 'AwaitingHandover'], true))
    || ($isOwner && in_array($status, ['Accepted', 'AwaitingHandover'], true));
?>
<div class="cr-breadcrumb">
    <a href="<?= e(url('rentals.php')) ?>">Rentals</a> &rsaquo; Rental #<?= $requestId ?>
</div>

<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title"><?= e($itemTitle) ?></h1>
        <p class="cr-page-subtitle">
            <span class="cr-mono">Rental #<?= $requestId ?></span> ·
            Your role: <strong><?= $isOwner ? 'Owner' : 'Renter' ?></strong>
        </p>
    </div>
    <div>
        <span class="cr-badge <?= e($badgeClass) ?>">
            <?= e($returnPending ? 'Return pending confirmation' : $status) ?>
        </span>
    </div>
</div>

<?php if (!empty($verifyError)): ?>
    <div class="cr-alert cr-alert-error" role="alert"><?= e($verifyError) ?></div>
<?php endif; ?>

<div class="cr-detail-grid">
    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">Rental details</h2>
        </div>
        <div class="cr-card-body">
            <dl class="cr-dl">
                <dt>Request ID</dt>
                <dd class="cr-mono">Rental #<?= $requestId ?></dd>

                <dt>Item</dt>
                <dd><?= e($itemTitle) ?> <span class="cr-cell-secondary">(Item #<?= (int) $request->getItemId() ?>)</span></dd>

                <dt>Renter</dt>
                <dd>Student #<?= (int) $request->getRenterId() ?></dd>

                <dt>Owner</dt>
                <dd>Student #<?= (int) $request->getOwnerId() ?></dd>

                <dt>Start date</dt>
                <dd><?= e(date('l, d M Y', strtotime($request->getStartDate()))) ?></dd>

                <dt>Return date</dt>
                <dd><?= e(date('l, d M Y', strtotime($request->getReturnDate()))) ?></dd>

                <dt>Duration</dt>
                <dd><?= (int) $request->getDays() ?> <?= (int) $request->getDays() === 1 ? 'day' : 'days' ?></dd>

                <dt>Total cost</dt>
                <dd><?= number_format($request->getCost()) ?> coins</dd>

                <dt>Status</dt>
                <dd><?= e($status) ?></dd>

                <?php if ($rental !== null && $rental->getHandedOverAt() !== null): ?>
                    <dt>Handed over</dt>
                    <dd><?= e(date('d M Y, h:i A', strtotime($rental->getHandedOverAt()))) ?></dd>
                <?php endif; ?>

                <?php if ($rental !== null && $rental->getReturnedAt() !== null): ?>
                    <dt>Return marked</dt>
                    <dd><?= e(date('d M Y, h:i A', strtotime($rental->getReturnedAt()))) ?></dd>
                <?php endif; ?>

                <?php if ($rental !== null): ?>
                    <dt>Return confirmed</dt>
                    <dd><?= $rental->isReturned() ? 'Yes' : 'No' ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </section>

    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">
                <?php if ($status === 'Requested'): ?>
                    <?= $isOwner ? 'Respond to request' : 'Awaiting owner response' ?>
                <?php elseif ($status === 'Accepted'): ?>
                    Schedule campus handover
                <?php elseif ($status === 'AwaitingHandover'): ?>
                    <?= $canViewCode ? 'Your handover code' : 'Verify handover code' ?>
                <?php elseif ($status === 'Rented'): ?>
                    Return workflow
                <?php else: ?>
                    Rental summary
                <?php endif; ?>
            </h2>
        </div>
        <div class="cr-card-body">
            <?php if ($status === 'Requested' && $isOwner): ?>
                <form method="post" action="<?= e(url('rentals.php?action=accept')) ?>" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="request_id" value="<?= $requestId ?>">

                    <p style="margin: 0 0 14px; font-size: 0.875rem; color: var(--cr-text-muted);">
                        Accepting places <strong><?= number_format($request->getCost()) ?> coins</strong> on hold and reserves this item. Optionally provide <strong>all three</strong> handover details now, or leave them all blank to schedule later.
                    </p>

                    <div class="cr-form-group" style="margin-bottom: 12px;">
                        <label for="accept-location" class="cr-label">Campus meeting location (optional)</label>
                        <input
                            type="text"
                            id="accept-location"
                            name="location"
                            maxlength="120"
                            class="cr-input <?= isset($formErrors['location']) ? 'is-invalid' : '' ?>"
                            placeholder="e.g., Central Library Entrance"
                        >
                        <?php if (isset($formErrors['location'])): ?>
                            <span class="cr-field-error"><?= e($formErrors['location']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cr-form-grid">
                        <div class="cr-form-group">
                            <label for="accept-date" class="cr-label">Handover date (optional)</label>
                            <input
                                type="date"
                                id="accept-date"
                                name="handover_date"
                                min="<?= e($today) ?>"
                                class="cr-input <?= isset($formErrors['handover_date']) ? 'is-invalid' : '' ?>"
                            >
                            <?php if (isset($formErrors['handover_date'])): ?>
                                <span class="cr-field-error"><?= e($formErrors['handover_date']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="cr-form-group">
                            <label for="accept-time" class="cr-label">Handover time (optional)</label>
                            <input
                                type="time"
                                id="accept-time"
                                name="handover_time"
                                class="cr-input <?= isset($formErrors['handover_time']) ? 'is-invalid' : '' ?>"
                            >
                            <?php if (isset($formErrors['handover_time'])): ?>
                                <span class="cr-field-error"><?= e($formErrors['handover_time']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="cr-form-actions">
                        <button type="submit" class="cr-btn cr-btn-teal">Accept request</button>
                    </div>
                </form>

                <form method="post" action="<?= e(url('rentals.php?action=reject')) ?>" style="margin-top: 12px;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="request_id" value="<?= $requestId ?>">
                    <button type="submit" class="cr-btn cr-btn-secondary">Reject request</button>
                </form>

            <?php elseif ($status === 'Requested' && $isRenter): ?>
                <div class="cr-alert cr-alert-info">
                    Your request is waiting for the item owner to accept or reject it. No coins have been deducted yet.
                </div>

            <?php elseif ($status === 'Accepted'): ?>
                <form method="post" action="<?= e(url('rentals.php?action=schedule_handover')) ?>" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="request_id" value="<?= $requestId ?>">

                    <p style="margin: 0 0 14px; font-size: 0.875rem; color: var(--cr-text-muted);">
                        Coins are held safely in escrow. Either the renter or owner can schedule the campus meeting spot below.
                    </p>

                    <div class="cr-form-group" style="margin-bottom: 12px;">
                        <label for="sched-location" class="cr-label">Campus meeting location</label>
                        <input
                            type="text"
                            id="sched-location"
                            name="location"
                            maxlength="120"
                            class="cr-input <?= isset($formErrors['location']) ? 'is-invalid' : '' ?>"
                            placeholder="e.g., Main Canteen Courtyard"
                            required
                        >
                        <?php if (isset($formErrors['location'])): ?>
                            <span class="cr-field-error"><?= e($formErrors['location']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cr-form-grid">
                        <div class="cr-form-group">
                            <label for="sched-date" class="cr-label">Handover date</label>
                            <input
                                type="date"
                                id="sched-date"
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
                            <label for="sched-time" class="cr-label">Handover time</label>
                            <input
                                type="time"
                                id="sched-time"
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
                            <li>Meet the owner at <strong><?= e($handover->getLocation()) ?></strong>.</li>
                            <li>Inspect the item before sharing this code.</li>
                            <li>The owner enters it to activate the rental.</li>
                        </ol>
                    <?php elseif ($isOwner): ?>
                        <form method="post" action="<?= e(url('rentals.php?action=confirm_handover')) ?>" autocomplete="off">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="request_id" value="<?= $requestId ?>">

                            <div class="cr-form-group">
                                <label for="handover-code-input" class="cr-label">Enter code from renter</label>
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
                                <span class="cr-help">For security, the handover code is shown only to the renter.</span>
                            </div>

                            <div class="cr-form-actions">
                                <button type="submit" class="cr-btn cr-btn-teal" style="width: 100%;">Verify handover code</button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>

            <?php elseif ($status === 'Rented'): ?>
                <?php if ($isRenter && !$returnPending): ?>
                    <p style="margin: 0 0 14px; font-size: 0.875rem; color: var(--cr-text-muted);">
                        Once you have handed the item back to the owner, mark it as returned below. The owner will separately confirm receipt to complete the rental and release the held coins.
                    </p>
                    <form method="post" action="<?= e(url('rentals.php?action=mark_returned')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="request_id" value="<?= $requestId ?>">
                        <button type="submit" class="cr-btn cr-btn-teal">Mark item as returned</button>
                    </form>
                <?php elseif ($isRenter && $returnPending): ?>
                    <div class="cr-alert cr-alert-info">
                        You marked this item as returned on
                        <strong><?= e(date('d M Y, h:i A', strtotime((string) $rental->getReturnedAt()))) ?></strong>.
                        Waiting for the owner to confirm receipt.
                    </div>
                <?php elseif ($isOwner && !$returnPending): ?>
                    <div class="cr-alert cr-alert-info">
                        This rental is currently active. Once the renter marks the item as returned, the button to confirm receipt and release held coins will appear here.
                    </div>
                <?php elseif ($isOwner && $returnPending): ?>
                    <div class="cr-alert cr-alert-success">
                        The renter marked this item as returned on
                        <strong><?= e(date('d M Y, h:i A', strtotime((string) $rental->getReturnedAt()))) ?></strong>.
                    </div>
                    <p style="margin: 0 0 14px; font-size: 0.875rem; color: var(--cr-text-muted);">
                        Confirm only after physically inspecting the item. Confirming releases <strong><?= number_format($request->getCost()) ?> coins</strong> to your balance and makes the item available again.
                    </p>
                    <form method="post" action="<?= e(url('rentals.php?action=confirm_return')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="request_id" value="<?= $requestId ?>">
                        <button type="submit" class="cr-btn cr-btn-teal">Confirm return &amp; release coins</button>
                    </form>
                <?php endif; ?>

            <?php elseif ($status === 'Returned'): ?>
                <div class="cr-alert cr-alert-success">
                    This rental is complete. Return was confirmed and held coins have been released to the owner.
                </div>

            <?php elseif ($status === 'Rejected'): ?>
                <div class="cr-alert cr-alert-error">
                    This rental request was rejected by the owner. No coins were charged.
                </div>

            <?php elseif ($status === 'Cancelled'): ?>
                <div class="cr-alert cr-alert-error">
                    This rental request has been cancelled. If coins were on hold, they were refunded to the renter.
                </div>
            <?php endif; ?>

            <?php if ($canCancel): ?>
                <div style="margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--cr-border);">
                    <form method="post" action="<?= e(url('rentals.php?action=cancel')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="request_id" value="<?= $requestId ?>">
                        <button type="submit" class="cr-btn cr-btn-secondary cr-btn-sm">
                            <?= in_array($status, ['Accepted', 'AwaitingHandover'], true) ? 'Cancel rental & refund coins' : 'Cancel request' ?>
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php if ($handover !== null && in_array($status, ['Rented', 'Returned'], true)): ?>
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
    <a href="<?= e(url('rentals.php')) ?>" class="cr-btn cr-btn-secondary">Back to rentals</a>
</div>
