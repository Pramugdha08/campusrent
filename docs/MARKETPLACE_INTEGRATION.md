# CampusRent — Member 2 Marketplace Integration & Testing Guide

**Owner:** Member 2 — Vaishnavi R (Modules M3 Item Listing & Management, M4 Browse & Search)  
**Architecture:** Views + Controllers → Services + Models → Repositories → MySQL (PDO)

---

## 1. Files Created / Modified

### New Files
| File | Responsibility |
|---|---|
| `src/Repositories/CategoryRepository.php` | SQL-only category queries (`CategoryRepositoryInterface`) |
| `src/Repositories/ItemRepository.php` | SQL-only item CRUD, search, filter, pagination, ownership & lock queries (`ItemRepositoryInterface`) |
| `src/Services/ItemService.php` | Listing validation, numeric coin pricing, safe image upload/cleanup, owner-only edit/delete, lock protection, status transition helper for Member 3 |
| `src/Services/CatalogService.php` | Public catalog browse, keyword search, category/type filtering, pagination, item detail view model with allowed action flags |
| `src/Controllers/ItemController.php` | Thin MVC controller (no SQL, no business rules, CSRF & auth checks) |
| `public/marketplace.php` | Entry point routing `browse`, `view`, `create`, `edit`, `delete`, `my_listings` |
| `public/views/marketplace/browse.php` | Browse Marketplace grid, search/filter bar, pagination, empty state |
| `public/views/marketplace/detail.php` | Item Details page with pricing, owner info, availability, and role-gated actions |
| `public/views/marketplace/form.php` | Add / Edit Item form with separate `rent_price_per_day` & `buy_price` inputs and image preview |
| `public/views/marketplace/my_listings.php` | My Listings table with summary strip, lock indicators, edit/delete actions, and confirmation modal |
| `public/assets/js/marketplace.js` | Progressive vanilla JS for price field toggling, image preview/check, and delete confirmation modal |
| `public/uploads/items/.htaccess` | Apache hardening blocking script execution & directory listing in uploaded images folder |
| `public/uploads/items/.gitkeep` | Ensures the upload directory is tracked in Git |
| `tests/marketplace_tests.php` | Automated test suite for Member 2 repositories and services |

### Modified Files (Minimal Integration Only)
| File | Change |
|---|---|
| `config/app.php` | Added marketplace settings (`marketplace_page_size`, `marketplace_image_max_bytes`, `marketplace_upload_dir`, `marketplace_conditions`, `marketplace_max_price`, `rental_request_route`, `purchase_route`) |
| `public/assets/css/campusrent.css` | Appended marketplace CSS classes using existing CampusRent variables (`#17243A`, `#F7F6F2`, `#3D827A`) |
| `public/views/layouts/header.php` | Activated sidebar links for Marketplace, My Listings, and Add Item |
| `public/views/layouts/footer.php` | Added `marketplace.js` script tag and Marketplace label |
| `public/index.php` | Added Marketplace quick-access card above Member 4 modules |

---

## 2. Database & Team Integration Contracts

### Database Tables Used (Zero Schema Changes Required)
- `items`: Uses `item_condition` (not reserved word `condition`), separate `rent_price_per_day` and `buy_price` (`INT UNSIGNED` coins), `listing_type` (`Rent`, `Buy`, `Both`), `status` (`Available`, `Reserved`, `Rented`, `Sold`).
- `categories`: Uses the 8 reference categories seeded by `database/campusrent.sql`.
- `students`: Joins public `name`, `usn`, and `created_at` only (never exposes `password_hash` or `email`).
- `rental_requests` & `purchases`: Read-only `COUNT(*)`/`EXISTS` lock checks to block edits/deletes during active/requested rentals or pending purchases.
- **Privacy:** No marketplace query ever joins or exposes `handovers.code`.

### Integration with Member 1 (Authentication & Session)
- Once Member 1's login sets `$_SESSION['student_id']`, `Add Item`, `My Listings`, `Edit`, `Delete`, and owner-aware `Item Details` automatically work via `BaseController::currentStudentId()` and `BaseController::requireLogin()`.
- All state-changing POST requests (`create`, `edit`, `delete`) verify `CsrfGuard::verify()`.

