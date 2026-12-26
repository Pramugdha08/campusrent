<?php
/**
 * Add / Edit Item Form View (M3 Item Listing & Management)
 *
 * Uses separate rent_price_per_day and buy_price fields per the agreed
 * CampusRent Detailed Component Design (TBD-03).
 */
/** @var string $mode 'create' | 'edit' */
/** @var ?CampusRent\Models\Item $item */
/** @var CampusRent\Models\Category[] $categories */
/** @var list<string> $conditions */
/** @var int $maxImageBytes */
/** @var array<string, mixed> $old */
/** @var array<string, string> $errors */
/** @var ?string $formError */

$isEdit = $mode === 'edit' && $item !== null;
$formAction = $isEdit
    ? url('marketplace.php?action=edit&id=' . (int) $item->getId())
    : url('marketplace.php?action=create');
$selectedListingType = (string) ($old['listing_type'] ?? 'Rent');
$selectedCategoryId = (string) ($old['category_id'] ?? '');
$selectedCondition = (string) ($old['item_condition'] ?? '');
$existingImagePath = $isEdit ? $item->getImagePath() : null;
$maxMb = round($maxImageBytes / (1024 * 1024), 1);
?>
<div class="cr-breadcrumb">
    <a href="<?= e(url($isEdit ? 'marketplace.php?action=my_listings' : 'marketplace.php')) ?>">
        <?= $isEdit ? 'My Listings' : 'Marketplace' ?>
    </a>
    &rsaquo; <?= $isEdit ? 'Edit item' : 'Add item' ?>
</div>

<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title"><?= $isEdit ? 'Edit Listing' : 'Add an Item' ?></h1>
        <p class="cr-page-subtitle">
            <?= $isEdit
                ? 'Update your item details, pricing, or photo while it is available.'
                : 'List a campus item for rent, sale, or both. New listings start with status Available.' ?>
        </p>
    </div>
</div>

<?php if (!empty($formError)): ?>
    <div class="cr-alert cr-alert-error" role="alert"><?= e($formError) ?></div>
