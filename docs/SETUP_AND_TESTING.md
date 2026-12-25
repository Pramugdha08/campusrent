# CampusRent Member 4 — Setup, Local Execution & Test Results

## 1. Local Setup (XAMPP / Apache / phpMyAdmin)

1. Copy the `campusrent/` folder into your XAMPP document root:
   - Windows: `C:\xampp\htdocs\campusrent`
   - Linux: `/opt/lampp/htdocs/campusrent`
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`).
4. Click **Import**, select `database/campusrent.sql`, and click **Go**.
   - Creates the `campusrent` database (`utf8mb4_unicode_ci`).
   - Creates all 9 InnoDB tables, foreign keys, unique constraints, indexes, CHECK constraints, and immutability/integrity triggers.
   - Seeds only the 8 reference item categories (no fake students, balances, or transactions).
5. Verify `config/database.php` (defaults match standard XAMPP: host `127.0.0.1`, port `3306`, db `campusrent`, user `root`, empty password).
6. If accessing under `http://localhost/campusrent/public`, set environment variable `CAMPUSRENT_BASE_URL=/campusrent/public` or update `'base_url'` in `config/app.php`.
7. Open in browser:
   - Overview: `http://localhost/campusrent/public/index.php`
   - Coin History: `http://localhost/campusrent/public/coins.php`
   - Campus Handovers: `http://localhost/campusrent/public/handover.php`

### Alternative: PHP Built-in Server (CLI)

```bash
cd campusrent
php -S 127.0.0.1:8080 -t public
```

### Configuration

All tunable values live in `config/app.php` (override via env vars if desired):
- `CAMPUSRENT_INITIAL_COINS` (default `250` — TBD-01)
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_CHARSET`

---

## 2. Running the Automated Test Suite

```bash
php tests/run_tests.php
```

The test suite imports `database/campusrent.sql` verbatim into a disposable database `campusrent_test`, verifies all M9/M7/M8 and shared domain model rules against real MariaDB/MySQL via PDO, and drops `campusrent_test` afterward — leaving `campusrent` clean.

---

## 3. Verified Test Results

**Environment:** PHP 8.3.6 · MariaDB 10.11.14 (InnoDB, utf8mb4_unicode_ci)  
**Syntax Check (`php -l`):** 45 / 45 PHP files — 0 syntax errors  
**Automated Suite:** **26 passed, 0 failed**  
**Rendered HTML View Checks:** **5 / 5 passed** (Coin History, Handover List code privacy, Renter detail shows code, Owner detail hides code & displays verify form, Schedule Handover form)

| Group | Verified Scenario | Result |
|---|---|---|
| Database | All 9 schema tables exist & 8 reference categories seeded | PASS |
| Database | PDO `ERRMODE_EXCEPTION` & `EMULATE_PREPARES = false` | PASS |
| Database | Unique `email` and unique `usn` enforced | PASS |
| Database | Foreign keys (`owner_id`, `category_id`) & `coin_balance >= 0` enforced | PASS |
| Database | Self-rent and self-purchase blocked by DB triggers | PASS |
| Database | Prepared statements resist SQL injection payload | PASS |
| Database | Transaction rollback & nested `SAVEPOINT` rollback | PASS |
| Coins | Optional `transfer()` intentionally omitted (TBD-02) | PASS |
| Coins | `grantInitialCoins()` credits 250 once & blocks duplicates | PASS |
| Coins | `coin_transactions` immutability triggers block `UPDATE` & `DELETE` | PASS |
| Coins | Unknown student & non-positive amounts rejected | PASS |
| Coins | `hold()` deducts balance, blocks duplicates & negative balance | PASS |
| Coins | `release()` credits owner once without double-debiting renter | PASS |
| Coins | `refund()` restores renter balance & blocks duplicate/release | PASS |
| Coins | `processPurchase()` executes atomic `BuyDebit` + `BuyCredit` | PASS |
| Coins | `refundPurchase()` reverses buyer/seller atomically | PASS |
| Coins | Total coin conservation invariant holds (750 = 3 × 250) | PASS |
| Coins | Paginated history & summary totals match ledger | PASS |
| Handover | `generateCode()` generates unique 6-char unambiguous codes | PASS |
| Handover | Validation rejects short location, past date, bad time, unknown ref | PASS |
| Handover | `createHandover()` stores details, blocks outsiders & duplicates | PASS |
| Handover | `getHandover()` works & list query omits secret `code` | PASS |
| Handover | Role-gated detail exposes code to renter/buyer only | PASS |
| Handover | `verifyCode()` rejects wrong, cross-transaction & unauthorized verifier | PASS |
| Handover | `verifyCode()` accepts matching code once & blocks reuse | PASS |
| Models | `Item`, `RentalRequest`, `PurchaseTransaction` status transitions | PASS |
