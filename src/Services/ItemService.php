<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\ListingType;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\ImageUploadException;
use CampusRent\Exceptions\ItemLockedException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Category;
use CampusRent\Models\Item;
use CampusRent\Repositories\CategoryRepository;
use CampusRent\Repositories\ItemRepository;
use finfo;
use PDOException;
use Throwable;

/**
 * ItemService — Member 2 (M3 Item Listing & Management).
 *
 * Responsibilities:
 *   - Create, update, and delete student item listings
 *   - Enforce field, numeric price, category, condition, and image validation
 *   - Store and clean up uploaded item images safely
 *   - Enforce owner-only edit/delete and lock protection during active rentals
 *     or pending purchases
 *   - Expose clean status transition & availability helpers for Member 3
 *     (RentalService / PurchaseService)
 */
class ItemService
{
    /** @var array<string, string> */
    private const ALLOWED_IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private Database $db;
    private ItemRepository $itemRepository;
    private CategoryRepository $categoryRepository;

    /** @var list<string> */
    private array $allowedConditions;
    private int $maxImageBytes;
    private int $maxPrice;
    private string $uploadRelativeDir;
    private string $uploadAbsoluteDir;

    public function __construct(
        ?Database $db = null,
        ?ItemRepository $itemRepository = null,
        ?CategoryRepository $categoryRepository = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->itemRepository = $itemRepository ?? new ItemRepository($this->db);
        $this->categoryRepository = $categoryRepository ?? new CategoryRepository($this->db);

        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $this->allowedConditions = array_values(
            $config['marketplace_conditions'] ?? ['New', 'Like New', 'Good', 'Fair']
        );
        $this->maxImageBytes = (int) ($config['marketplace_image_max_bytes'] ?? (2 * 1024 * 1024));
        $this->maxPrice = (int) ($config['marketplace_max_price'] ?? 100000);
        $this->uploadRelativeDir = trim(str_replace('\\', '/', (string) ($config['marketplace_upload_dir'] ?? 'uploads/items')), '/');
        $this->uploadAbsoluteDir = dirname(__DIR__, 2) . '/public/' . $this->uploadRelativeDir;
    }

    /**
     * Creates a new marketplace listing owned by the logged-in student.
     * Initial item status is always set to Available.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $imageFile Entry from $_FILES['image']
     */
    public function createItem(int $ownerId, array $data, ?array $imageFile = null): Item
    {
        if ($ownerId <= 0) {
            throw new ValidationException('A valid student account is required to list an item.');
        }

        $validated = $this->validateItemInput($data);
        $newImagePath = null;

        if ($this->hasUploadedFile($imageFile)) {
            $newImagePath = $this->storeUploadedImage($imageFile);
        }

        $item = new Item(
            id: null,
            ownerId: $ownerId,
            categoryId: $validated['category_id'],
            name: $validated['name'],
            description: $validated['description'],
            imagePath: $newImagePath,
            condition: $validated['item_condition'],
            rentPricePerDay: $validated['rent_price_per_day'],
            buyPrice: $validated['buy_price'],
            listingType: $validated['listing_type'],
            status: ItemStatus::Available
        );

        try {
            return $this->db->transaction(fn (): Item => $this->itemRepository->save($item));
        } catch (Throwable $e) {
            // Avoid leaving orphaned uploaded images when DB insert fails.
            if ($newImagePath !== null) {
                $this->deleteStoredImage($newImagePath);
            }
            if ($e instanceof PDOException) {
                error_log('[CampusRent ItemService] createItem DB error: ' . $e->getMessage());
                throw new DataAccessException('Unable to create listing right now. Please try again.', 0, $e);
            }
            throw $e;
        }
    }

