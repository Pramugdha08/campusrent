<?php
/**
 * Schedule Campus Handover Form (M8 Handover Management)
 * Collects related Rental/Purchase, campus meeting location, date, and time.
 */
/** @var array<int, array<string, mixed>> $eligible */
/** @var array<string, string> $old */
/** @var array<string, string> $errors */
/** @var ?string $formError */
$selectedRef = $old['ref_key'] ?? '';
?>
<div class="cr-breadcrumb">
    <a href="<?= e(url('handover.php')) ?>">Campus Handovers</a> &rsaquo; Schedule handover
</div>

<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">Schedule Campus Handover</h1>
        <p class="cr-page-subtitle">Choose a meeting spot, date, and time on campus to generate a unique 6-character exchange code.</p>
    </div>
</div>

<?php if (!empty($formError)): ?>
    <div class="cr-alert cr-alert-error" role="alert"><?= e($formError) ?></div>
<?php endif; ?>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Meeting details</h2>
    </div>
    <div class="cr-card-body">
        <?php if ($eligible === []): ?>
            <div class="cr-empty">
                <h3 class="cr-empty-title">No transactions awaiting handover</h3>
                <p class="cr-empty-text">
                    Accepted rental requests and confirmed purchases that do not yet have a campus handover scheduled will appear here.
                </p>
                <a href="<?= e(url('handover.php')) ?>" class="cr-btn cr-btn-secondary">Back to handovers</a>
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(url('handover.php?action=create')) ?>" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="cr-form-grid">
                    <div class="cr-form-group cr-form-group--full">
                        <label for="ref-key" class="cr-label">Rental or purchase transaction</label>
                        <select
                            id="ref-key"
                            name="ref_key"
                            class="cr-select <?= isset($errors['ref_id']) ? 'is-invalid' : '' ?>"
                            required
                        >
                            <option value="">Select a transaction…</option>
                            <?php foreach ($eligible as $txn): ?>
                                <?php
                                $value = $txn['ref_type'] . ':' . (int) $txn['ref_id'];
                                $label = sprintf(
                                    '%s #%d — %s (%s · %d coins)',
                                    $txn['ref_type'],
                                    (int) $txn['ref_id'],
                                    $txn['item_name'],
                                    $txn['my_role'],
                                    (int) $txn['amount']
                                );
                                ?>
                                <option value="<?= e($value) ?>" <?= $selectedRef === $value ? 'selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['ref_id'])): ?>
                            <span class="cr-field-error"><?= e($errors['ref_id']) ?></span>
                        <?php else: ?>
                            <span class="cr-help">Only your active accepted rentals and confirmed purchases are listed.</span>
                        <?php endif; ?>
                    </div>

                    <div class="cr-form-group cr-form-group--full">
                        <label for="handover-location" class="cr-label">Campus meeting location</label>
                        <input
                            type="text"
                            id="handover-location"
                            name="location"
                            class="cr-input <?= isset($errors['location']) ? 'is-invalid' : '' ?>"
                            maxlength="120"
                            placeholder="e.g., Central Library Entrance, Main Canteen Courtyard, Admin Block Reception"
                            value="<?= e($old['location'] ?? '') ?>"
                            required
                        >
                        <?php if (isset($errors['location'])): ?>
                            <span class="cr-field-error"><?= e($errors['location']) ?></span>
                        <?php else: ?>
                            <span class="cr-help">Pick a well-known public spot inside the college campus.</span>
                        <?php endif; ?>
                    </div>

                    <div class="cr-form-group">
                        <label for="handover-date" class="cr-label">Handover date</label>
                        <input
                            type="date"
                            id="handover-date"
                            name="handover_date"
                            class="cr-input <?= isset($errors['date']) ? 'is-invalid' : '' ?>"
                            min="<?= e(date('Y-m-d')) ?>"
                            value="<?= e($old['handover_date'] ?? date('Y-m-d')) ?>"
                            required
                        >
                        <?php if (isset($errors['date'])): ?>
                            <span class="cr-field-error"><?= e($errors['date']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cr-form-group">
                        <label for="handover-time" class="cr-label">Handover time</label>
                        <input
                            type="time"
                            id="handover-time"
                            name="handover_time"
                            class="cr-input <?= isset($errors['time']) ? 'is-invalid' : '' ?>"
                            value="<?= e($old['handover_time'] ?? '13:30') ?>"
                            required
                        >
                        <?php if (isset($errors['time'])): ?>
                            <span class="cr-field-error"><?= e($errors['time']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cr-form-actions">
                    <button type="submit" class="cr-btn cr-btn-teal">Save handover &amp; generate code</button>
                    <a href="<?= e(url('handover.php')) ?>" class="cr-btn cr-btn-secondary">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>