### Integration with Member 3 (`RentalService` & `PurchaseService`)
Use `ItemService` and `CatalogService` instead of updating `items` directly:

```php
use CampusRent\Enums\ItemStatus;
use CampusRent\Services\CatalogService;
use CampusRent\Services\ItemService;

$itemService = new ItemService();
$catalogService = new CatalogService();

// 1. Retrieve item details & availability
$item = $itemService->getItemById($itemId);
$isAvailable = $itemService->checkAvailability($itemId);
$detail = $catalogService->getItemDetails($itemId, $viewerStudentId);

// 2. Update permitted item state (enforces approved transition graph inside transaction)
$itemService->setStatus($itemId, ItemStatus::Reserved);
$itemService->setStatus($itemId, ItemStatus::Rented);
$itemService->setStatus($itemId, ItemStatus::Sold);
$itemService->setStatus($itemId, ItemStatus::Available);
```

Action buttons on `public/views/marketplace/detail.php` link to configurable routes in `config/app.php`:
- `rental_request_route` (default: `rental.php?action=request&item_id={id}`)
- `purchase_route` (default: `purchase.php?action=buy&item_id={id}`)

Confirm final query parameter names with Member 3 before submission and update only `config/app.php` if needed.

### Open Team Confirmation Note (TBD-03)
The form and validation follow the Detailed Component Design (`docs/INTEGRATION_CONTRACTS.md` TBD-03) with separate `rent_price_per_day` and `buy_price` coin columns.

---

## 3. XAMPP Setup & Testing Instructions

### Local Run (XAMPP / Apache / phpMyAdmin)
1. Place the `campusrent/` directory in `C:\xampp\htdocs\campusrent` (or `/opt/lampp/htdocs/campusrent`).
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. Ensure `database/campusrent.sql` is imported into phpMyAdmin.
4. Set `CAMPUSRENT_BASE_URL=/campusrent/public` (or update `base_url` in `config/app.php`).
5. Ensure `public/uploads/items/` is writable by Apache.
6. Visit:
   - Browse Marketplace: `http://localhost/campusrent/public/marketplace.php`
   - My Listings: `http://localhost/campusrent/public/marketplace.php?action=my_listings`
   - Add Item: `http://localhost/campusrent/public/marketplace.php?action=create`

### Automated Test Suite
```bash
php -l src/Repositories/CategoryRepository.php
php -l src/Repositories/ItemRepository.php
php -l src/Services/ItemService.php
php -l src/Services/CatalogService.php
php -l src/Controllers/ItemController.php
php tests/marketplace_tests.php
```

### Manual Test Checklist
1. **Add Item:** Sign in, add a `Rent`, `Buy`, and `Both` listing (with and without an image). Confirm initial status is `Available`.
2. **Invalid Data:** Submit blank fields, short name/description, negative/decimal prices, and `0` coin price; verify inline field errors appear and valid input is preserved.
3. **Image Upload:** Upload a valid JPG/PNG/WebP under 2 MB (works with randomized filename in `public/uploads/items/`); try a `.txt`/`.php` renamed file or >2 MB file (rejected cleanly).
4. **Edit & Delete:** Edit an unlocked listing from My Listings; delete another unlocked listing via the confirmation modal.
5. **Ownership Check:** Sign in as a second student and attempt `marketplace.php?action=edit&id=<other_id>` or POST delete; verify HTTP `403 Access denied`.
6. **Search & Filtering:** Test searching by item name, description keyword, category filter, listing type filter (`Rent`, `Buy`, `Both`), sort order, and pagination. Search a nonexistent keyword to confirm empty state message.
7. **Item Details:** Verify `Request Rent` / `Buy` appear only when allowed by `listing_type` and `status === Available`.
8. **Self-Rent / Self-Buy Prevention:** View your own listing; confirm no `Request Rent` or `Buy` button is shown.
9. **Locked Listing Protection:** Create a rental request or purchase row (or set item status to `Reserved`/`Rented`/`Sold`); verify Edit & Delete are disabled in My Listings and blocked server-side (`ItemLockedException`), and the item is hidden from Browse Marketplace.
