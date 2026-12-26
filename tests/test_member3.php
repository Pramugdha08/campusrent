<?php

declare(strict_types=1);

/**
 * CampusRent Member 3 — End-to-End Automated Test Suite (M5 Rental & M6 Purchase)
 *
 * Uses an isolated disposable database `campusrent_member3_test` imported verbatim
 * from `database/campusrent.sql` and dropped in a finally block afterward.
 * NEVER modifies or deletes real data in `campusrent`.
 *
 * Run: C:\php83\php.exe tests\test_member3.php
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';
// Note: munmun-rental-purchase's bootstrap.php does not preload Contracts.php yet
// (fixed on origin/integration/member1-auth commit 654d73a). Required here strictly
// for standalone execution without modifying production bootstrap.php.
require_once dirname(__DIR__) . '/src/Repositories/Contracts.php';

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\PurchaseStatus;
use CampusRent\Enums\RefType;
use CampusRent\Enums\RentalStatus;
use CampusRent\Exceptions\DuplicateOperationException;
use CampusRent\Exceptions\InsufficientCoinsException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\ItemLockedException;
use CampusRent\Exceptions\ItemUnavailableException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\OverlapException;
use CampusRent\Exceptions\SelfBuyException;
use CampusRent\Exceptions\SelfRentException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Item;
use CampusRent\Repositories\ItemRepository;
use CampusRent\Repositories\ItemRepositoryInterface;
use CampusRent\Repositories\PurchaseRepository;
use CampusRent\Repositories\RentalRepository;
use CampusRent\Services\CoinService;
use CampusRent\Services\HandoverService;
use CampusRent\Services\PurchaseService;
use CampusRent\Services\RentalService;

$baseConfig = require dirname(__DIR__) . '/config/database.php';
$testDbName = 'campusrent_member3_test';
$passed = 0;
$failed = 0;

function recordTest(string $group, string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$group} :: {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$group} :: {$name} — " . $e::class . ": {$e->getMessage()}\n";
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

function createStudent(PDO $pdo, CoinService $coins, string $name, string $email, string $usn): int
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
    $id = (int) $pdo->lastInsertId();
    $coins->grantInitialCoins($id);
    return $id;
}

function createItem(PDO $pdo, int $ownerId, string $name, string $listingType, int $rentPrice, int $buyPrice, int $categoryId = 1): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO items (owner_id, category_id, name, description, item_condition, rent_price_per_day, buy_price, listing_type, status)
         VALUES (:owner, :cat, :name, :desc, :cond, :rent, :buy, :type, "Available")'
    );
    $stmt->execute([
        ':owner' => $ownerId,
        ':cat' => $categoryId,
        ':name' => $name,
        ':desc' => 'Isolated M3 test item',
        ':cond' => 'Good',
        ':rent' => $rentPrice,
        ':buy' => $buyPrice,
        ':type' => $listingType,
    ]);
    return (int) $pdo->lastInsertId();
}

function renderViewToString(string $viewRelPath, array $vars): string
{
    $csrfToken = str_repeat('a', 64);
    extract($vars, EXTR_SKIP);
    ob_start();
    require dirname(__DIR__) . '/public/views/' . $viewRelPath;
    return (string) ob_get_clean();
}

// -----------------------------------------------------------------------------
// Bootstrap isolated disposable database
// -----------------------------------------------------------------------------
$sqlFile = dirname(__DIR__) . '/database/campusrent.sql';
$testSql = str_replace('`campusrent`', "`{$testDbName}`", (string) file_get_contents($sqlFile));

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

$tmpSqlFile = sys_get_temp_dir() . '/campusrent_member3_test_schema.sql';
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
    $probe = PHP_OS_FAMILY === 'Windows' ? "where {$candidate} 2>NUL" : "command -v {$candidate} 2>/dev/null";
    if (trim((string) shell_exec($probe)) !== '') {
        $dbCli = escapeshellarg($candidate);
        break;
    }
}
if ($dbCli === null) {
    @unlink($tmpSqlFile);
    fwrite(STDERR, "Could not find 'mariadb' or 'mysql' CLI.\n");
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
@unlink($tmpSqlFile);
if ($cmdExit !== 0) {
    fwrite(STDERR, "Failed to import test schema:\n" . implode("\n", $cmdOut) . "\n");
    exit(1);
}

try {
    $testConfig = array_merge($baseConfig, ['database' => $testDbName]);
    $db = Database::configure($testConfig);
    $pdo = $db->getConnection();

    $itemRepo = new ItemRepository($db);
    $rentalRepo = new RentalRepository($db);
    $purchaseRepo = new PurchaseRepository($db);
    $coinService = new CoinService($db);
    $handoverService = new HandoverService($db);
    $rentalService = new RentalService($db, $rentalRepo, $itemRepo, $coinService, $handoverService);
    $purchaseService = new PurchaseService($db, $purchaseRepo, $itemRepo, $coinService, $handoverService);

    $alice = createStudent($pdo, $coinService, 'Alice Owner', 'alice.m3@campus.edu', '1CD24CS001');
    $bob = createStudent($pdo, $coinService, 'Bob Renter', 'bob.m3@campus.edu', '1CD24CS002');
    $charlie = createStudent($pdo, $coinService, 'Charlie Outsider', 'charlie.m3@campus.edu', '1CD24CS003');
    $dave = createStudent($pdo, $coinService, 'Dave Second', 'dave.m3@campus.edu', '1CD24CS004');

    $today = date('Y-m-d');
    $d1 = date('Y-m-d', strtotime('+1 day'));
    $d2 = date('Y-m-d', strtotime('+2 day'));
    $d3 = date('Y-m-d', strtotime('+3 day'));
    $d4 = date('Y-m-d', strtotime('+4 day'));
    $yesterday = date('Y-m-d', strtotime('-1 day'));

    echo "=== CampusRent Member 3 End-to-End Test Suite (PHP " . PHP_VERSION . ", MariaDB {$pdo->query('SELECT VERSION()')->fetchColumn()}) ===\n\n";

    // -------------------------------------------------------------------------
    // 1. Rental request creation & validation
    // -------------------------------------------------------------------------
    $calcItem = createItem($pdo, $alice, 'Casio FX-991EX', 'Rent', 20, 0, 2);
    $buyOnlyItem = createItem($pdo, $alice, 'CLRS Textbook', 'Buy', 0, 120, 1);
    $bothItem = createItem($pdo, $alice, 'Arduino Starter Kit', 'Both', 30, 150, 3);
    $expensiveItem = createItem($pdo, $alice, 'DSLR Camera', 'Rent', 500, 0, 8);

    recordTest('RentalCreate', 'Creates inclusive rental request without deducting coins', function () use ($rentalService, $coinService, $calcItem, $alice, $bob, $d1, $d3): void {
        $reqSame = $rentalService->createRequest($calcItem, $bob, $d1, $d1);
        assertSame(1, $reqSame->getDays(), 'Same-day rental must count as 1 inclusive day');
        assertSame(20, $reqSame->getCost(), '1 day * 20 coins = 20');
        assertSame(RentalStatus::Requested, $reqSame->getStatus(), 'Initial status must be Requested');
        assertSame($alice, $reqSame->getOwnerId(), 'Owner ID matches item owner');
        assertSame(250, $coinService->getBalance($bob), 'No coins deducted on request creation');

        $reqThree = $rentalService->createRequest($calcItem, $bob, $d1, $d3);
        assertSame(3, $reqThree->getDays(), 'd1..d3 inclusive must count as 3 days');
        assertSame(60, $reqThree->getCost(), '3 days * 20 coins = 60');
    });

    recordTest('RentalCreate', 'Rejects self-rent, buy-only item, bad dates, and insufficient coins', function () use ($rentalService, $calcItem, $buyOnlyItem, $expensiveItem, $alice, $bob, $d1, $d2, $yesterday): void {
        assertThrows(SelfRentException::class, fn () => $rentalService->createRequest($calcItem, $alice, $d1, $d2), 'Owner cannot rent own item');
        assertThrows(ItemUnavailableException::class, fn () => $rentalService->createRequest($buyOnlyItem, $bob, $d1, $d2), 'Buy-only item cannot be rented');
        assertThrows(ValidationException::class, fn () => $rentalService->createRequest($calcItem, $bob, $yesterday, $d1), 'Past start date rejected');
        assertThrows(ValidationException::class, fn () => $rentalService->createRequest($calcItem, $bob, $d2, $d1), 'Return before start rejected');
        assertThrows(ValidationException::class, fn () => $rentalService->createRequest($calcItem, $bob, '2026-13-45', $d1), 'Invalid calendar date rejected');
        assertThrows(InsufficientCoinsException::class, fn () => $rentalService->createRequest($expensiveItem, $bob, $d1, $d1), 'Insufficient coins rejected');
    });

    // -------------------------------------------------------------------------
    // 2. Acceptance, rejection, partial handover rejection & rollback
    // -------------------------------------------------------------------------
    recordTest('RentalAccept', 'Rejects partial handover details without holding coins or reserving item', function () use ($rentalService, $itemRepo, $coinService, $alice, $bob, $d1, $d2): void {
        $item = createItem($pdo = Database::getInstance()->getConnection(), $alice, 'Partial Test Item', 'Rent', 15, 0);
        $req = $rentalService->createRequest($item, $bob, $d1, $d2);

        assertThrows(ValidationException::class, fn () => $rentalService->acceptRequest((int) $req->getId(), $alice, 'Library', null, null), 'Location only rejected');
        assertThrows(ValidationException::class, fn () => $rentalService->acceptRequest((int) $req->getId(), $alice, 'Library', $d1, ''), 'Missing time rejected');

        assertSame(RentalStatus::Requested, $rentalService->getRequest((int) $req->getId())->getStatus(), 'Request stays Requested');
        assertSame(ItemStatus::Available, $itemRepo->findById($item)->getStatus(), 'Item stays Available');
        assertSame(250, $coinService->getBalance($bob), 'No coins held');
    });

    recordTest('RentalAccept', 'Rolls back hold and reservation when atomic handover validation fails', function () use ($rentalService, $rentalRepo, $itemRepo, $coinService, $alice, $bob, $d1, $d2, $yesterday): void {
        $item = createItem(Database::getInstance()->getConnection(), $alice, 'Rollback Accept Item', 'Rent', 25, 0);
        $req = $rentalService->createRequest($item, $bob, $d1, $d2);

        assertThrows(ValidationException::class, fn () => $rentalService->acceptRequest((int) $req->getId(), $alice, 'Library Gate', $yesterday, '14:00'), 'Past handover date must fail');

        assertSame(250, $coinService->getBalance($bob), 'Renter balance rolled back completely');
        assertSame([], $coinService->getTransactionsByReference(RefType::Rental, (int) $req->getId()), 'No Hold ledger row persisted');
        assertSame(null, $rentalRepo->findRentalByRequestId((int) $req->getId()), 'No rentals row persisted');
        assertSame(RentalStatus::Requested, $rentalService->getRequest((int) $req->getId())->getStatus(), 'Request rolled back to Requested');
        assertSame(ItemStatus::Available, $itemRepo->findById($item)->getStatus(), 'Item rolled back to Available');
    });

    recordTest('RentalReject', 'Owner rejects Requested rental cleanly; non-owner blocked', function () use ($rentalService, $itemRepo, $coinService, $alice, $bob, $charlie, $d1, $d2): void {
        $item = createItem(Database::getInstance()->getConnection(), $alice, 'Reject Test Item', 'Rent', 20, 0);
        $req = $rentalService->createRequest($item, $bob, $d1, $d2);

        assertThrows(NotOwnerException::class, fn () => $rentalService->rejectRequest((int) $req->getId(), $charlie), 'Outsider cannot reject');
        assertThrows(NotOwnerException::class, fn () => $rentalService->rejectRequest((int) $req->getId(), $bob), 'Renter cannot reject');

        $rejected = $rentalService->rejectRequest((int) $req->getId(), $alice);
        assertSame(RentalStatus::Rejected, $rejected->getStatus(), 'Status becomes Rejected');
        assertSame(ItemStatus::Available, $itemRepo->findById($item)->getStatus(), 'Item remains Available');
        assertSame(250, $coinService->getBalance($bob), 'No coins charged');
        assertThrows(InvalidStateException::class, fn () => $rentalService->acceptRequest((int) $req->getId(), $alice), 'Cannot accept rejected request');
    });

    // -------------------------------------------------------------------------
    // 3. Duplicate / overlapping requests
    // -------------------------------------------------------------------------
    recordTest('RentalOverlap', 'Blocks conflicting acceptance and finds overlapping active rentals', function () use ($rentalService, $rentalRepo, $coinService, $itemRepo, $alice, $bob, $dave, $d1, $d2, $d3, $d4): void {
        $item = createItem(Database::getInstance()->getConnection(), $alice, 'Overlap Test Item', 'Rent', 10, 0);
        $reqA = $rentalService->createRequest($item, $bob, $d1, $d3);
        $reqB = $rentalService->createRequest($item, $dave, $d2, $d4);

        // Both are Requested, so findOverlapping() must NOT include them
        assertSame([], $rentalRepo->findOverlapping($item, $d1, $d4), 'Requested rentals excluded from overlap check');

        $rentalService->acceptRequest((int) $reqA->getId(), $alice);
        assertSame(1, count($rentalRepo->findOverlapping($item, $d2, $d4)), 'Accepted rental blocks overlapping range');
        assertSame([], $rentalRepo->findOverlapping($item, $d4, $d4), 'Non-overlapping date is clear');

        assertThrows(ItemLockedException::class, fn () => $rentalService->acceptRequest((int) $reqB->getId(), $alice), 'Conflicting request cannot be accepted');
        assertThrows(ItemLockedException::class, fn () => $rentalService->createRequest($item, $dave, $d1, $d2), 'Cannot create request for Reserved item');

        // Cleanly cancel reqA so Bob returns to 250 coins
        $rentalService->cancelRequest((int) $reqA->getId(), $bob);
        assertSame(250, $coinService->getBalance($bob), 'Bob refunded after cancellation');
        assertSame(ItemStatus::Available, $itemRepo->findById($item)->getStatus(), 'Item freed after cancellation');
    });

    // -------------------------------------------------------------------------
    // 4. Rental cancellation & refunds
    // -------------------------------------------------------------------------
    recordTest('RentalCancel', 'Handles Requested, Accepted, and AwaitingHandover cancellation with proper refunds', function () use ($rentalService, $itemRepo, $coinService, $alice, $bob, $charlie, $d1, $d2): void {
        $item = createItem(Database::getInstance()->getConnection(), $alice, 'Cancel Test Item', 'Rent', 20, 0);

        // Cancel Requested (renter allowed, owner must reject)
        $r1 = $rentalService->createRequest($item, $bob, $d1, $d1);
        assertThrows(NotOwnerException::class, fn () => $rentalService->cancelRequest((int) $r1->getId(), $alice), 'Owner cannot cancel Requested');
        assertThrows(NotOwnerException::class, fn () => $rentalService->cancelRequest((int) $r1->getId(), $charlie), 'Outsider cannot cancel');
        $rentalService->cancelRequest((int) $r1->getId(), $bob);
        assertSame(RentalStatus::Cancelled, $rentalService->getRequest((int) $r1->getId())->getStatus(), 'Requested cancelled');
        assertSame(250, $coinService->getBalance($bob), 'No refund needed for Requested cancel');

        // Owner cancels AwaitingHandover -> full refund + item Available
        $r2 = $rentalService->createRequest($item, $bob, $d1, $d2);
        $rentalService->acceptRequest((int) $r2->getId(), $alice, 'Main Gate', $d1, '10:30');
        assertSame(210, $coinService->getBalance($bob), '40 coins held on accept');
        assertSame(ItemStatus::Reserved, $itemRepo->findById($item)->getStatus(), 'Item Reserved');

        $rentalService->cancelRequest((int) $r2->getId(), $alice);
        assertSame(RentalStatus::Cancelled, $rentalService->getRequest((int) $r2->getId())->getStatus(), 'AwaitingHandover cancelled');
        assertSame(250, $coinService->getBalance($bob), 'Full 40 coin refund restored Bob balance');
        assertSame(ItemStatus::Available, $itemRepo->findById($item)->getStatus(), 'Item restored to Available');
        assertThrows(InvalidStateException::class, fn () => $rentalService->cancelRequest((int) $r2->getId(), $bob), 'Double cancel rejected');
    });

    // -------------------------------------------------------------------------
    // 5. Full Rental Handover + Two-Step Return Lifecycle
    // -------------------------------------------------------------------------
    $lifecycleHandover = null;
    $lifecycleReqId = null;

    recordTest('RentalLifecycle', 'Schedules handover, rejects wrong code, verifies once, runs two-step return & releases coins', function () use ($rentalService, $itemRepo, $coinService, $alice, $bob, $charlie, $d1, $d2, &$lifecycleHandover, &$lifecycleReqId): void {
        $item = createItem(Database::getInstance()->getConnection(), $alice, 'Lifecycle Drafting Kit', 'Rent', 30, 0, 5);
        $req = $rentalService->createRequest($item, $bob, $d1, $d2); // 2 days * 30 = 60
        $lifecycleReqId = (int) $req->getId();

        // Accept without handover first
        $accepted = $rentalService->acceptRequest($lifecycleReqId, $alice);
        assertSame(RentalStatus::Accepted, $accepted['request']->getStatus(), 'Status is Accepted');
        assertSame(null, $accepted['handover'], 'No handover yet');
        assertSame(190, $coinService->getBalance($bob), '60 coins held');
        assertSame(250, $coinService->getBalance($alice), 'Owner not credited yet');

        // Schedule handover by renter (blank field rejected)
        assertThrows(ValidationException::class, fn () => $rentalService->scheduleHandover($lifecycleReqId, $bob, '', $d1, '12:00'), 'Blank location rejected');
        $scheduled = $rentalService->scheduleHandover($lifecycleReqId, $bob, 'Central Library', $d1, '12:00');
        $handover = $scheduled['handover'];
        $lifecycleHandover = $handover;
        assertSame(RentalStatus::AwaitingHandover, $scheduled['request']->getStatus(), 'Status is AwaitingHandover');
        assertSame((int) $handover->getId(), $scheduled['rental']->getHandoverId(), 'rentals.handover_id linked');
        assertThrows(InvalidStateException::class, fn () => $rentalService->scheduleHandover($lifecycleReqId, $alice, 'Canteen', $d1, '15:00'), 'Duplicate handover blocked');

        // Privacy checks
        $renterDetails = $rentalService->getRentalDetails($lifecycleReqId, $bob);
        $ownerDetails = $rentalService->getRentalDetails($lifecycleReqId, $alice);
        assertSame(true, $renterDetails['can_view_code'], 'Renter can view code');
        assertSame(false, $ownerDetails['can_view_code'], 'Owner cannot view code');
        assertThrows(NotOwnerException::class, fn () => $rentalService->getRentalDetails($lifecycleReqId, $charlie), 'Outsider blocked');

        // Wrong code -> verified = false, no state change
        $badVerify = $rentalService->confirmHandover($lifecycleReqId, $alice, 'ZZZZZZ');
        assertSame(false, $badVerify['verified'], 'Wrong code returns false');
        assertSame(RentalStatus::AwaitingHandover, $rentalService->getRequest($lifecycleReqId)->getStatus(), 'Status unchanged on wrong code');
        assertSame(ItemStatus::Reserved, $itemRepo->findById($item)->getStatus(), 'Item still Reserved');

        // Renter cannot self-verify
        assertThrows(NotOwnerException::class, fn () => $rentalService->confirmHandover($lifecycleReqId, $bob, $handover->getCode()), 'Renter cannot verify');

        // Owner verifies valid code (case-insensitive)
        $goodVerify = $rentalService->confirmHandover($lifecycleReqId, $alice, ' ' . strtolower($handover->getCode()) . ' ');
        assertSame(true, $goodVerify['verified'], 'Valid code verified');
        assertSame(RentalStatus::Rented, $goodVerify['request']->getStatus(), 'Status is Rented');
        assertTrue($goodVerify['rental']->getHandedOverAt() !== null, 'handed_over_at recorded');
        assertSame(ItemStatus::Rented, $itemRepo->findById($item)->getStatus(), 'Item is Rented');

        // Code reuse blocked
        assertThrows(InvalidStateException::class, fn () => $rentalService->confirmHandover($lifecycleReqId, $alice, $handover->getCode()), 'Already-verified code blocked');

        // Two-step return: owner cannot confirm before renter marks returned
        assertThrows(InvalidStateException::class, fn () => $rentalService->confirmReturn($lifecycleReqId, $alice), 'Owner cannot skip renter markReturned');
        assertThrows(NotOwnerException::class, fn () => $rentalService->markReturned($lifecycleReqId, $alice), 'Owner cannot call markReturned');

        // Step 1: Renter marks returned
        $marked = $rentalService->markReturned($lifecycleReqId, $bob);
        $markedAt = $marked['rental']->getReturnedAt();
        assertTrue($markedAt !== null, 'returned_at set');
        assertSame(false, $marked['rental']->isReturned(), 'return_confirmed still false');
        assertSame(RentalStatus::Rented, $marked['request']->getStatus(), 'Status remains Rented until owner confirms');
        assertSame(250, $coinService->getBalance($alice), 'Owner NOT credited before confirming return');
        assertSame(true, $rentalService->getRentalDetails($lifecycleReqId, $alice)['return_pending'], 'return_pending flag true');
        assertThrows(InvalidStateException::class, fn () => $rentalService->markReturned($lifecycleReqId, $bob), 'Double markReturned rejected');

        // Step 2: Owner confirms return
        $confirmed = $rentalService->confirmReturn($lifecycleReqId, $alice);
        assertSame(true, $confirmed['rental']->isReturned(), 'return_confirmed set true');
        assertSame($markedAt, $confirmed['rental']->getReturnedAt(), 'Original returned_at timestamp preserved');
        assertSame(RentalStatus::Returned, $confirmed['request']->getStatus(), 'Status is Returned');
        assertSame(ItemStatus::Available, $itemRepo->findById($item)->getStatus(), 'Item back to Available');
        assertSame(190, $coinService->getBalance($bob), 'Renter NOT double-debited');
        assertSame(310, $coinService->getBalance($alice), 'Owner credited +60 exactly once');
        assertThrows(InvalidStateException::class, fn () => $rentalService->confirmReturn($lifecycleReqId, $alice), 'Double confirmReturn rejected');

        // Verify views render safely with role-gated code visibility
        $ownerHtml = renderViewToString('rentals/detail.php', [
            'request' => $confirmed['request'],
            'rental' => $confirmed['rental'],
            'handover' => $handover,
            'item' => $itemRepo->findById($item),
            'isRenter' => false,
            'isOwner' => true,
            'canViewCode' => false,
            'returnPending' => false,
            'verifyError' => null,
            'formErrors' => [],
        ]);
        assertTrue(!str_contains($ownerHtml, $handover->getCode()), 'Owner detail view must never expose handover code');
    });

    // -------------------------------------------------------------------------
    // 6. Purchase creation, cancellation, refund & seller-spent rollback
    // -------------------------------------------------------------------------
    recordTest('PurchaseBuy', 'Creates purchase, deducts buyer, credits seller, blocks self-buy/rent-only/locked/low funds', function () use ($purchaseService, $itemRepo, $coinService, $bothItem, $alice, $bob, $charlie, $dave): void {
        $rentOnly = createItem(Database::getInstance()->getConnection(), $alice, 'Rent Only Stand', 'Rent', 15, 0);
        $pricey = createItem(Database::getInstance()->getConnection(), $alice, 'Pricey Laptop', 'Buy', 0, 900);

        assertThrows(SelfBuyException::class, fn () => $purchaseService->buy($bothItem, $alice), 'Seller cannot buy own item');
        assertThrows(ItemUnavailableException::class, fn () => $purchaseService->buy($rentOnly, $charlie), 'Rent-only item cannot be bought');
        assertThrows(InsufficientCoinsException::class, fn () => $purchaseService->buy($pricey, $charlie), 'Insufficient coins blocked');

        $aliceBefore = $coinService->getBalance($alice);
        $charlieBefore = $coinService->getBalance($charlie);
        $purchase = $purchaseService->buy($bothItem, $charlie); // 150 coins

        assertSame(PurchaseStatus::Confirmed, $purchase->getStatus(), 'Purchase starts Confirmed');
        assertSame(ItemStatus::Reserved, $itemRepo->findById($bothItem)->getStatus(), 'Item Reserved');
        assertSame($charlieBefore - 150, $coinService->getBalance($charlie), 'Buyer debited 150');
        assertSame($aliceBefore + 150, $coinService->getBalance($alice), 'Seller credited 150');

        assertThrows(ItemLockedException::class, fn () => $purchaseService->buy($bothItem, $dave), 'Cannot buy Reserved item');
    });

    recordTest('PurchaseCancel', 'Cancels Confirmed/AwaitingHandover purchase with atomic refund and blocks seller-spent reversal', function () use ($purchaseService, $purchaseRepo, $itemRepo, $coinService, $alice, $bob, $charlie, $dave, $d1): void {
        $item = createItem(Database::getInstance()->getConnection(), $charlie, 'Cancelable Lamp', 'Buy', 0, 80);
        $p = $purchaseService->buy($item, $dave); // Dave: 250->170, Charlie: 100->180
        $pId = (int) $p->getId();

        $purchaseService->scheduleHandover($pId, $dave, 'Hostel Lobby', $d1, '18:00');
        assertSame(PurchaseStatus::AwaitingHandover, $purchaseService->getPurchase($pId)->getStatus(), 'Status is AwaitingHandover');

        assertThrows(NotOwnerException::class, fn () => $purchaseService->cancelPurchase($pId, $bob), 'Outsider cannot cancel purchase');
        $purchaseService->cancelPurchase($pId, $charlie);
        assertSame(PurchaseStatus::Cancelled, $purchaseService->getPurchase($pId)->getStatus(), 'Purchase cancelled');
        assertSame(ItemStatus::Available, $itemRepo->findById($item)->getStatus(), 'Item back to Available');
        assertSame(250, $coinService->getBalance($dave), 'Buyer refunded 80');
        assertThrows(InvalidStateException::class, fn () => $purchaseService->cancelPurchase($pId, $dave), 'Double cancel rejected');

        // Direct guard check on PurchaseRepository::markCompleted() for cancelled purchase
        $purchaseRepo->markCompleted($pId);
        assertSame(PurchaseStatus::Cancelled, $purchaseService->getPurchase($pId)->getStatus(), 'markCompleted must not override Cancelled');

        // Seller spends proceeds before cancellation -> InsufficientCoinsException + rollback
        $newSeller = createStudent(Database::getInstance()->getConnection(), $coinService, 'Eve Seller', 'eve.m3@campus.edu', '1CD24CS005');
        $newBuyer = createStudent(Database::getInstance()->getConnection(), $coinService, 'Frank Buyer', 'frank.m3@campus.edu', '1CD24CS006');
        $itemA = createItem(Database::getInstance()->getConnection(), $newSeller, 'Eve Chair', 'Buy', 0, 100);
        $itemB = createItem(Database::getInstance()->getConnection(), $alice, 'Alice Desk', 'Buy', 0, 300);

        $sale = $purchaseService->buy($itemA, $newBuyer); // Eve: 250->350, Frank: 250->150
        $purchaseService->buy($itemB, $newSeller); // Eve spends 300 -> left with 50

        assertThrows(InsufficientCoinsException::class, fn () => $purchaseService->cancelPurchase((int) $sale->getId(), $newBuyer), 'Refund fails when seller spent proceeds');
        assertSame(PurchaseStatus::Confirmed, $purchaseService->getPurchase((int) $sale->getId())->getStatus(), 'Sale remains Confirmed after rollback');
        assertSame(ItemStatus::Reserved, $itemRepo->findById($itemA)->getStatus(), 'Item remains Reserved after rollback');
        assertSame(50, $coinService->getBalance($newSeller), 'Seller balance unchanged after rollback');
    });

    // -------------------------------------------------------------------------
    // 7. Purchase handover verification & completion
    // -------------------------------------------------------------------------
    recordTest('PurchaseHandover', 'Completes purchase on valid code, marks item Sold, enforces privacy and prevents reuse', function () use ($purchaseService, $itemRepo, $alice, $bob, $charlie, $d2): void {
        $item = createItem(Database::getInstance()->getConnection(), $alice, 'Final Sale Keyboard', 'Buy', 0, 90);
        $p = $purchaseService->buy($item, $bob); // Bob 190->100
        $pId = (int) $p->getId();

        $scheduled = $purchaseService->scheduleHandover($pId, $alice, 'Admin Block', $d2, '11:00');
        $handover = $scheduled['handover'];
        assertSame(PurchaseStatus::AwaitingHandover, $scheduled['purchase']->getStatus(), 'Status AwaitingHandover');
        assertSame((int) $handover->getId(), $scheduled['purchase']->getHandoverId(), 'handover_id linked');

        $buyerDetails = $purchaseService->getPurchaseDetails($pId, $bob);
        $sellerDetails = $purchaseService->getPurchaseDetails($pId, $alice);
        assertSame(true, $buyerDetails['can_view_code'], 'Buyer sees code');
        assertSame(false, $sellerDetails['can_view_code'], 'Seller does not see code');

        // Render seller view and confirm code is not leaked
        $sellerHtml = renderViewToString('purchases/detail.php', [
            'purchase' => $scheduled['purchase'],
            'handover' => $handover,
            'item' => $itemRepo->findById($item),
            'isBuyer' => false,
            'isSeller' => true,
            'canViewCode' => false,
            'verifyError' => null,
            'formErrors' => [],
        ]);
        assertTrue(!str_contains($sellerHtml, $handover->getCode()), 'Seller detail view must never expose handover code');
        assertTrue(str_contains($sellerHtml, 'name="csrf_token"'), 'POST form includes CSRF token');

        $wrong = $purchaseService->confirmHandover($pId, $alice, 'BAD999');
        assertSame(false, $wrong['verified'], 'Wrong code returns false');
        assertSame(PurchaseStatus::AwaitingHandover, $purchaseService->getPurchase($pId)->getStatus(), 'Status unchanged');
        assertThrows(NotOwnerException::class, fn () => $purchaseService->confirmHandover($pId, $bob, $handover->getCode()), 'Buyer cannot verify');

        $done = $purchaseService->confirmHandover($pId, $alice, strtolower($handover->getCode()));
        assertSame(true, $done['verified'], 'Valid code completes purchase');
        assertSame(PurchaseStatus::Completed, $done['purchase']->getStatus(), 'Status Completed');
        assertTrue($done['purchase']->getCompletedAt() !== null, 'completed_at set');
        assertSame(ItemStatus::Sold, $itemRepo->findById($item)->getStatus(), 'Item Sold (final)');

        assertThrows(InvalidStateException::class, fn () => $purchaseService->confirmHandover($pId, $alice, $handover->getCode()), 'Cannot reuse code');
        assertThrows(InvalidStateException::class, fn () => $purchaseService->cancelPurchase($pId, $bob), 'Cannot cancel Completed purchase');
        assertThrows(ItemLockedException::class, fn () => $purchaseService->buy($item, $charlie), 'Cannot buy Sold item');
    });

    // -------------------------------------------------------------------------
    // 8. Atomic rollback on injected repository failure
    // -------------------------------------------------------------------------
    recordTest('Rollback', 'Rolls back purchase insert and coin ledger when item status update throws', function () use ($db, $purchaseRepo, $coinService, $itemRepo, $alice, $dave): void {
        $item = createItem($db->getConnection(), $alice, 'Rollback Buy Item', 'Buy', 0, 50);
        $aliceBefore = $coinService->getBalance($alice);
        $daveBefore = $coinService->getBalance($dave);
        $countBefore = count($purchaseRepo->findByUser($dave, 'buyer'));

        $failingItems = new class($itemRepo) implements ItemRepositoryInterface {
            public function __construct(private ItemRepository $inner) {}
            public function findById(int $itemId): ?Item { return $this->inner->findById($itemId); }
            public function search(array $criteria): array { return $this->inner->search($criteria); }
            public function save(Item $item): Item { return $this->inner->save($item); }
            public function delete(int $itemId): void { $this->inner->delete($itemId); }
            public function updateStatus(int $itemId, ItemStatus $status): void {
                throw new RuntimeException('Simulated item update failure');
            }
        };

        $failingService = new PurchaseService($db, $purchaseRepo, $failingItems, $coinService, new HandoverService($db));
        assertThrows(RuntimeException::class, fn () => $failingService->buy($item, $dave), 'Failure propagates');

        assertSame($aliceBefore, $coinService->getBalance($alice), 'Seller credit rolled back');
        assertSame($daveBefore, $coinService->getBalance($dave), 'Buyer debit rolled back');
        assertSame($countBefore, count($purchaseRepo->findByUser($dave, 'buyer')), 'No purchase row persisted');
        assertSame(ItemStatus::Available, $itemRepo->findById($item)->getStatus(), 'Item stays Available');
    });

    // -------------------------------------------------------------------------
    // 9. Global coin conservation invariant
    // -------------------------------------------------------------------------
    recordTest('Coins', 'Total coins across all students equals total Signup grants (no double debit/credit)', function () use ($pdo): void {
        $studentCount = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
        $balanceSum = (int) $pdo->query('SELECT COALESCE(SUM(coin_balance), 0) FROM students')->fetchColumn();
        $ledgerSum = (int) $pdo->query('SELECT COALESCE(SUM(amount), 0) FROM coin_transactions')->fetchColumn();
        $expected = $studentCount * 250;

        assertSame($expected, $balanceSum, 'Sum of student balances equals signup grants');
        assertSame($expected, $ledgerSum, 'Sum of coin ledger entries equals signup grants');
    });

    // -------------------------------------------------------------------------
    // 10. Known Member 4 defect check (reported honestly, NOT suppressed)
    // -------------------------------------------------------------------------
    recordTest('HandoverDefectCheck', 'Shared HandoverService::verifyCode blocks verifying a cancelled rental handover', function () use ($rentalService, $handoverService, $alice, $bob, $d1, $d2): void {
        $item = createItem(Database::getInstance()->getConnection(), $alice, 'Cancelled Handover Check', 'Rent', 10, 0);
        $req = $rentalService->createRequest($item, $bob, $d1, $d2);
        $accepted = $rentalService->acceptRequest((int) $req->getId(), $alice, 'Library Stairs', $d1, '16:00');
        $code = $accepted['handover']->getCode();

        $rentalService->cancelRequest((int) $req->getId(), $bob);

        assertThrows(
            InvalidStateException::class,
            fn () => $handoverService->verifyCode(RefType::Rental, (int) $req->getId(), $code, $alice),
            'Cancelled rental handover code must NOT be verifiable via HandoverService'
        );
    });
} finally {
    $adminPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
}

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
