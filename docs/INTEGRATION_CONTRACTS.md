# CampusRent — Database & Service Integration Contracts

**Author:** Member 4 — Pramugdha Gupta (1CD24CS185)  
**Modules Owned:** M7 (Coin Management), M8 (Handover Management), M9 (Data Access & Database Foundation)

---

## 1. Shared Database Foundation (M9)

All modules share one PDO connection and one transaction boundary via [`Database`](file:///home/antigravity/campusrent/src/Database/Database.php) and [`config/database.php`](file:///home/antigravity/campusrent/config/database.php).

```php
use CampusRent\Database\Database;

$db  = Database::getInstance();
$pdo = $db->getConnection(); // PDO with ERRMODE_EXCEPTION, FETCH_ASSOC, EMULATE_PREPARES=false

// Multi-record atomic write (supports nested calls via SAVEPOINTs)
$db->transaction(function (PDO $pdo) {
    // Repository writes here...
});
```

### Approved Enumerations (do not invent unrelated values)

| Enum | Allowed Values |
|---|---|
| `ItemStatus` | `Available`, `Reserved`, `Rented`, `Sold` |
| `ListingType` | `Rent`, `Buy`, `Both` |
| `RentalStatus` | `Requested`, `Accepted`, `AwaitingHandover`, `Rented`, `Returned`, `Rejected`, `Cancelled` |
| `PurchaseStatus` | `Confirmed`, `AwaitingHandover`, `Completed`, `Cancelled` |
| `CoinTxnType` | `Signup`, `Hold`, `Release`, `Refund`, `BuyDebit`, `BuyCredit` |
| `RefType` | `Rental`, `Purchase` |

### Tables (`database/campusrent.sql`)

| Table | Primary Key | Key Constraints / Relationships |
|---|---|---|
| `students` | `id` | `UNIQUE(email)`, `UNIQUE(usn)`, `CHECK(coin_balance >= 0)` |
| `categories` | `id` | `UNIQUE(name)` (8 reference categories seeded; no fake users/txns) |
| `items` | `id` | `FK owner_id -> students.id`, `FK category_id -> categories.id`, non-negative prices |
| `rental_requests` | `id` | `FK item_id -> items.id`, `FK renter_id -> students.id`, `FK owner_id -> students.id`, trigger blocks `renter_id = owner_id`, `CHECK(return_date >= start_date)` |
| `rentals` | `id` | `UNIQUE FK request_id -> rental_requests.id`, `UNIQUE FK handover_id -> handovers.id` |
| `purchases` | `id` | `FK item_id -> items.id`, `FK buyer_id -> students.id`, `FK seller_id -> students.id`, `UNIQUE FK handover_id -> handovers.id`, trigger blocks `buyer_id = seller_id` |
| `handovers` | `id` | `UNIQUE(code)`, `UNIQUE(ref_type, ref_id)`, `CHECK(CHAR_LENGTH(code) = 6)`, `FK verified_by -> students.id` |
| `coin_transactions` | `id` | `FK student_id -> students.id` (`ON DELETE RESTRICT`), `UNIQUE(student_id, txn_type, ref_type, ref_id)`, triggers enforce single `Signup` grant + ledger immutability (`no UPDATE`, `no DELETE`) |
| `notifications` | `id` | `FK student_id -> students.id`, indexed on `(student_id, is_read, created_at)` |

---

## 2. Contract for Member 1 — Meenakshi Devi D (M1 Auth, M2 Profile, M10 Utilities)

1. **Database Access:** Use `Database::getInstance()->getConnection()` for `UserRepository` and `NotificationRepository`. Implement `UserRepositoryInterface` and `NotificationRepositoryInterface` from [`src/Repositories/Contracts.php`](file:///home/antigravity/campusrent/src/Repositories/Contracts.php).
2. **`students` Table Contract:**
   - Required columns on registration: `name`, `email` (unique), `usn` (unique), `password_hash` (`password_hash()`).
   - Leave `coin_balance` at default `0` on insert — **never update `coin_balance` directly**.
3. **Initial Coin Grant (on registration):**
   ```php
   $db->transaction(function () use ($userRepo, $coinService, $student) {
       $saved = $userRepo->save($student);
       $coinService->grantInitialCoins($saved->getId()); // Credits config/app.php initial_coin_balance (default 250)
       return $saved;
   });
   ```
4. **Balance & History (for Profile M2):**
   - `$coinService->getBalance(int $studentId): int`
   - `$coinService->getHistory(int $studentId, int $page = 1, ?int $pageSize = null): CoinTransaction[]`
   - `$coinService->getHistoryOverview(int $studentId, int $page = 1): array`
5. **Session Keys:** Store authenticated student ID in `$_SESSION['student_id']` (matches `config/app.php` `session_student_id_key`). CSRF token uses `$_SESSION['csrf_token']`.

---

## 3. Contract for Member 2 — Vaishnavi R (M3 Item Listing, M4 Browse & Search)

1. **Database Access:** Use `Database::getInstance()->getConnection()` inside `ItemRepository` and `CategoryRepository`. Implement `ItemRepositoryInterface` and `CategoryRepositoryInterface` from [`src/Repositories/Contracts.php`](file:///home/antigravity/campusrent/src/Repositories/Contracts.php).
2. **`items` Table Column Names:**
   - Note: `condition` is a reserved keyword in MySQL, so the column is named **`item_condition`**.
   - Separate pricing columns per Detailed Design (TBD-03): `rent_price_per_day`, `buy_price`.
   - `listing_type`: `'Rent' | 'Buy' | 'Both'`
   - `status`: `'Available' | 'Reserved' | 'Rented' | 'Sold'`
3. **Shared Model:** Reuse [`CampusRent\Models\Item`](file:///home/antigravity/campusrent/src/Models/Item.php) and [`CampusRent\Models\Category`](file:///home/antigravity/campusrent/src/Models/Category.php). `Item::changeStatus()` enforces the approved transition graph (e.g., `Sold` is final).
4. **Privacy Rule:** Browse/search queries must return only `Available` items and must **never** join or reveal `handovers.code`.

---

## 4. Contract for Member 3 — Munmun Das (M5 Rental, M6 Purchase)

### CoinService Interface (M7)

`CoinService` is the **sole component permitted to modify `students.coin_balance`**. All balance methods lock rows (`FOR UPDATE`), run inside transactions (nested-safe via `SAVEPOINT`), prevent negative balances, and reject duplicate operations per reference.

| Method | Purpose | Coin Ledger Effect |
|---|---|---|
| `grantInitialCoins(int $studentId): CoinTransaction` | Initial signup grant | `+initial_coin_balance` (`Signup`, `ref=NULL`) |
| `getBalance(int $studentId): int` | Read current balance | Read-only |
| `hasSufficient(int $studentId, int $amount): bool` | Pre-check funds | Read-only |
| `hold(int $studentId, int $amount, RefType\|string $refType, int $refId): CoinTransaction` | Rental acceptance | `-amount` on renter (`Hold`, `Rental`, `$requestId`) |
| `release(int $fromStudentId, int $toStudentId, int $amount, RefType\|string $refType, int $refId): CoinTransaction` | Rental return confirmed | `+amount` on owner (`Release`, `Rental`, `$requestId`) — renter is NOT double-debited |
| `refund(int $studentId, int $amount, RefType\|string $refType, int $refId): CoinTransaction` | Rental rejected/cancelled after hold | `+amount` on renter (`Refund`, `Rental`, `$requestId`) |
| `processPurchase(int $buyerId, int $sellerId, int $amount, int $purchaseId): array` | Purchase confirmation | Atomic `-amount` (`BuyDebit`) + `+amount` (`BuyCredit`) with `RefType::Purchase` |
| `refundPurchase(int $buyerId, int $sellerId, int $amount, int $purchaseId): array` | Purchase cancelled before handover | Atomic `+amount` (`Refund` buyer) + `-amount` (`Refund` seller) |
| `getHistory(int $studentId, int $page = 1, ?int $pageSize = null): CoinTransaction[]` | Paged history | Read-only |

> **Note on TBD-02 (`transfer()`):** Student-to-student coin transfer is optional in the SRS and is **intentionally omitted** until explicitly approved by the team.

### HandoverService Interface (M8)

| Method | Purpose |
|---|---|
| `generateCode(): string` | Generates unique 6-char uppercase alphanumeric code (`ABCDEFGHJKLMNPQRSTUVWXYZ23456789`) |
| `createHandover(RefType\|string $refType, int $refId, string $location, string $date, string $time, ?int $actorId = null): Handover` | Validates details & participant, persists handover with unique code |
| `getHandover(RefType\|string $refType, int $refId): Handover` | Fetches handover for exact `(ref_type, ref_id)` |
| `verifyCode(RefType\|string $refType, int $refId, string $code, ?int $verifierId = null): bool` | Timing-safe check; returns `false` on mismatch, marks verified once on match, rejects reuse with `InvalidStateException` |

### Reference Conventions
- **Rental:** Use `RefType::Rental` with `rental_requests.id` consistently across `CoinService::hold/release/refund` and `HandoverService::createHandover/verifyCode`.
- **Purchase:** Use `RefType::Purchase` with `purchases.id` consistently across `CoinService::processPurchase/refundPurchase` and `HandoverService::createHandover/verifyCode`.

### Recommended Transaction Boundaries

```php
// Rental acceptance (M5 RentalService::respond)
$db->transaction(function () use ($coinService, $handoverService, $rentalRepo, $itemService, $req, $ownerId, $location, $date, $time) {
    $coinService->hold($req->getRenterId(), $req->getCost(), RefType::Rental, $req->getId());
    $handover = $handoverService->createHandover(RefType::Rental, $req->getId(), $location, $date, $time, $ownerId);
    $itemService->setStatus($req->getItemId(), ItemStatus::Reserved);
    $rentalRepo->updateStatus($req->getId(), RentalStatus::AwaitingHandover);
    return $handover;
});

// Purchase confirmation (M6 PurchaseService::buy)
$db->transaction(function () use ($coinService, $purchaseRepo, $itemService, $buyerId, $item) {
    $purchase = $purchaseRepo->save(new PurchaseTransaction(null, $item->getId(), $buyerId, $item->getOwnerId(), $item->getBuyPrice()));
    $coinService->processPurchase($buyerId, $item->getOwnerId(), $item->getBuyPrice(), $purchase->getId());
    $itemService->setStatus($item->getId(), ItemStatus::Reserved);
    return $purchase;
});
```

---

## 5. Open Decisions Flagged for Team Confirmation

| ID | Topic | Current Handling |
|---|---|---|
| TBD-01 | Initial coin balance | Configurable in `config/app.php` (`initial_coin_balance`, default `250`) |
| TBD-02 | Student-to-student coin transfer | Intentionally omitted from `CoinService` until approved |
| TBD-03 | Rental vs buy pricing fields | Separate `rent_price_per_day` and `buy_price` columns |
| TBD-04 | Rental coin timing | `hold` on owner accept, `release` on return confirm, `refund` on cancel/reject |
| TBD-07 | Handover code security | One-time verification implemented (`verified_at`, `verified_by`); expiry/retry limits remain optional |
