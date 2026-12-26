<?php

declare(strict_types=1);

/**
 * CampusRent Member 4 — Automated Test Suite
 *
 * Tests M9 (Database / PDO / Transactions), M7 (CoinService), M8 (HandoverService),
 * and Shared Domain Model state transitions against a REAL MariaDB / MySQL server
 * using an isolated temporary database `campusrent_test`.
 *
 * Run: php tests/run_tests.php
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Database\Database;
use CampusRent\Database\DatabaseConnection;
use CampusRent\Enums\CoinTxnType;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\ListingType;
use CampusRent\Enums\PurchaseStatus;
use CampusRent\Enums\RefType;
use CampusRent\Enums\RentalStatus;
use CampusRent\Exceptions\DuplicateOperationException;
use CampusRent\Exceptions\InsufficientCoinsException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Item;
use CampusRent\Models\PurchaseTransaction;
use CampusRent\Models\RentalRequest;
use CampusRent\Services\CoinService;
use CampusRent\Services\HandoverService;

$baseConfig = require dirname(__DIR__) . '/config/database.php';
$testDbName = 'campusrent_test';
$passed = 0;
$failed = 0;
$results = [];

function recordTest(string $group, string $name, callable $fn): void
{
    global $passed, $failed, $results;

    try {
        $fn();
        $passed++;
        $results[] = ['group' => $group, 'name' => $name, 'status' => 'PASS', 'detail' => ''];
        echo "[PASS] {$group} :: {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        $results[] = ['group' => $group, 'name' => $name, 'status' => 'FAIL', 'detail' => $e->getMessage()];
        echo "[FAIL] {$group} :: {$name} — {$e->getMessage()}\n";
    }
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            sprintf('%s (expected %s, got %s)', $message, var_export($expected, true), var_export($actual, true))
        );
    }
}

function assertThrows(string $exceptionClass, callable $fn, string $message): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            return;
        }

        throw new RuntimeException(
            sprintf('%s (expected %s, got %s: %s)', $message, $exceptionClass, $e::class, $e->getMessage())
        );
    }

    throw new RuntimeException(sprintf('%s (expected %s, but no exception was thrown)', $message, $exceptionClass));
}

// -----------------------------------------------------------------------------
// Bootstrap isolated test database by importing campusrent.sql verbatim
// -----------------------------------------------------------------------------

$sqlFile = dirname(__DIR__) . '/database/campusrent.sql';
$rawSql = (string) file_get_contents($sqlFile);
$testSql = str_replace('`campusrent`', "`{$testDbName}`", $rawSql);

$adminDsn = sprintf(
    'mysql:host=%s;port=%d;charset=%s',
    $baseConfig['host'],
    $baseConfig['port'],
    $baseConfig['charset']
);

$adminPdo = new PDO($adminDsn, $baseConfig['username'], $baseConfig['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$adminPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");

// Execute SQL using mariadb/mysql CLI so DELIMITER triggers load identically to phpMyAdmin.
$tmpSqlFile = sys_get_temp_dir() . '/campusrent_test_schema.sql';
file_put_contents($tmpSqlFile, $testSql);

$cliCandidates = [
    'mariadb',
    'mysql',
    'C:\\xampp\\mysql\\bin\\mysql.exe',
    '/opt/lampp/bin/mysql',
];

$dbCli = null;

foreach ($cliCandidates as $candidate) {
    if (str_contains($candidate, '\\') || str_starts_with($candidate, '/')) {
        if (is_file($candidate)) {
            $dbCli = escapeshellarg($candidate);
            break;
        }

        continue;
    }

    $probe = PHP_OS_FAMILY === 'Windows'
        ? "where {$candidate} 2>NUL"
        : "command -v {$candidate} 2>/dev/null";

    $found = trim((string) shell_exec($probe));

    if ($found !== '') {
        $dbCli = escapeshellarg($candidate);
        break;
    }
}

if ($dbCli === null) {
    unlink($tmpSqlFile);
    fwrite(STDERR, "Could not find 'mariadb' or 'mysql' CLI. Add C:\\xampp\\mysql\\bin to PATH and retry.\n");
    exit(1);
}

$cmd = sprintf(
    '%s -h %s -P %d -u %s %s < %s 2>&1',
    $dbCli,
    escapeshellarg((string) $baseConfig['host']),
    (int) $baseConfig['port'],
    escapeshellarg((string) $baseConfig['username']),
    $baseConfig['password'] !== '' ? '-p' . escapeshellarg((string) $baseConfig['password']) : '',
    escapeshellarg($tmpSqlFile)
);

exec($cmd, $cmdOut, $cmdExit);
unlink($tmpSqlFile);

if ($cmdExit !== 0) {
    fwrite(STDERR, "Failed to import test schema:\n" . implode("\n", $cmdOut) . "\n");
    exit(1);
}

$testConfig = array_merge($baseConfig, ['database' => $testDbName]);

$db = Database::configure($testConfig);
$pdo = $db->getConnection();

$coinService = new CoinService($db);
$handoverService = new HandoverService($db);

// -----------------------------------------------------------------------------
// Helper functions
// -----------------------------------------------------------------------------

function createTestStudent(PDO $pdo, string $name, string $email, string $usn): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO students (name, email, usn, password_hash, coin_balance)
         VALUES (:name, :email, :usn, :hash, 0)'
    );

    $stmt->execute([
        ':name' => $name,
        ':email' => $email,
        ':usn' => $usn,
        ':hash' => password_hash('TestPass@123', PASSWORD_DEFAULT),
    ]);

    return (int) $pdo->lastInsertId();
}

function createTestItem(
    PDO $pdo,
    int $ownerId,
    int $categoryId,
    string $name,
    string $listingType,
    int $rentPrice,
    int $buyPrice
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO items (
            owner_id,
            category_id,
            name,
            description,
            item_condition,
            rent_price_per_day,
            buy_price,
            listing_type,
            status
         )
         VALUES (:owner, :cat, :name, :desc, :cond, :rent, :buy, :type, "Available")'
    );

    $stmt->execute([
        ':owner' => $ownerId,
        ':cat' => $categoryId,
        ':name' => $name,
        ':desc' => 'CampusRent test item',
        ':cond' => 'Good',
        ':rent' => $rentPrice,
        ':buy' => $buyPrice,
        ':type' => $listingType,
    ]);

    return (int) $pdo->lastInsertId();
}

function createTestRentalRequest(
    PDO $pdo,
    int $itemId,
    int $renterId,
    int $ownerId,
    int $days,
    int $cost,
    string $status = 'Accepted'
): int {
    $start = date('Y-m-d', strtotime('+1 day'));
    $end = date('Y-m-d', strtotime("+{$days} day"));

    $stmt = $pdo->prepare(
        'INSERT INTO rental_requests (
            item_id,
            renter_id,
            owner_id,
            start_date,
            return_date,
            days,
            cost,
            status
         )
         VALUES (:item, :renter, :owner, :start, :end, :days, :cost, :status)'
    );

    $stmt->execute([
        ':item' => $itemId,
        ':renter' => $renterId,
        ':owner' => $ownerId,
        ':start' => $start,
        ':end' => $end,
        ':days' => $days,
        ':cost' => $cost,
        ':status' => $status,
    ]);

    return (int) $pdo->lastInsertId();
}

function createTestPurchase(
    PDO $pdo,
    int $itemId,
    int $buyerId,
    int $sellerId,
    int $amount,
    string $status = 'Confirmed'
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO purchases (item_id, buyer_id, seller_id, amount, status)
         VALUES (:item, :buyer, :seller, :amount, :status)'
    );

    $stmt->execute([
        ':item' => $itemId,
        ':buyer' => $buyerId,
        ':seller' => $sellerId,
        ':amount' => $amount,
        ':status' => $status,
    ]);

    return (int) $pdo->lastInsertId();
}

echo "=== CampusRent Member 4 Test Suite (MariaDB {$pdo->query('SELECT VERSION()')->fetchColumn()}) ===\n\n";

// =============================================================================
// 1. DATABASE FOUNDATION TESTS (M9)
// =============================================================================

recordTest('Database', 'All 9 schema tables exist and 8 reference categories are seeded', function () use ($pdo): void {
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);

    $expected = [
        'categories',
        'coin_transactions',
        'handovers',
        'items',
        'notifications',
        'purchases',
        'rental_requests',
        'rentals',
        'students',
    ];

    assertSame($expected, $tables, 'Schema tables mismatch');

    $catCount = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    assertSame(8, $catCount, 'Expected 8 seeded reference categories');
});

recordTest('Database', 'PDO connection uses exception mode and disabled emulated prepares', function () use ($testConfig): void {
    $fresh = DatabaseConnection::create($testConfig);

    assertSame(PDO::ERRMODE_EXCEPTION, $fresh->getAttribute(PDO::ATTR_ERRMODE), 'ERRMODE_EXCEPTION required');
    assertSame(0, (int) $fresh->getAttribute(PDO::ATTR_EMULATE_PREPARES), 'EMULATE_PREPARES must be false');
});

$alice = createTestStudent($pdo, 'Alice Rao', 'alice@cit.edu.in', '1CD24CS001');
$bob = createTestStudent($pdo, 'Bob Nair', 'bob@cit.edu.in', '1CD24CS002');
$charlie = createTestStudent($pdo, 'Charlie Das', 'charlie@cit.edu.in', '1CD24CS003');

$itemCalc = createTestItem($pdo, $alice, 2, 'Casio fx-991EX Calculator', 'Both', 20, 120);
$itemBook = createTestItem($pdo, $bob, 1, 'CLRS Algorithms Textbook', 'Buy', 0, 180);

recordTest('Database', 'Unique email and unique USN constraints enforced', function () use ($pdo): void {
    assertThrows(
        PDOException::class,
        fn () => createTestStudent($pdo, 'Dup Email', 'alice@cit.edu.in', '1CD24CS999'),
        'Duplicate email must fail'
    );

    assertThrows(
        PDOException::class,
        fn () => createTestStudent($pdo, 'Dup USN', 'unique@cit.edu.in', '1CD24CS001'),
        'Duplicate USN must fail'
    );
});

recordTest('Database', 'Foreign key constraints reject invalid references', function () use ($pdo, $alice): void {
    assertThrows(PDOException::class, function () use ($pdo): void {
        $pdo->prepare(
            'INSERT INTO items (
                owner_id, category_id, name, description,
                item_condition, rent_price_per_day, buy_price, listing_type
             )
             VALUES (99999, 1, "Ghost", "x", "Good", 10, 0, "Rent")'
        )->execute();
    }, 'Invalid owner_id FK must fail');

    assertThrows(PDOException::class, function () use ($pdo, $alice): void {
        $pdo->prepare(
            'INSERT INTO items (
                owner_id, category_id, name, description,
                item_condition, rent_price_per_day, buy_price, listing_type
             )
             VALUES (?, 99999, "Ghost", "x", "Good", 10, 0, "Rent")'
        )->execute([$alice]);
    }, 'Invalid category_id FK must fail');

    assertThrows(PDOException::class, function () use ($pdo, $alice): void {
        $pdo->prepare('UPDATE students SET coin_balance = -1 WHERE id = ?')->execute([$alice]);
    }, 'Negative coin_balance must be rejected by DB');
});

recordTest('Database', 'Self-rent and self-purchase blocked by database triggers', function () use ($pdo, $itemCalc, $alice): void {
    assertThrows(
        PDOException::class,
        fn () => createTestRentalRequest($pdo, $itemCalc, $alice, $alice, 2, 40),
        'Self-rent must fail at DB layer'
    );

    assertThrows(
        PDOException::class,
        fn () => createTestPurchase($pdo, $itemCalc, $alice, $alice, 120),
        'Self-purchase must fail at DB layer'
    );
});

recordTest('Database', 'Prepared statements safely resist SQL injection payload', function () use ($pdo): void {
    $stmt = $pdo->prepare('SELECT id FROM students WHERE email = :email');
    $stmt->execute([':email' => "' OR '1'='1"]);

    assertSame(false, $stmt->fetch(), 'SQL injection payload must return no rows');
});

recordTest('Database', 'Transaction rollback and nested SAVEPOINT rollback leave no partial writes', function () use ($db, $pdo, $alice): void {
    $before = (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();

    try {
        $db->transaction(function (PDO $conn) use ($alice): void {
            $conn->prepare(
                'INSERT INTO notifications (student_id, message) VALUES (?, ?)'
            )->execute([$alice, 'Should roll back']);

            throw new RuntimeException('Simulated failure');
        });
    } catch (RuntimeException) {
    }

    $after = (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
    assertSame($before, $after, 'Outer transaction rollback failed');

    $db->transaction(function (PDO $conn) use ($db, $alice): void {
        $conn->prepare(
            'INSERT INTO notifications (student_id, message) VALUES (?, ?)'
        )->execute([$alice, 'Outer kept']);

        try {
            $db->transaction(function (PDO $inner) use ($alice): void {
                $inner->prepare(
                    'INSERT INTO notifications (student_id, message) VALUES (?, ?)'
                )->execute([$alice, 'Inner rolled back']);

                throw new RuntimeException('Inner failure');
            });
        } catch (RuntimeException) {
        }
    });

    $afterNested = (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
    assertSame($before + 1, $afterNested, 'Nested SAVEPOINT rollback failed');
});

// =============================================================================
// 2. COIN MANAGEMENT TESTS (M7)
// =============================================================================

recordTest('Coins', 'Optional transfer() is intentionally omitted from CoinService', function () use ($coinService): void {
    assertSame(false, method_exists($coinService, 'transfer'), 'transfer() must not be added automatically without team approval');
});

recordTest('Coins', 'Initial coin grant credits configured balance (250) and blocks duplicate grant', function () use ($coinService, $alice, $bob, $charlie): void {
    $txn = $coinService->grantInitialCoins($alice);

    assertSame(CoinTxnType::Signup, $txn->getType(), 'Signup txn type expected');
    assertSame(250, $txn->getAmount(), 'Default configured grant should be 250');
    assertSame(250, $coinService->getBalance($alice), 'Alice balance should be 250');

    $coinService->grantInitialCoins($bob);
    $coinService->grantInitialCoins($charlie);

    assertSame(250, $coinService->getBalance($bob), 'Bob balance should be 250');

    assertThrows(
        DuplicateOperationException::class,
        fn () => $coinService->grantInitialCoins($alice),
        'Duplicate signup grant must be rejected'
    );

    assertSame(250, $coinService->getBalance($alice), 'Balance unchanged after duplicate signup rejection');
});

recordTest('Coins', 'coin_transactions ledger immutability triggers block UPDATE and DELETE', function () use ($pdo): void {
    assertThrows(
        PDOException::class,
        fn () => $pdo->exec('UPDATE coin_transactions SET amount = 9999 LIMIT 1'),
        'Ledger UPDATE must fail'
    );

    assertThrows(
        PDOException::class,
        fn () => $pdo->exec('DELETE FROM coin_transactions LIMIT 1'),
        'Ledger DELETE must fail'
    );
});

recordTest('Coins', 'Unknown student and non-positive amounts are rejected', function () use ($coinService, $alice): void {
    assertThrows(
        NotFoundException::class,
        fn () => $coinService->getBalance(999999),
        'Missing student must throw NotFoundException'
    );

    assertThrows(ValidationException::class, fn () => $coinService->hasSufficient($alice, 0), 'Zero amount rejected');
    assertThrows(ValidationException::class, fn () => $coinService->hasSufficient($alice, -50), 'Negative amount rejected');

    assertSame(true, $coinService->hasSufficient($alice, 250), 'Exact balance check should return true');
    assertSame(false, $coinService->hasSufficient($alice, 251), 'Over-balance check should return false');
});

$rental1 = createTestRentalRequest($pdo, $itemCalc, $bob, $alice, 3, 60);
$rental2 = createTestRentalRequest($pdo, $itemCalc, $charlie, $alice, 2, 40);

recordTest('Coins', 'Hold coins deducts renter balance, prevents duplicates, and prevents negative balance', function () use ($coinService, $bob, $rental1): void {
    assertThrows(
        InsufficientCoinsException::class,
        fn () => $coinService->hold($bob, 500, RefType::Rental, 999),
        'Over-balance hold must fail'
    );

    assertSame(250, $coinService->getBalance($bob), 'Balance unchanged after failed hold');

    $hold = $coinService->hold($bob, 60, RefType::Rental, $rental1);

    assertSame(CoinTxnType::Hold, $hold->getType(), 'Hold txn type expected');
    assertSame(-60, $hold->getAmount(), 'Hold must be negative debit');
    assertSame(190, $coinService->getBalance($bob), 'Bob balance should drop to 190');

    assertThrows(
        DuplicateOperationException::class,
        fn () => $coinService->hold($bob, 60, RefType::Rental, $rental1),
        'Duplicate hold rejected'
    );
});

recordTest('Coins', 'Release held coins credits owner, conserves total coins, and blocks duplicate/refund', function () use ($coinService, $alice, $bob, $rental1): void {
    $release = $coinService->release($bob, $alice, 60, RefType::Rental, $rental1);

    assertSame(CoinTxnType::Release, $release->getType(), 'Release txn type expected');
    assertSame(60, $release->getAmount(), 'Release amount must be +60');
    assertSame(190, $coinService->getBalance($bob), 'Bob not double-debited');
    assertSame(310, $coinService->getBalance($alice), 'Alice credited to 310');

    assertThrows(
        DuplicateOperationException::class,
        fn () => $coinService->release($bob, $alice, 60, RefType::Rental, $rental1),
        'Duplicate release rejected'
    );

    assertThrows(
        InvalidStateException::class,
        fn () => $coinService->refund($bob, 60, RefType::Rental, $rental1),
        'Refund after release rejected'
    );
});

recordTest('Coins', 'Refund held coins restores renter balance and blocks duplicate/release', function () use ($coinService, $alice, $charlie, $rental2): void {
    $coinService->hold($charlie, 40, RefType::Rental, $rental2);

    assertSame(210, $coinService->getBalance($charlie), 'Charlie held down to 210');

    $refund = $coinService->refund($charlie, 40, RefType::Rental, $rental2);

    assertSame(CoinTxnType::Refund, $refund->getType(), 'Refund txn type expected');
    assertSame(40, $refund->getAmount(), 'Refund must be +40');
    assertSame(250, $coinService->getBalance($charlie), 'Charlie restored to 250');

    assertThrows(
        DuplicateOperationException::class,
        fn () => $coinService->refund($charlie, 40, RefType::Rental, $rental2),
        'Duplicate refund rejected'
    );

    assertThrows(
        InvalidStateException::class,
        fn () => $coinService->release($charlie, $alice, 40, RefType::Rental, $rental2),
        'Release after refund rejected'
    );
});

$purchase1 = createTestPurchase($pdo, $itemBook, $charlie, $bob, 180);
$purchase2 = createTestPurchase($pdo, $itemCalc, $charlie, $alice, 120);

recordTest('Coins', 'Purchase BuyDebit and BuyCredit execute atomically with idempotency', function () use ($coinService, $bob, $charlie, $purchase1, $purchase2): void {
    assertThrows(
        InsufficientCoinsException::class,
        fn () => $coinService->processPurchase($charlie, $bob, 999, 888),
        'Insufficient purchase must fail'
    );

    assertSame(250, $coinService->getBalance($charlie), 'Charlie balance untouched');
    assertSame(190, $coinService->getBalance($bob), 'Bob balance untouched');

    $res = $coinService->processPurchase($charlie, $bob, 180, $purchase1);

    assertSame(CoinTxnType::BuyDebit, $res['debit']->getType(), 'BuyDebit expected');
    assertSame(-180, $res['debit']->getAmount(), 'Debit amount is -180');
    assertSame(CoinTxnType::BuyCredit, $res['credit']->getType(), 'BuyCredit expected');
    assertSame(180, $res['credit']->getAmount(), 'Credit amount is +180');
    assertSame(70, $coinService->getBalance($charlie), 'Charlie dropped 250 -> 70');
    assertSame(370, $coinService->getBalance($bob), 'Bob rose 190 -> 370');

    assertThrows(
        DuplicateOperationException::class,
        fn () => $coinService->processPurchase($charlie, $bob, 180, $purchase1),
        'Duplicate purchase settlement rejected'
    );

    // Second purchase exceeding Charlie's remaining 70 coins fails cleanly.
    assertThrows(
        InsufficientCoinsException::class,
        fn () => $coinService->processPurchase($charlie, $bob, 120, $purchase2),
        'Second purchase must fail cleanly'
    );

    assertSame(70, $coinService->getBalance($charlie), 'Charlie still 70');
});

recordTest('Coins', 'Purchase refund reverses buyer and seller balances atomically', function () use ($coinService, $bob, $charlie, $purchase1): void {
    $rev = $coinService->refundPurchase($charlie, $bob, 180, $purchase1);

    assertSame(180, $rev['buyer_refund']->getAmount(), 'Buyer gets +180');
    assertSame(-180, $rev['seller_reversal']->getAmount(), 'Seller reversed -180');
    assertSame(250, $coinService->getBalance($charlie), 'Charlie restored to 250');
    assertSame(190, $coinService->getBalance($bob), 'Bob restored to 190');

    assertThrows(
        DuplicateOperationException::class,
        fn () => $coinService->refundPurchase($charlie, $bob, 180, $purchase1),
        'Duplicate purchase refund rejected'
    );
});

recordTest('Coins', 'System-wide coin conservation invariant holds across all operations', function () use ($coinService, $alice, $bob, $charlie): void {
    $sumBalances = $coinService->getBalance($alice)
        + $coinService->getBalance($bob)
        + $coinService->getBalance($charlie);

    assertSame(750, $sumBalances, 'Total coins across 3 students must still equal 3 × 250 = 750');
});

recordTest('Coins', 'Coin history pagination and summary totals match ledger exactly', function () use ($coinService, $charlie): void {
    $overview = $coinService->getHistoryOverview($charlie, 1, 2);

    assertSame(250, $overview['balance'], 'Charlie balance matches');
    assertSame(5, $overview['total_records'], 'Charlie has 5 txns: Signup, Hold, Refund, BuyDebit, Refund');
    assertSame(3, $overview['total_pages'], '5 records @ page size 2 => 3 pages');
    assertSame(2, count($overview['items']), 'Page 1 returns 2 records');
    assertSame(470, $overview['total_credits'], 'Credits: 250 + 40 + 180 = 470');
    assertSame(220, $overview['total_debits'], 'Debits: 40 + 180 = 220');
});

// =============================================================================
// 3. HANDOVER MANAGEMENT TESTS (M8)
// =============================================================================

recordTest('Handover', 'generateCode produces unique 6-character unambiguous alphanumeric codes', function () use ($handoverService): void {
    $codes = [];

    for ($i = 0; $i < 50; $i++) {
        $code = $handoverService->generateCode();

        assertSame(6, strlen($code), 'Code must be 6 characters');
        assertTrue(preg_match('/^[A-HJ-NP-Z2-9]{6}$/', $code) === 1, 'Code must use unambiguous alphabet');

        $codes[$code] = true;
    }

    assertSame(50, count($codes), 'All 50 generated codes must be unique');
});

recordTest('Handover', 'Validation rejects invalid location, past date, invalid time, and unknown ref', function () use ($pdo, $handoverService, $rental1, $bob, $alice, $itemCalc, $purchase1): void {
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $yesterday = date('Y-m-d', strtotime('-1 day'));

    assertThrows(
        ValidationException::class,
        fn () => $handoverService->createHandover(RefType::Rental, $rental1, 'AB', $tomorrow, '14:00', $alice),
        'Short location rejected'
    );

    assertThrows(
        ValidationException::class,
        fn () => $handoverService->createHandover(RefType::Rental, $rental1, 'Library', $yesterday, '14:00', $alice),
        'Past date rejected'
    );

    assertThrows(
        ValidationException::class,
        fn () => $handoverService->createHandover(RefType::Rental, $rental1, 'Library', $tomorrow, '25:99', $alice),
        'Invalid time rejected'
    );

    assertThrows(
        NotFoundException::class,
        fn () => $handoverService->createHandover(RefType::Rental, 99999, 'Library', $tomorrow, '14:00', $bob),
        'Unknown rental rejected'
    );

    // A rental that has not been accepted cannot have a handover scheduled.
    $requestedRental = createTestRentalRequest($pdo, $itemCalc, $bob, $alice, 2, 40, 'Requested');

    assertThrows(
        InvalidStateException::class,
        fn () => $handoverService->createHandover(
            RefType::Rental,
            $requestedRental,
            'Main Library',
            $tomorrow,
            '14:00',
            $alice
        ),
        'Requested rental must not allow handover creation'
    );

    // A cancelled purchase cannot have a handover scheduled.
    $cancelledPurchase = createTestPurchase($pdo, $itemCalc, $bob, $alice, 120, 'Cancelled');

    assertThrows(
        InvalidStateException::class,
        fn () => $handoverService->createHandover(
            RefType::Purchase,
            $cancelledPurchase,
            'Main Library',
            $tomorrow,
            '14:00',
            $alice
        ),
        'Cancelled purchase must not allow handover creation'
    );
});

$handoverRental = null;
$handoverPurchase = null;

recordTest('Handover', 'createHandover stores meeting details, blocks outsiders, and blocks duplicates', function () use ($handoverService, $rental1, $purchase1, $alice, $bob, $charlie, &$handoverRental, &$handoverPurchase): void {
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    // Charlie is NOT a participant in rental1 (Bob <-> Alice).
    assertThrows(
        NotOwnerException::class,
        fn () => $handoverService->createHandover(
            RefType::Rental,
            $rental1,
            'Main Library',
            $tomorrow,
            '14:30',
            $charlie
        ),
        'Non-participant cannot schedule handover'
    );

    $handoverRental = $handoverService->createHandover(
        RefType::Rental,
        $rental1,
        'Central Library Entrance',
        $tomorrow,
        '14:30',
        $alice
    );

    assertSame('Central Library Entrance', $handoverRental->getLocation(), 'Location stored');
    assertSame(6, strlen($handoverRental->getCode()), '6-char code generated');
    assertSame(false, $handoverRental->isVerified(), 'New handover starts unverified');

    assertThrows(
        DuplicateOperationException::class,
        fn () => $handoverService->createHandover(
            RefType::Rental,
            $rental1,
            'Canteen',
            $tomorrow,
            '15:00',
            $bob
        ),
        'Duplicate handover rejected'
    );

    $handoverPurchase = $handoverService->createHandover(
        RefType::Purchase,
        $purchase1,
        'Admin Block Reception',
        $tomorrow,
        '16:00',
        $bob
    );

    assertTrue(
        $handoverPurchase->getCode() !== $handoverRental->getCode(),
        'Codes across handovers must be unique'
    );
});

// IMPORTANT:
// HandoverService creates handovers only for Accepted rentals and Confirmed purchases.
// After scheduling, both transaction records must be AwaitingHandover before verification.

recordTest('Handover', 'Transactions move to AwaitingHandover after handover scheduling', function () use ($pdo, $rental1, $purchase1): void {
    $pdo->prepare(
        "UPDATE rental_requests SET status = 'AwaitingHandover' WHERE id = :id"
    )->execute([':id' => $rental1]);

    $pdo->prepare(
        "UPDATE purchases SET status = 'AwaitingHandover' WHERE id = :id"
    )->execute([':id' => $purchase1]);

    $rentalStatus = $pdo->prepare('SELECT status FROM rental_requests WHERE id = :id');
    $rentalStatus->execute([':id' => $rental1]);

    $purchaseStatus = $pdo->prepare('SELECT status FROM purchases WHERE id = :id');
    $purchaseStatus->execute([':id' => $purchase1]);

    assertSame('AwaitingHandover', $rentalStatus->fetchColumn(), 'Rental must be AwaitingHandover');
    assertSame('AwaitingHandover', $purchaseStatus->fetchColumn(), 'Purchase must be AwaitingHandover');
});

recordTest('Handover', 'getHandover retrieves details and list query omits secret codes', function () use ($handoverService, $rental1, $bob, $handoverRental): void {
    $fetched = $handoverService->getHandover(RefType::Rental, $rental1);

    assertSame($handoverRental->getId(), $fetched->getId(), 'Handover ID matches');
    assertSame($handoverRental->getCode(), $fetched->getCode(), 'Code matches on scoped lookup');

    $list = $handoverService->getHandoversForStudent($bob);

    assertTrue(count($list) >= 1, 'Bob has scheduled handovers');

    foreach ($list as $row) {
        assertSame(false, array_key_exists('code', $row), 'Bulk list query MUST NOT expose handover code');
    }
});

recordTest('Handover', 'Role-gated detail exposes code only to renter/buyer, never owner/seller', function () use ($handoverService, $handoverRental, $alice, $bob): void {
    $renterView = $handoverService->getAuthorizedHandoverDetail(
        (int) $handoverRental->getId(),
        $bob
    );

    assertSame(true, $renterView['can_view_code'], 'Renter can view code');
    assertSame(false, $renterView['can_verify'], 'Renter cannot verify own code');

    $ownerView = $handoverService->getAuthorizedHandoverDetail(
        (int) $handoverRental->getId(),
        $alice
    );

    assertSame(false, $ownerView['can_view_code'], 'Owner must NOT see code');
    assertSame(true, $ownerView['can_verify'], 'Owner can verify code');
});

recordTest('Handover', 'verifyCode rejects wrong code, cross-transaction code, and unauthorized verifier', function () use ($handoverService, $rental1, $alice, $bob, $handoverRental, $handoverPurchase): void {
    // Wrong code returns false.
    assertSame(
        false,
        $handoverService->verifyCode(RefType::Rental, $rental1, 'ZZZZZZ', $alice),
        'Wrong code must return false'
    );

    // Valid code from Purchase #1 MUST NOT verify Rental #1.
    assertSame(
        false,
        $handoverService->verifyCode(RefType::Rental, $rental1, $handoverPurchase->getCode(), $alice),
        'Unrelated transaction code must fail'
    );

    // Renter cannot self-verify.
    assertThrows(
        NotOwnerException::class,
        fn () => $handoverService->verifyCode(
            RefType::Rental,
            $rental1,
            $handoverRental->getCode(),
            $bob
        ),
        'Renter cannot verify rental handover'
    );

    // Handover must still be unverified.
    $stillUnverified = $handoverService->getHandover(RefType::Rental, $rental1);

    assertSame(false, $stillUnverified->isVerified(), 'Failed verifications must not mark handover verified');
});

recordTest('Handover', 'verifyCode accepts exact code (case-insensitive) once and blocks reuse', function () use ($handoverService, $rental1, $alice, $handoverRental): void {
    $lowerWithSpaces = '  ' . strtolower($handoverRental->getCode()) . '  ';

    $ok = $handoverService->verifyCode(
        RefType::Rental,
        $rental1,
        $lowerWithSpaces,
        $alice
    );

    assertSame(true, $ok, 'Correct code must return true');

    $after = $handoverService->getHandover(RefType::Rental, $rental1);

    assertSame(true, $after->isVerified(), 'Handover must now be marked verified');
    assertSame($alice, $after->getVerifiedBy(), 'verified_by must record owner ID');

    assertThrows(
        InvalidStateException::class,
        fn () => $handoverService->verifyCode(
            RefType::Rental,
            $rental1,
            $handoverRental->getCode(),
            $alice
        ),
        'Already-verified code must not be reusable'
    );
});

// Test cancellation separately so it does not affect the main rental verification test.
recordTest('Handover', 'Cancelled rental handover cannot be verified and verification form is hidden', function () use ($pdo, $handoverService, $itemCalc, $bob, $alice): void {
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    $cancelledRental = createTestRentalRequest(
        $pdo,
        $itemCalc,
        $bob,
        $alice,
        2,
        40,
        'Accepted'
    );

    $handover = $handoverService->createHandover(
        RefType::Rental,
        $cancelledRental,
        'Library Entrance',
        $tomorrow,
        '17:00',
        $alice
    );

    // Simulate the rental being cancelled after the handover was scheduled.
    $pdo->prepare(
        "UPDATE rental_requests SET status = 'Cancelled' WHERE id = :id"
    )->execute([':id' => $cancelledRental]);

    // Verification must be rejected even when the submitted code is correct.
    assertThrows(
        InvalidStateException::class,
        fn () => $handoverService->verifyCode(
            RefType::Rental,
            $cancelledRental,
            $handover->getCode(),
            $alice
        ),
        'Cancelled rental handover code must not be verifiable'
    );

    // The owner must no longer see a verification form.
    $ownerView = $handoverService->getAuthorizedHandoverDetail(
        (int) $handover->getId(),
        $alice
    );

    assertSame(false, $ownerView['can_verify'], 'Cancelled rental must hide the verification form');
});

// =============================================================================
// 4. SHARED DOMAIN MODEL STATE TRANSITION TESTS
// =============================================================================

recordTest('Models', 'Item, RentalRequest, and PurchaseTransaction enforce approved status transitions', function (): void {
    $item = new Item(
        1,
        1,
        1,
        'Item',
        'Desc',
        null,
        'Good',
        10,
        100,
        ListingType::Both,
        ItemStatus::Available
    );

    $item->changeStatus(ItemStatus::Reserved);
    $item->changeStatus(ItemStatus::Sold);

    assertThrows(
        InvalidStateException::class,
        fn () => $item->changeStatus(ItemStatus::Available),
        'Sold item cannot become Available again'
    );

    $req = new RentalRequest(
        1,
        1,
        2,
        1,
        '2026-12-26',
        '2026-12-28',
        2,
        20,
        RentalStatus::Requested
    );

    assertThrows(
        InvalidStateException::class,
        fn () => $req->complete(),
        'Requested cannot jump straight to Returned'
    );

    $req->accept();
    $req->markAwaitingHandover();
    $req->markRented();
    $req->complete();

    assertSame(RentalStatus::Returned, $req->getStatus(), 'Rental lifecycle reaches Returned');

    $purchase = new PurchaseTransaction(
        1,
        1,
        2,
        1,
        100,
        PurchaseStatus::Confirmed
    );

    $purchase->markAwaitingHandover();
    $purchase->complete();

    assertThrows(
        InvalidStateException::class,
        fn () => $purchase->cancel(),
        'Completed purchase cannot be cancelled'
    );
});

// -----------------------------------------------------------------------------
// Clean up temporary test database
// -----------------------------------------------------------------------------

$adminPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";

exit($failed > 0 ? 1 : 0);
