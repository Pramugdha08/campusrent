# CampusRent — Member 1: Authentication, Profile & Common Utilities (M1, M2, M10)

**Owner:** Meenakshi Devi D  
**Modules:** M1 (Authentication), M2 (Student Profile & Dashboard), M10 (Session, CSRF, Validation, Notifications)

---

## 1. Architecture & Layering

Follows the project's MVC layered architecture and reuses Member 4's database foundation (`Database`), domain models (`User`, `Student`, `Notification`), contracts (`UserRepositoryInterface`, `NotificationRepositoryInterface`), and `CoinService`:

- **Presentation:** `public/register.php`, `public/login.php`, `public/logout.php`, `public/dashboard.php`, `public/profile.php`, `AuthController`, `ProfileController`, and `public/views/`
- **Business:** `AuthService`, `ProfileService`, `User`, `Student`, `Notification`
- **Data:** `UserRepository`, `ProfileRepository` (read-only profile queries), `NotificationRepository`, `Database`
- **Shared Utilities (M10):** `Session`, `CsrfGuard`, `Validator`

No SQL appears in controllers or services. No HTML is generated in services. Coin balance reads and initial signup coin grants go strictly through `CoinService`.

---

## 2. Files Created or Modified

### Created
- `src/Support/Validator.php`
- `src/Repositories/UserRepository.php`
- `src/Repositories/ProfileRepository.php`
- `src/Repositories/NotificationRepository.php`
- `src/Services/AuthService.php`
- `src/Services/ProfileService.php`
- `src/Controllers/AuthController.php`
- `src/Controllers/ProfileController.php`
- `public/register.php`
- `public/login.php`
- `public/logout.php`
- `public/dashboard.php`
- `public/profile.php`
- `public/views/auth/register.php`
- `public/views/auth/login.php`
- `public/views/auth/dashboard.php`
- `public/views/profile/index.php`
- `tests/test_member1.php`
- `docs/MEMBER1_AUTH_PROFILE.md`

### Modified
- `config/app.php` (added `session_timeout_seconds`, default `1800`)
- `src/Support/Session.php` (added idle session timeout/expiry, `has()`, `touch()`, `consumeExpiredFlag()`, cookie cleanup on `destroy()`, strict mode)
- `src/Support/CsrfGuard.php` (added `rotate()`, `field()`, reads session key from `config/app.php`)
- `public/views/layouts/header.php` (added focused `$hideSidebar` auth mode, Login/Register/Logout navbar actions, full required sidebar navigation)
- `public/views/layouts/footer.php` (matches `$hideSidebar` closing tags)
- `public/views/errors/error.php` (shows Sign In / Create Account actions on HTTP 401)
- `public/index.php` (links live to Dashboard / Profile / Sign In / Register)
- `public/assets/css/campusrent.css` (added auth card, dashboard quick-nav grid, profile section tabs, logout button, and responsive rules using existing `--cr-*` variables)
- `public/assets/js/campusrent.js` (added USN uppercase filter, password show/hide toggle, live password-match hint, invalid field focus)

### Left Unchanged (Preserved Member 4 Foundation)
- `database/campusrent.sql`
- `src/Models/User.php`, `src/Models/Student.php`, `src/Models/Notification.php`
- `src/Repositories/Contracts.php`, `src/Repositories/UserBalanceRepository.php`
- `src/Services/CoinService.php`, `src/Services/HandoverService.php`
- `src/Controllers/BaseController.php`, `src/Controllers/CoinController.php`, `src/Controllers/HandoverController.php`

---

## 3. Running Locally (XAMPP / Apache / phpMyAdmin)

1. Place `campusrent/` in `C:\xampp\htdocs\campusrent`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Import `database/campusrent.sql` in phpMyAdmin (`http://localhost/phpmyadmin`).
4. If serving from a subdirectory, set `CAMPUSRENT_BASE_URL=/campusrent/public` (or update `'base_url'` in `config/app.php`).
5. Optional: configure session idle timeout via `CAMPUSRENT_SESSION_TIMEOUT` (default `1800` seconds = 30 minutes).
6. Open:
   - Registration: `http://localhost/campusrent/public/register.php`
   - Login: `http://localhost/campusrent/public/login.php`
   - Dashboard (protected): `http://localhost/campusrent/public/dashboard.php`
   - Profile (protected): `http://localhost/campusrent/public/profile.php`

### Automated Test Suite (CLI)

```bash
php tests/test_member1.php
```

Runs against an isolated disposable database `campusrent_member1_test` and drops it on exit.

Also run syntax checks across all modified/new PHP files:

```bash
php -l src/Services/AuthService.php
php -l src/Services/ProfileService.php
php -l src/Controllers/AuthController.php
php -l src/Controllers/ProfileController.php
```

---

## 4. Integration Notes for Team Members

### For Member 2 (Vaishnavi R — M3 Item Listing, M4 Browse & Search)
- **Navigation links to activate:** In `public/views/layouts/header.php` and `public/views/auth/dashboard.php`, replace the disabled `Browse Marketplace` (`M4`) and `Add Listing` (`M3`) entries with links to your entry pages (e.g. `url('browse.php')` and `url('add_item.php')`).
- **Session guard:** Use `(new AuthService())->requireLogin()` or `BaseController::requireLogin()` to protect item creation/editing routes.
- **CSRF:** Include `CsrfGuard::field()` (or `<input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">`) on all POST forms and verify with `CsrfGuard::verify($_POST['csrf_token'] ?? null)`.
- **Profile listings contract:** `ProfileRepository::findListingsByOwner()` currently performs a read-only `SELECT` on `items` joined with `categories`. Once `ItemRepository` is merged, `ProfileService` can switch to it directly without changing `ProfileController` or `public/views/profile/index.php`.

### For Member 3 (Munmun Das — M5 Rental, M6 Purchase)
- **Profile history contract:** `ProfileRepository::findRentalsByStudent()` and `findPurchasesByStudent()` read `rental_requests`, `purchases`, `items`, `students`, and `handovers` (omitting `handovers.code`!). Once `RentalRepository` and `PurchaseRepository` are merged, `ProfileService` can delegate directly to them.
- **Notifications:** Use `CampusRent\Repositories\NotificationRepository` (`NotificationRepositoryInterface`) to record unread notifications shown on the student dashboard.
- **Session key:** Authenticated student ID is stored in `$_SESSION['student_id']` (configurable via `config/app.php`).

### For Member 4 (Pramugdha Gupta — M7 Coins, M8 Handover, M9 DB)
- `AuthService::register()` wraps `UserRepository::save()` and `CoinService::grantInitialCoins()` inside `Database::getInstance()->transaction()`, keeping `coin_balance` at `0` on insert so `CoinService` remains the sole balance authority.
- `ProfileService::getProfile()` and `getCoinHistory()` delegate directly to `CoinService::getBalance()` and `CoinService::getHistoryOverview()`.
- Existing Member 4 tests (`tests/run_tests.php`) remain untouched and compatible.