    /**
     * Updates an existing listing owned by the actor when not locked.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $imageFile Entry from $_FILES['image']
     */
    public function updateItem(
        int $itemId,
        int $actorId,
        array $data,
        ?array $imageFile = null,
        bool $removeImage = false
    ): Item {
        $existing = $this->getItemById($itemId);

        if (!$this->isOwnedBy($existing, $actorId)) {
            throw new NotOwnerException('You can only edit your own listings.');
        }

        if ($this->isLocked($existing)) {
            throw new ItemLockedException(
                'This item cannot be edited while it is reserved, rented, sold, or has an active rental or pending purchase.'
            );
        }

        $validated = $this->validateItemInput($data);
        $oldImagePath = $existing->getImagePath();
        $imagePath = $removeImage ? null : $oldImagePath;
        $newImagePath = null;

        if ($this->hasUploadedFile($imageFile)) {
            $newImagePath = $this->storeUploadedImage($imageFile);
            $imagePath = $newImagePath;
        }

        $updated = new Item(
            id: $existing->getId(),
            ownerId: $existing->getOwnerId(),
            categoryId: $validated['category_id'],
            name: $validated['name'],
            description: $validated['description'],
            imagePath: $imagePath,
            condition: $validated['item_condition'],
            rentPricePerDay: $validated['rent_price_per_day'],
            buyPrice: $validated['buy_price'],
            listingType: $validated['listing_type'],
            status: $existing->getStatus()
        );

        try {
            $saved = $this->db->transaction(fn (): Item => $this->itemRepository->save($updated));
        } catch (Throwable $e) {
            if ($newImagePath !== null) {
                $this->deleteStoredImage($newImagePath);
            }
            if ($e instanceof PDOException) {
                error_log('[CampusRent ItemService] updateItem DB error: ' . $e->getMessage());
                throw new DataAccessException('Unable to update listing right now. Please try again.', 0, $e);
            }
            throw $e;
        }

        // Remove superseded or cleared image only after DB commit succeeds.
        if ($oldImagePath !== null && $oldImagePath !== $imagePath) {
            $this->deleteStoredImage($oldImagePath);
        }

        return $saved;
    }

    /**
     * Deletes an item owned by the actor when not locked or referenced by transactions.
     */
    public function deleteItem(int $itemId, int $actorId): void
    {
        $existing = $this->getItemById($itemId);

        if (!$this->isOwnedBy($existing, $actorId)) {
            throw new NotOwnerException('You can only delete your own listings.');
        }

        if ($this->isLocked($existing)) {
            throw new ItemLockedException(
                'This item cannot be deleted while it is reserved, rented, sold, or has an active rental or pending purchase.'
            );
        }

        $oldImagePath = $existing->getImagePath();

        try {
            $this->db->transaction(function () use ($itemId): void {
                $this->itemRepository->delete($itemId);
            });
        } catch (PDOException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            if ($sqlState === '23000') {
                throw new ItemLockedException(
                    'This item has past rental or purchase records and cannot be permanently deleted.',
                    0,
                    $e
                );
            }
            error_log('[CampusRent ItemService] deleteItem DB error: ' . $e->getMessage());
            throw new DataAccessException('Unable to delete listing right now. Please try again.', 0, $e);
        }

        if ($oldImagePath !== null) {
            $this->deleteStoredImage($oldImagePath);
        }
    }

    public function getItemById(int $itemId): Item
    {
        if ($itemId <= 0) {
            throw new NotFoundException('Item not found.');
        }

        $item = $this->itemRepository->findById($itemId);
        if ($item === null) {
            throw new NotFoundException('Item not found.');
        }

        return $item;
    }

    /**
     * Returns all listings owned by the student with category name and lock metadata.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMyListings(int $ownerId): array
    {
        $rows = $this->itemRepository->findByOwnerWithMeta($ownerId);

        foreach ($rows as &$row) {
            $activeRentals = (int) ($row['active_rental_count'] ?? 0);
            $pendingPurchases = (int) ($row['pending_purchase_count'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $isLocked = $status !== ItemStatus::Available->value || $activeRentals > 0 || $pendingPurchases > 0;

            $row['is_locked'] = $isLocked;
            $row['lock_reason'] = $this->buildLockReason($status, $activeRentals, $pendingPurchases);
        }
        unset($row);

        return $rows;
    }

    public function isOwnedBy(Item|int $item, int $studentId): bool
    {
        $model = $item instanceof Item ? $item : $this->getItemById($item);
        return $model->isOwnedBy($studentId);
    }

    /**
     * Returns true when an item cannot be edited/deleted:
     * either its status is not Available, or it has an active rental request/rental
     * or pending purchase record.
     */
    public function isLocked(Item|int $item): bool
    {
        $model = $item instanceof Item ? $item : $this->getItemById($item);
        if ($model->isLocked()) {
            return true;
        }

        $id = $model->getId();
        return $id !== null && $this->itemRepository->hasActiveRentalOrPendingPurchase($id);
    }

    /**
     * Integration method for Member 3 (RentalService / PurchaseService).
     * Confirms whether an item is currently Available and has no blocking transaction.
     */
    public function checkAvailability(int $itemId): bool
    {
        $item = $this->getItemById($itemId);
        return $item->isAvailable() && !$this->itemRepository->hasActiveRentalOrPendingPurchase($itemId);
    }

