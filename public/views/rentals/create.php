<?php
/**
 * Create Rental Request Form (M5 Rental Module)
 */
/** @var array<string, mixed> $old */
/** @var array<string, string> $errors */
/** @var ?string $formError */
$itemIdValue = isset($old['item_id']) && (int) $old['item_id'] > 0 ? (string) (int) $old['item_id'] : '';
$today = date('Y-m-d');
?>
<div class="cr-breadcrumb">
    <a href="<?= e(url('rentals.php')) ?>">Rentals</a> &rsaquo; New rental request
</div>

<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">Request a Rental</h1>
        <p class="cr-page-subtitle">Choose an item and your rental dates. Coins are checked now and held only after the owner accepts.</p>
    </div>
</div>

<?php if (!empty($formError)): ?>
    <div class="cr-alert cr-alert-error" role="alert"><?= e($formError) ?></div>
<?php endif; ?>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Rental request details</h2>
    </div>
    <div class="cr-card-body">
        <form method="post" action="<?= e(url('rentals.php?action=create')) ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="cr-form-grid">
                <div class="cr-form-group cr-form-group--full">
                    <label for="rental-item-id" class="cr-label">Item ID</label>
                    <input
                        type="number"
                        id="rental-item-id"
                        name="item_id"
                        min="1"
                        step="1"
                        class="cr-input <?= isset($errors['item_id']) ? 'is-invalid' : '' ?>"
                        placeholder="Enter the item ID"
                        value="<?= e($itemIdValue) ?>"
                        required
                    >
                    <?php if (isset($errors['item_id'])): ?>
                        <span class="cr-field-error"><?= e($errors['item_id']) ?></span>
                    <?php else: ?>
                        <span class="cr-help">The item must be available and listed for rent. You cannot rent your own item.</span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group">
                    <label for="rental-start-date" class="cr-label">Start date</label>
                    <input
                        type="date"
                        id="rental-start-date"
                        name="start_date"
                        min="<?= e($today) ?>"
                        class="cr-input <?= isset($errors['start_date']) ? 'is-invalid' : '' ?>"
                        value="<?= e((string) ($old['start_date'] ?? $today)) ?>"
                        required
                    >
                    <?php if (isset($errors['start_date'])): ?>
                        <span class="cr-field-error"><?= e($errors['start_date']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group">
                    <label for="rental-return-date" class="cr-label">Return date</label>
                    <input
                        type="date"
                        id="rental-return-date"
                        name="return_date"
                        min="<?= e($today) ?>"
                        class="cr-input <?= isset($errors['return_date']) ? 'is-invalid' : '' ?>"
                        value="<?= e((string) ($old['return_date'] ?? $today)) ?>"
                        required
                    >
                    <?php if (isset($errors['return_date'])): ?>
                        <span class="cr-field-error"><?= e($errors['return_date']) ?></span>
                    <?php else: ?>
                        <span class="cr-help">Dates are counted inclusively (same-day rental counts as 1 day).</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="cr-form-actions">
                <button type="submit" class="cr-btn cr-btn-teal">Submit rental request</button>
                <a href="<?= e(url('rentals.php')) ?>" class="cr-btn cr-btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</section>
