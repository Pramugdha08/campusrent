<?php

declare(strict_types=1);

namespace CampusRent\Controllers;

use CampusRent\Exceptions\CsrfException;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\ImageUploadException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\ItemLockedException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Services\CatalogService;
use CampusRent\Services\ItemService;
use CampusRent\Support\Session;

/**
 * ItemController — Member 2 (M3 Item Listing / M4 Browse & Search).
 *
 * Presentation boundary only:
 *   - No SQL queries
 *   - No business rules
 *   - Delegates listing writes/locks/uploads to ItemService
 *   - Delegates browse/search/filter/details reads to CatalogService
 */
class ItemController extends BaseController
{
    private ItemService $itemService;
    private CatalogService $catalogService;

    public function __construct(
        ?ItemService $itemService = null,
        ?CatalogService $catalogService = null
    ) {
        $this->itemService = $itemService ?? new ItemService();
        $this->catalogService = $catalogService ?? new CatalogService();
    }

    public function handle(): void
    {
        $action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'browse');
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            match (true) {
                $action === 'create' && $method === 'POST' => $this->store(),
                $action === 'create' => $this->createForm(),
                $action === 'edit' && $method === 'POST' => $this->update(),
                $action === 'edit' => $this->editForm(),
                $action === 'delete' && $method === 'POST' => $this->destroy(),
                $action === 'my_listings' => $this->myListings(),
                $action === 'view' => $this->show(),
                default => $this->browse(),
            };
        } catch (UnauthorizedException $e) {
            $this->renderError(401, 'Sign in required', $e->getMessage());
        } catch (InvalidStateException $e) {
            $this->renderError(403, 'Account not eligible', $e->getMessage());
        } catch (NotOwnerException $e) {
            $this->renderError(403, 'Access denied', $e->getMessage());
        } catch (NotFoundException $e) {
            $this->renderError(404, 'Item not found', $e->getMessage());
        } catch (ItemLockedException $e) {
            $this->renderError(409, 'Listing locked', $e->getMessage());
        } catch (CsrfException $e) {
            $this->renderError(419, 'Security check failed', $e->getMessage());
        } catch (DataAccessException $e) {
            $this->renderError(500, 'Service unavailable', $e->getMessage());
        }
    }

    public function browse(): void
    {
        $viewerId = $this->requireVerifiedLogin();
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $filters = [
            'q' => (string) ($_GET['q'] ?? ''),
            'category_id' => $_GET['category_id'] ?? '',
            'listing_type' => (string) ($_GET['listing_type'] ?? ''),
            'sort' => (string) ($_GET['sort'] ?? 'newest'),
        ];

        $catalog = $this->catalogService->getAvailableItems($filters, $page);
        $categories = $this->catalogService->getCategories();

        $this->render('marketplace/browse', [
            'pageTitle' => 'Browse Marketplace',
            'activeNav' => 'marketplace',
            'catalog' => $catalog,
            'categories' => $categories,
            'viewerId' => $viewerId,
        ]);
    }

    public function show(): void
    {
        $viewerId = $this->requireVerifiedLogin();
        $itemId = (int) ($_GET['id'] ?? 0);
        if ($itemId <= 0) {
            throw new NotFoundException('Item not found.');
        }

        $result = $this->catalogService->getItemDetails($itemId, $viewerId);

        $rentalRoute = (string) campusrent_config('rental_request_route', 'rental.php?action=request&item_id=');
        $purchaseRoute = (string) campusrent_config('purchase_route', 'purchase.php?action=buy&item_id=');

        $this->render('marketplace/detail', [
            'pageTitle' => $result['item']->getName(),
            'activeNav' => 'marketplace',
            'item' => $result['item'],
            'details' => $result['details'],
            'isOwner' => $result['is_owner'],
            'isAvailable' => $result['is_available'],
            'isLocked' => $result['is_locked'],
            'actions' => $result['actions'],
            'viewerId' => $viewerId,
            'rentalUrl' => url($rentalRoute . (int) $result['item']->getId()),
            'purchaseUrl' => url($purchaseRoute . (int) $result['item']->getId()),
        ]);
    }

    public function myListings(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $listings = $this->itemService->getMyListings($studentId);

        $availableCount = 0;
        $lockedCount = 0;
        foreach ($listings as $row) {
            if (!empty($row['is_locked'])) {
                $lockedCount++;
            } else {
                $availableCount++;
            }
        }

        $this->render('marketplace/my_listings', [
            'pageTitle' => 'My Listings',
            'activeNav' => 'my_listings',
            'listings' => $listings,
            'totalCount' => count($listings),
            'availableCount' => $availableCount,
            'lockedCount' => $lockedCount,
        ]);
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, string> $errors
     */
    public function createForm(array $old = [], array $errors = [], ?string $formError = null): void
    {
        $this->requireVerifiedLogin();

        $this->render('marketplace/form', [
            'pageTitle' => 'Add Item',
            'activeNav' => 'add_item',
            'mode' => 'create',
            'item' => null,
            'categories' => $this->itemService->getCategories(),
            'conditions' => $this->itemService->getAllowedConditions(),
            'maxImageBytes' => $this->itemService->getMaxImageSizeBytes(),
            'old' => $old,
            'errors' => $errors,
            'formError' => $formError,
        ]);
    }

    public function store(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $input = $this->collectFormInput();
        $imageFile = isset($_FILES['image']) && is_array($_FILES['image']) ? $_FILES['image'] : null;

        try {
            $item = $this->itemService->createItem($studentId, $input, $imageFile);
            Session::flash('success', 'Your item has been listed on the CampusRent marketplace.');
            $this->redirect(url('marketplace.php?action=view&id=' . (int) $item->getId()));
        } catch (ValidationException $e) {
            $this->createForm($input, $e->getErrors(), $e->getMessage());
        } catch (ImageUploadException $e) {
            $this->createForm($input, ['image' => $e->getMessage()], $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, string> $errors
     */
    public function editForm(array $old = [], array $errors = [], ?string $formError = null, ?int $overrideItemId = null): void
    {
        $studentId = $this->requireVerifiedLogin();
        $itemId = $overrideItemId ?? (int) ($_GET['id'] ?? 0);

        $item = $this->itemService->getItemById($itemId);
        if (!$this->itemService->isOwnedBy($item, $studentId)) {
            throw new NotOwnerException('You can only edit your own listings.');
        }

        if ($this->itemService->isLocked($item)) {
            Session::flash('error', 'This listing is locked because it is reserved, rented, sold, or has an active rental or pending purchase.');
            $this->redirect(url('marketplace.php?action=my_listings'));
        }

        if ($old === []) {
            $old = [
                'name' => $item->getName(),
                'description' => $item->getDescription(),
                'category_id' => (string) $item->getCategoryId(),
                'item_condition' => $item->getCondition(),
                'listing_type' => $item->getListingType()->value,
                'rent_price_per_day' => $item->getRentPricePerDay() > 0 ? (string) $item->getRentPricePerDay() : '',
                'buy_price' => $item->getBuyPrice() > 0 ? (string) $item->getBuyPrice() : '',
            ];
        }

        $this->render('marketplace/form', [
            'pageTitle' => 'Edit Item — ' . $item->getName(),
            'activeNav' => 'my_listings',
            'mode' => 'edit',
            'item' => $item,
            'categories' => $this->itemService->getCategories(),
            'conditions' => $this->itemService->getAllowedConditions(),
            'maxImageBytes' => $this->itemService->getMaxImageSizeBytes(),
            'old' => $old,
            'errors' => $errors,
            'formError' => $formError,
        ]);
    }

    public function update(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $itemId = (int) ($_POST['item_id'] ?? $_GET['id'] ?? 0);
        if ($itemId <= 0) {
            throw new NotFoundException('Item not found.');
        }

        $input = $this->collectFormInput();
        $removeImage = isset($_POST['remove_image']) && $_POST['remove_image'] === '1';
        $imageFile = isset($_FILES['image']) && is_array($_FILES['image']) ? $_FILES['image'] : null;

        try {
            $this->itemService->updateItem($itemId, $studentId, $input, $imageFile, $removeImage);
            Session::flash('success', 'Listing updated successfully.');
            $this->redirect(url('marketplace.php?action=my_listings'));
        } catch (ValidationException $e) {
            $this->editForm($input, $e->getErrors(), $e->getMessage(), $itemId);
        } catch (ImageUploadException $e) {
            $this->editForm($input, ['image' => $e->getMessage()], $e->getMessage(), $itemId);
        } catch (ItemLockedException $e) {
            Session::flash('error', $e->getMessage());
            $this->redirect(url('marketplace.php?action=my_listings'));
        }
    }

    public function destroy(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $itemId = (int) ($_POST['item_id'] ?? 0);
        if ($itemId <= 0) {
            throw new NotFoundException('Item not found.');
        }

        try {
            $this->itemService->deleteItem($itemId, $studentId);
            Session::flash('success', 'Listing deleted successfully.');
        } catch (ItemLockedException $e) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('marketplace.php?action=my_listings'));
    }

    /**
     * @return array<string, string>
     */
    private function collectFormInput(): array
    {
        return [
            'name' => (string) ($_POST['name'] ?? ''),
            'description' => (string) ($_POST['description'] ?? ''),
            'category_id' => (string) ($_POST['category_id'] ?? ''),
            'item_condition' => (string) ($_POST['item_condition'] ?? ''),
            'listing_type' => (string) ($_POST['listing_type'] ?? ''),
            'rent_price_per_day' => (string) ($_POST['rent_price_per_day'] ?? ''),
            'buy_price' => (string) ($_POST['buy_price'] ?? ''),
        ];
    }
}