    /**
     * Integration method for Member 3 (RentalService / PurchaseService).
     * Validates and persists an approved ItemStatus transition inside a transaction.
     */
    public function setStatus(int $itemId, ItemStatus|string $newStatus): Item
    {
        $target = $newStatus instanceof ItemStatus
            ? $newStatus
            : ItemStatus::tryFrom(trim($newStatus));

        if ($target === null) {
            throw new ValidationException('Invalid item status provided.');
        }

        return $this->db->transaction(function () use ($itemId, $target): Item {
            $item = $this->getItemById($itemId);
            // Enforces approved transition graph (Available -> Reserved -> Rented/Sold/Available, etc.)
            $item->changeStatus($target);
            $this->itemRepository->updateStatus($itemId, $target);
            return $this->getItemById($itemId);
        });
    }

    /**
     * @return Category[]
     */
    public function getCategories(): array
    {
        return $this->categoryRepository->findAll();
    }

    /**
     * @return list<string>
     */
    public function getAllowedConditions(): array
    {
        return $this->allowedConditions;
    }

    public function getMaxImageSizeBytes(): int
    {
        return $this->maxImageBytes;
    }

    /**
     * Validates raw form input and returns normalized values.
     *
     * @param array<string, mixed> $data
     * @return array{
     *     name: string,
     *     description: string,
     *     category_id: int,
     *     item_condition: string,
     *     listing_type: ListingType,
     *     rent_price_per_day: int,
     *     buy_price: int
     * }
     */
    private function validateItemInput(array $data): array
    {
        $errors = [];

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'Item name is required.';
        } elseif (mb_strlen($name) < 3) {
            $errors['name'] = 'Item name must be at least 3 characters.';
        } elseif (mb_strlen($name) > 120) {
            $errors['name'] = 'Item name must be 120 characters or fewer.';
        }

        $description = trim((string) ($data['description'] ?? ''));
        if ($description === '') {
            $errors['description'] = 'Item description is required.';
        } elseif (mb_strlen($description) < 10) {
            $errors['description'] = 'Description must be at least 10 characters.';
        } elseif (mb_strlen($description) > 2000) {
            $errors['description'] = 'Description must be 2000 characters or fewer.';
        }

        $rawCategoryId = $data['category_id'] ?? '';
        $categoryId = (is_scalar($rawCategoryId) && ctype_digit(trim((string) $rawCategoryId)))
            ? (int) trim((string) $rawCategoryId)
            : 0;
        if ($categoryId <= 0) {
            $errors['category_id'] = 'Please select a category.';
        } elseif ($this->categoryRepository->findById($categoryId) === null) {
            $errors['category_id'] = 'Selected category is invalid.';
        }

        $condition = trim((string) ($data['item_condition'] ?? $data['condition'] ?? ''));
        if ($condition === '') {
            $errors['item_condition'] = 'Please select the item condition.';
        } elseif (!in_array($condition, $this->allowedConditions, true)) {
            $errors['item_condition'] = 'Please select a valid item condition.';
        }

        $rawType = trim((string) ($data['listing_type'] ?? ''));
        $listingType = ListingType::tryFrom($rawType);
        if ($listingType === null) {
            $errors['listing_type'] = 'Listing type must be Rent, Buy, or Both.';
        }

        $rentPrice = 0;
        $buyPrice = 0;

        if ($listingType === ListingType::Rent || $listingType === ListingType::Both) {
            $parsedRent = $this->parseCoinPrice($data['rent_price_per_day'] ?? '');
            if ($parsedRent === null) {
                $errors['rent_price_per_day'] = 'Enter a valid whole-number coin price per day.';
            } elseif ($parsedRent <= 0) {
                $errors['rent_price_per_day'] = 'Rent price per day must be greater than 0 coins.';
            } elseif ($parsedRent > $this->maxPrice) {
                $errors['rent_price_per_day'] = sprintf('Rent price cannot exceed %s coins.', number_format($this->maxPrice));
            } else {
                $rentPrice = $parsedRent;
            }
        }