<?php endif; ?>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Item details</h2>
        <span class="cr-help">Prices are in CampusRent coins (whole numbers).</span>
    </div>
    <div class="cr-card-body">
        <form
            method="post"
            action="<?= e($formAction) ?>"
            enctype="multipart/form-data"
            id="mp-item-form"
            novalidate
        >
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="item_id" value="<?= (int) $item->getId() ?>">
            <?php endif; ?>

            <div class="cr-form-grid">
                <div class="cr-form-group cr-form-group--full">
                    <label for="item-name" class="cr-label">Item name <span class="cr-req" aria-hidden="true">*</span></label>
                    <input
                        type="text"
                        id="item-name"
                        name="name"
                        class="cr-input <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                        maxlength="120"
                        placeholder="e.g., Casio fx-991EX Scientific Calculator"
                        value="<?= e($old['name'] ?? '') ?>"
                        required
                    >
                    <?php if (isset($errors['name'])): ?>
                        <span class="cr-field-error"><?= e($errors['name']) ?></span>
                    <?php else: ?>
                        <span class="cr-help">Use a clear title students would search for (3–120 characters).</span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group">
                    <label for="item-category" class="cr-label">Category <span class="cr-req" aria-hidden="true">*</span></label>
                    <select
                        id="item-category"
                        name="category_id"
                        class="cr-select <?= isset($errors['category_id']) ? 'is-invalid' : '' ?>"
                        required
                    >
                        <option value="">Select a category…</option>
                        <?php foreach ($categories as $category): ?>
                            <option
                                value="<?= (int) $category->getId() ?>"
                                <?= $selectedCategoryId === (string) $category->getId() ? 'selected' : '' ?>
                            >
                                <?= e($category->getName()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['category_id'])): ?>
                        <span class="cr-field-error"><?= e($errors['category_id']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group">
                    <label for="item-condition" class="cr-label">Item condition <span class="cr-req" aria-hidden="true">*</span></label>
                    <select
                        id="item-condition"
                        name="item_condition"
                        class="cr-select <?= isset($errors['item_condition']) ? 'is-invalid' : '' ?>"
                        required
                    >
                        <option value="">Select condition…</option>
                        <?php foreach ($conditions as $condition): ?>
                            <option
                                value="<?= e($condition) ?>"
                                <?= $selectedCondition === $condition ? 'selected' : '' ?>
                            >
                                <?= e($condition) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['item_condition'])): ?>
                        <span class="cr-field-error"><?= e($errors['item_condition']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group cr-form-group--full">
                    <label for="item-description" class="cr-label">Description <span class="cr-req" aria-hidden="true">*</span></label>
                    <textarea
                        id="item-description"
                        name="description"
                        rows="4"
                        maxlength="2000"
                        class="cr-input cr-textarea <?= isset($errors['description']) ? 'is-invalid' : '' ?>"
                        placeholder="Describe edition/model, included accessories, condition notes, or preferred campus meetup times."
                        required
                    ><?= e($old['description'] ?? '') ?></textarea>
                    <?php if (isset($errors['description'])): ?>
                        <span class="cr-field-error"><?= e($errors['description']) ?></span>
                    <?php else: ?>
                        <span class="cr-help">Minimum 10 characters. Do not include passwords or private phone numbers.</span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group cr-form-group--full">
                    <label for="listing-type" class="cr-label">Listing type <span class="cr-req" aria-hidden="true">*</span></label>
                    <select
                        id="listing-type"
                        name="listing_type"
                        class="cr-select <?= isset($errors['listing_type']) ? 'is-invalid' : '' ?>"
                        required
                    >
                        <option value="Rent" <?= $selectedListingType === 'Rent' ? 'selected' : '' ?>>Rent only</option>
                        <option value="Buy" <?= $selectedListingType === 'Buy' ? 'selected' : '' ?>>Buy only</option>
                        <option value="Both" <?= $selectedListingType === 'Both' ? 'selected' : '' ?>>Both (Rent &amp; Buy)</option>
                    </select>
                    <?php if (isset($errors['listing_type'])): ?>
                        <span class="cr-field-error"><?= e($errors['listing_type']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group" id="rent-price-group">
                    <label for="rent-price" class="cr-label">Rent price per day (coins) <span class="cr-req" aria-hidden="true">*</span></label>
                    <input
                        type="number"
                        id="rent-price"
                        name="rent_price_per_day"
                        class="cr-input <?= isset($errors['rent_price_per_day']) ? 'is-invalid' : '' ?>"
                        min="1"
                        max="100000"
                        step="1"
                        inputmode="numeric"
                        placeholder="e.g., 25"
                        value="<?= e($old['rent_price_per_day'] ?? '') ?>"
                    >
                    <?php if (isset($errors['rent_price_per_day'])): ?>
                        <span class="cr-field-error"><?= e($errors['rent_price_per_day']) ?></span>
                    <?php else: ?>
                        <span class="cr-help">Charged per day when rented.</span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group" id="buy-price-group">
                    <label for="buy-price" class="cr-label">Buy price (coins) <span class="cr-req" aria-hidden="true">*</span></label>
                    <input
                        type="number"
                        id="buy-price"
                        name="buy_price"
                        class="cr-input <?= isset($errors['buy_price']) ? 'is-invalid' : '' ?>"
                        min="1"
                        max="100000"
                        step="1"
                        inputmode="numeric"
                        placeholder="e.g., 180"
                        value="<?= e($old['buy_price'] ?? '') ?>"
                    >
                    <?php if (isset($errors['buy_price'])): ?>
                        <span class="cr-field-error"><?= e($errors['buy_price']) ?></span>
                    <?php else: ?>
                        <span class="cr-help">One-time price for permanent purchase.</span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group cr-form-group--full">
                    <label for="item-image" class="cr-label">Item image</label>
                    <input
                        type="file"
                        id="item-image"
                        name="image"
                        class="cr-input cr-file-input <?= isset($errors['image']) ? 'is-invalid' : '' ?>"
                        accept="image/jpeg,image/png,image/webp"
                        data-max-bytes="<?= $maxImageBytes ?>"
                    >
                    <span id="item-image-client-error" class="cr-field-error" hidden></span>
                    <?php if (isset($errors['image'])): ?>
                        <span class="cr-field-error"><?= e($errors['image']) ?></span>
                    <?php else: ?>
                        <span class="cr-help">Optional. JPG, PNG, or WebP up to <?= e((string) $maxMb) ?> MB.</span>
                    <?php endif; ?>

                    <div
                        id="item-image-preview-wrap"
                        class="cr-image-preview-wrap"
                        <?= ($existingImagePath !== null && $existingImagePath !== '') ? '' : 'hidden' ?>
                    >
                        <img
                            id="item-image-preview"
                            src="<?= ($existingImagePath !== null && $existingImagePath !== '') ? e(url($existingImagePath)) : '' ?>"
                            alt="Item image preview"
                            class="cr-image-preview"
                        >
                        <?php if ($existingImagePath !== null && $existingImagePath !== ''): ?>
                            <label class="cr-checkbox-label">
                                <input type="checkbox" name="remove_image" value="1" id="remove-existing-image">
                                Remove current image
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="cr-form-actions">
                <button type="submit" class="cr-btn cr-btn-teal">
                    <?= $isEdit ? 'Save changes' : 'Publish listing' ?>
                </button>
                <a href="<?= e(url($isEdit ? 'marketplace.php?action=my_listings' : 'marketplace.php')) ?>" class="cr-btn cr-btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</section>