        if ($listingType === ListingType::Buy || $listingType === ListingType::Both) {
            $parsedBuy = $this->parseCoinPrice($data['buy_price'] ?? '');
            if ($parsedBuy === null) {
                $errors['buy_price'] = 'Enter a valid whole-number buy price in coins.';
            } elseif ($parsedBuy <= 0) {
                $errors['buy_price'] = 'Buy price must be greater than 0 coins.';
            } elseif ($parsedBuy > $this->maxPrice) {
                $errors['buy_price'] = sprintf('Buy price cannot exceed %s coins.', number_format($this->maxPrice));
            } else {
                $buyPrice = $parsedBuy;
            }
        }

        if ($errors !== []) {
            throw new ValidationException('Please correct the highlighted listing fields.', $errors);
        }

        return [
            'name' => $name,
            'description' => $description,
            'category_id' => $categoryId,
            'item_condition' => $condition,
            'listing_type' => $listingType,
            'rent_price_per_day' => $rentPrice,
            'buy_price' => $buyPrice,
        ];
    }

    /**
     * Parses a non-negative integer coin price string.
     * Rejects decimals, negative numbers, and non-numeric values.
     */
    private function parseCoinPrice(mixed $raw): ?int
    {
        if (!is_scalar($raw)) {
            return null;
        }
        $trimmed = trim((string) $raw);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $value = (int) $trimmed;
        return $value >= 0 ? $value : null;
    }

    /**
     * @param array<string, mixed>|null $file
     */
    private function hasUploadedFile(?array $file): bool
    {
        if ($file === null || !isset($file['error'])) {
            return false;
        }
        return (int) $file['error'] !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * Validates an uploaded image (upload error, size, real MIME, image header)
     * and saves it under a cryptographically random filename in public/uploads/items.
     *
     * @param array<string, mixed> $file
     */
    private function storeUploadedImage(array $file): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new ImageUploadException($this->uploadErrorMessage($error));
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new ImageUploadException('Invalid image upload. Please select a file and try again.');
        }

        if ($size <= 0) {
            throw new ImageUploadException('The uploaded image file is empty.');
        }

        if ($size > $this->maxImageBytes) {
            $maxMb = round($this->maxImageBytes / (1024 * 1024), 1);
            throw new ImageUploadException("Image file must be {$maxMb} MB or smaller.");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        $extension = self::ALLOWED_IMAGE_MIMES[$detectedMime] ?? null;

        if ($extension === null) {
            throw new ImageUploadException('Only JPG, PNG, and WebP images are allowed.');
        }

        $imageInfo = @getimagesize($tmpPath);
        if ($imageInfo === false || ($imageInfo[0] ?? 0) <= 0 || ($imageInfo[1] ?? 0) <= 0) {
            throw new ImageUploadException('The uploaded file is not a valid image.');
        }

        if (!is_dir($this->uploadAbsoluteDir) && !mkdir($this->uploadAbsoluteDir, 0755, true) && !is_dir($this->uploadAbsoluteDir)) {
            throw new ImageUploadException('Server upload directory is unavailable.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $this->uploadAbsoluteDir . '/' . $filename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            throw new ImageUploadException('Failed to save the uploaded image. Please try again.');
        }

        return $this->uploadRelativeDir . '/' . $filename;
    }

    private function deleteStoredImage(?string $relativePath): void
    {
        if ($relativePath === null || $relativePath === '') {
            return;
        }

        $normalized = str_replace('\\', '/', ltrim($relativePath, '/'));
        $expectedPrefix = $this->uploadRelativeDir . '/';
        if (!str_starts_with($normalized, $expectedPrefix) || str_contains($normalized, '..')) {
            return;
        }

        $fullPath = dirname(__DIR__, 2) . '/public/' . $normalized;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function uploadErrorMessage(int $errorCode): string
    {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Image exceeds the maximum allowed upload size.',
            UPLOAD_ERR_PARTIAL => 'Image upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'Server could not process the uploaded image.',
            default => 'Image upload failed. Please try again.',
        };
    }

    private function buildLockReason(string $status, int $activeRentals, int $pendingPurchases): ?string
    {
        if ($status === ItemStatus::Sold->value) {
            return 'Item has been sold.';
        }
        if ($status === ItemStatus::Rented->value) {
            return 'Item is currently rented out.';
        }
        if ($status === ItemStatus::Reserved->value) {
            return 'Item is reserved for a handover.';
        }
        if ($activeRentals > 0 && $pendingPurchases > 0) {
            return 'Locked by active rental and pending purchase activity.';
        }
        if ($activeRentals > 0) {
            return 'Locked by an active or requested rental.';
        }
        if ($pendingPurchases > 0) {
            return 'Locked by a pending purchase.';
        }
        return null;
    }
}
