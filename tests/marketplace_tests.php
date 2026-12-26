<?php

declare(strict_types=1);

/**
 * CampusRent Member 2 (Marketplace) — Automated Test Suite
 *
 * Verifies CategoryRepository, ItemRepository, ItemService, and CatalogService
 * against a real MySQL/MariaDB database using a disposable database
 * `campusrent_marketplace_test`.
 *
 * Run: php tests/marketplace_tests.php
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\ListingType;
use CampusRent\Exceptions\ImageUploadException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\ItemLockedException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Repositories\CategoryRepository;
use CampusRent\Repositories\ItemRepository;
use CampusRent\Services\CatalogService;
use CampusRent\Services\ItemService;

$baseConfig = require dirname(__DIR__) . '/config/database.php';
$testDbName = 'campusrent_marketplace_test';
$passed = 0;
$failed = 0;

function mpRecordTest(string $group, string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$group} :: {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$group} :: {$name} — {$e->getMessage()}\n";
    }
}

function mpAssertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function mpAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            sprintf('%s (expected %s, got %s)', $message, var_export($expected, true), var_export($actual, true))
        );
    }
}

function mpAssertThrows(string $exceptionClass, callable $fn, string $message): void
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
// Bootstrap isolated test database from database/campusrent.sql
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

$tmpSqlFile = sys_get_temp_dir() . '/campusrent_marketplace_test_schema.sql';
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
            $dbCli = $candidate;
            break;
        }
    } else {
        $check = shell_exec(sprintf('command -v %s 2>/dev/null', escapeshellarg($candidate)));
        if (is_string($check) && trim($check) !== '') {
            $dbCli = trim($check);
            break;
        }
    }
}

if ($dbCli === null) {
    @unlink($tmpSqlFile);
    fwrite(STDERR, "ERROR: mysql/mariadb CLI client not found. Add XAMPP MySQL bin to PATH.\n");
    exit(2);
}

$passArg = $baseConfig['password'] !== '' ? ' -p' . escapeshellarg($baseConfig['password']) : '';
$importCmd = sprintf(
    '%s -h %s -P %d -u %s%s < %s 2>&1',
    escapeshellcmd($dbCli),
    escapeshellarg((string) $baseConfig['host']),
    (int) $baseConfig['port'],
    escapeshellarg((string) $baseConfig['username']),
    $passArg,
    escapeshellarg($tmpSqlFile)
);
$importOutput = shell_exec($importCmd);
@unlink($tmpSqlFile);

if (is_string($importOutput) && str_contains(strtoupper($importOutput), 'ERROR')) {
    fwrite(STDERR, "Schema import failed:\n{$importOutput}\n");
    exit(2);
}

$testConfig = $baseConfig;
$testConfig['database'] = $testDbName;
Database::reset();
$db = Database::configure($testConfig);
$pdo = $db->getConnection();

$categoryRepo = new CategoryRepository($db);
$itemRepo = new ItemRepository($db);
$itemService = new ItemService($db, $itemRepo, $categoryRepo);
$catalogService = new CatalogService($db, $itemRepo, $categoryRepo);

// Create two test students inside the disposable test database only
$insertStudent = $pdo->prepare(
    'INSERT INTO students (name, email, usn, password_hash, coin_balance)
     VALUES (:name, :email, :usn, :hash, 250)'
);
$insertStudent->execute([
    ':name' => 'Vaishnavi Test',
    ':email' => 'vaishnavi.test@campus.edu',
    ':usn' => '1CD24CS001',
    ':hash' => password_hash('TestPass#123', PASSWORD_DEFAULT),
]);
$ownerId = (int) $pdo->lastInsertId();

$insertStudent->execute([
    ':name' => 'Other Student',
    ':email' => 'other.test@campus.edu',
    ':usn' => '1CD24CS002',
    ':hash' => password_hash('TestPass#456', PASSWORD_DEFAULT),
]);
$otherId = (int) $pdo->lastInsertId();

$categories = $categoryRepo->findAll();
$catBooksId = 0;
$catCalcId = 0;
$catLabId = 0;
foreach ($categories as $cat) {
    if ($cat->getName() === 'Textbooks & Books') {
        $catBooksId = (int) $cat->getId();
    } elseif ($cat->getName() === 'Calculators & Electronics') {
        $catCalcId = (int) $cat->getId();
    } elseif ($cat->getName() === 'Lab Equipment') {
        $catLabId = (int) $cat->getId();
    }
}

$rentItemId = 0;
$buyItemId = 0;
$bothItemId = 0;
$deletableItemId = 0;

try {
    // 1. Categories
    mpRecordTest('Categories', 'Loads seeded campus categories', static function () use ($categoryRepo, $catBooksId): void {
        $all = $categoryRepo->findAll();
        mpAssertSame(8, count($all), 'Expected 8 seeded categories');
        $found = $categoryRepo->findById($catBooksId);
        mpAssertTrue($found !== null && $found->getName() === 'Textbooks & Books', 'Expected Textbooks & Books category');
    });

    // 2. Adding items (Rent, Buy, Both)
    mpRecordTest('ItemService', 'Creates Rent, Buy, and Both listings with Available status', static function () use (
        $itemService,
        $ownerId,
        $otherId,
        $catCalcId,
        $catBooksId,
        $catLabId,
        &$rentItemId,
        &$buyItemId,
        &$bothItemId,
        &$deletableItemId
    ): void {
        $rentItem = $itemService->createItem($ownerId, [
            'name' => 'Casio fx-991EX Calculator',
            'description' => 'ClassWiz scientific calculator with slide cover, clean screen.',
            'category_id' => $catCalcId,
            'item_condition' => 'Like New',
            'listing_type' => 'Rent',
            'rent_price_per_day' => '25',
            'buy_price' => '999', // must be normalized to 0 for Rent-only
        ]);
        mpAssertSame(ItemStatus::Available, $rentItem->getStatus(), 'Initial status must be Available');
        mpAssertSame($ownerId, $rentItem->getOwnerId(), 'Owner must match logged-in student');
        mpAssertSame(25, $rentItem->getRentPricePerDay(), 'Rent price stored');
        mpAssertSame(0, $rentItem->getBuyPrice(), 'Buy price forced to 0 for Rent-only');
        $rentItemId = (int) $rentItem->getId();

        $buyItem = $itemService->createItem($ownerId, [
            'name' => 'DBMS Textbook Korth 7th Edition',
            'description' => 'Database System Concepts hardcover textbook with light pencil notes.',
            'category_id' => $catBooksId,
            'item_condition' => 'Good',
            'listing_type' => 'Buy',
            'rent_price_per_day' => '15', // must be normalized to 0 for Buy-only
            'buy_price' => '180',
        ]);
        mpAssertSame(0, $buyItem->getRentPricePerDay(), 'Rent price forced to 0 for Buy-only');
        mpAssertSame(180, $buyItem->getBuyPrice(), 'Buy price stored');
        $buyItemId = (int) $buyItem->getId();

        $bothItem = $itemService->createItem($ownerId, [
            'name' => 'Arduino Uno Lab Kit',
            'description' => 'Complete breadboard, jumper wires, LEDs, and sensor kit for lab.',
            'category_id' => $catLabId,
            'item_condition' => 'Good',
            'listing_type' => 'Both',
            'rent_price_per_day' => '30',
            'buy_price' => '220',
        ]);
        mpAssertSame(ListingType::Both, $bothItem->getListingType(), 'Listing type Both stored');
        mpAssertSame(30, $bothItem->getRentPricePerDay(), 'Both rent price stored');
        mpAssertSame(220, $bothItem->getBuyPrice(), 'Both buy price stored');
        $bothItemId = (int) $bothItem->getId();

        $deletable = $itemService->createItem($otherId, [
            'name' => 'Temporary Drafting Roller',
            'description' => 'Rolling ruler used for engineering drawing practice sheets.',
            'category_id' => $catLabId,
            'item_condition' => 'Fair',
            'listing_type' => 'Rent',
            'rent_price_per_day' => '10',
        ]);
        $deletableItemId = (int) $deletable->getId();
    });

    // 3. Invalid listing data
    mpRecordTest('Validation', 'Rejects missing fields, bad category, bad condition, and invalid prices', static function () use ($itemService, $ownerId, $catCalcId): void {
        try {
            $itemService->createItem($ownerId, [
                'name' => 'Hi',
                'description' => 'short',
                'category_id' => '99999',
                'item_condition' => 'Broken',
                'listing_type' => 'Both',
                'rent_price_per_day' => '-10',
                'buy_price' => '45.50',
            ]);
            throw new RuntimeException('Expected ValidationException');
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
            foreach (['name', 'description', 'category_id', 'item_condition', 'rent_price_per_day', 'buy_price'] as $field) {
                mpAssertTrue(isset($errors[$field]), "Expected validation error for '{$field}'");
            }
        }

        mpAssertThrows(
            ValidationException::class,
            static fn () => $itemService->createItem($ownerId, [
                'name' => 'Valid Item Title',
                'description' => 'This description is clearly longer than ten chars.',
                'category_id' => $catCalcId,
                'item_condition' => 'Good',
                'listing_type' => 'Rent',
                'rent_price_per_day' => '0',
            ]),
            'Rent price of 0 must be rejected'
        );

        mpAssertThrows(
            ValidationException::class,
            static fn () => $itemService->createItem($ownerId, [
                'name' => 'Valid Item Title',
                'description' => 'This description is clearly longer than ten chars.',
                'category_id' => $catCalcId,
                'item_condition' => 'Good',
                'listing_type' => 'Trade',
                'rent_price_per_day' => '20',
            ]),
            'Invalid listing type must be rejected'
        );
    });

    // 4. Image upload validation
    mpRecordTest('ImageUpload', 'Rejects upload error codes and unverified non-uploaded files', static function () use ($itemService, $ownerId, $catCalcId): void {
        $baseData = [
            'name' => 'Image Validation Test Item',
            'description' => 'Testing image upload error handling and security checks.',
            'category_id' => $catCalcId,
            'item_condition' => 'Good',
            'listing_type' => 'Rent',
            'rent_price_per_day' => '20',
        ];

        mpAssertThrows(
            ImageUploadException::class,
            static fn () => $itemService->createItem($ownerId, $baseData, [
                'name' => 'big.jpg',
                'type' => 'image/jpeg',
                'tmp_name' => '',
                'error' => UPLOAD_ERR_INI_SIZE,
                'size' => 5000000,
            ]),
            'Oversized upload error code must raise ImageUploadException'
        );

        $fakeTmp = tempnam(sys_get_temp_dir(), 'cr_fake_');
        file_put_contents($fakeTmp, '<?php echo "not an image";');
        try {
            mpAssertThrows(
                ImageUploadException::class,
                static fn () => $itemService->createItem($ownerId, $baseData, [
                    'name' => 'shell.php.jpg',
                    'type' => 'image/jpeg',
                    'tmp_name' => $fakeTmp,
                    'error' => UPLOAD_ERR_OK,
                    'size' => 28,
                ]),
                'Non-HTTP uploaded / fake PHP file must raise ImageUploadException'
            );
        } finally {
            @unlink($fakeTmp);
        }
    });

    // 5. Editing & Deleting + Ownership Protection
    mpRecordTest('ItemService', 'Owner can edit and delete unlocked items; non-owner is blocked', static function () use (
        $itemService,
        $ownerId,
        $otherId,
        $rentItemId,
        $deletableItemId,
        $catCalcId
    ): void {
        $updated = $itemService->updateItem($rentItemId, $ownerId, [
            'name' => 'Casio fx-991EX Scientific Calculator',
            'description' => 'ClassWiz scientific calculator with slide cover and fresh battery.',
            'category_id' => $catCalcId,
            'item_condition' => 'Like New',
            'listing_type' => 'Rent',
            'rent_price_per_day' => '28',
        ]);
        mpAssertSame('Casio fx-991EX Scientific Calculator', $updated->getName(), 'Name updated');
        mpAssertSame(28, $updated->getRentPricePerDay(), 'Rent price updated');

        mpAssertThrows(
            NotOwnerException::class,
            static fn () => $itemService->updateItem($rentItemId, $otherId, [
                'name' => 'Hijacked Name',
                'description' => 'Unauthorized edit attempt should fail completely.',
                'category_id' => $catCalcId,
                'item_condition' => 'Fair',
                'listing_type' => 'Rent',
                'rent_price_per_day' => '1',
            ]),
            'Non-owner edit must throw NotOwnerException'
        );

        mpAssertThrows(
            NotOwnerException::class,
            static fn () => $itemService->deleteItem($rentItemId, $otherId),
            'Non-owner delete must throw NotOwnerException'
        );

        $itemService->deleteItem($deletableItemId, $otherId);
        mpAssertThrows(
            NotFoundException::class,
            static fn () => $itemService->getItemById($deletableItemId),
            'Deleted item should no longer exist'
        );
    });

    // 6. Browse, Search, Filters, Pagination, SQL Injection Resistance
    mpRecordTest('CatalogService', 'Search by name/keyword, category filter, type filter, pagination, and SQLi safety', static function () use (
        $catalogService,
        $catBooksId
    ): void {
        $all = $catalogService->getAvailableItems([], 1, 2);
        mpAssertSame(3, $all['total'], 'Expected 3 available listings');
        mpAssertSame(2, count($all['items']), 'Expected page size of 2');
        mpAssertSame(2, $all['total_pages'], 'Expected 2 total pages');
        mpAssertTrue(!array_key_exists('code', $all['items'][0]), 'Catalog must never expose handover code');

        $byName = $catalogService->searchItems('Casio');
        mpAssertSame(1, $byName['total'], 'Name search should find Casio');

        $byKeyword = $catalogService->searchItems('breadboard');
        mpAssertSame(1, $byKeyword['total'], 'Keyword search should match description');

        $byCat = $catalogService->filterByCategory($catBooksId);
        mpAssertSame(1, $byCat['total'], 'Category filter should return Textbooks item');

        $rentFilter = $catalogService->getAvailableItems(['listing_type' => 'Rent']);
        mpAssertSame(2, $rentFilter['total'], 'Rent filter should include Rent and Both');

        $buyFilter = $catalogService->getAvailableItems(['listing_type' => 'Buy']);
        mpAssertSame(2, $buyFilter['total'], 'Buy filter should include Buy and Both');

        $bothFilter = $catalogService->getAvailableItems(['listing_type' => 'Both']);
        mpAssertSame(1, $bothFilter['total'], 'Both filter should match only Both');

        $wildcard = $catalogService->searchItems('%');
        mpAssertSame(0, $wildcard['total'], 'Literal % wildcard must be escaped');

        $sqli = $catalogService->searchItems("' OR 1=1 -- ");
        mpAssertSame(0, $sqli['total'], 'SQL injection payload must return 0 matches');
    });

    // 7. Item Details & Self-Rent / Self-Buy Prevention
    mpRecordTest('CatalogService', 'Item details gate actions for owner vs other student and protect privacy', static function () use (
        $catalogService,
        $ownerId,
        $otherId,
        $bothItemId
    ): void {
        $ownerView = $catalogService->getItemDetails($bothItemId, $ownerId);
        mpAssertTrue($ownerView['is_owner'], 'Owner recognized');
        mpAssertTrue(!$ownerView['actions']['can_rent'], 'Owner cannot rent own item');
        mpAssertTrue(!$ownerView['actions']['can_buy'], 'Owner cannot buy own item');
        mpAssertTrue($ownerView['actions']['can_manage'], 'Owner can manage unlocked item');
        mpAssertTrue(!array_key_exists('password_hash', $ownerView['details']), 'No password_hash exposed');
        mpAssertTrue(!array_key_exists('owner_email', $ownerView['details']), 'No owner_email exposed');

        $studentView = $catalogService->getItemDetails($bothItemId, $otherId);
        mpAssertTrue(!$studentView['is_owner'], 'Other student is not owner');
        mpAssertTrue($studentView['actions']['can_rent'], 'Other student can Request Rent');
        mpAssertTrue($studentView['actions']['can_buy'], 'Other student can Buy');
        mpAssertTrue(!$studentView['actions']['show_unavailable'], 'Available item should not show Unavailable');
    });

    // 8. Lock Enforcement (Active Rental Request & Status Transitions)
    mpRecordTest('Locking', 'Blocks editing/deleting when item has active rental request or non-Available status', static function () use (
        $pdo,
        $itemService,
        $catalogService,
        $ownerId,
        $otherId,
        $rentItemId,
        $buyItemId,
        $catCalcId
    ): void {
        // Insert an active rental request against $rentItemId (while status is still Available)
        $stmt = $pdo->prepare(
            'INSERT INTO rental_requests (item_id, renter_id, owner_id, start_date, return_date, days, cost, status)
             VALUES (:item_id, :renter_id, :owner_id, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 2 DAY), 2, 56, "Requested")'
        );
        $stmt->execute([
            ':item_id' => $rentItemId,
            ':renter_id' => $otherId,
            ':owner_id' => $ownerId,
        ]);

        mpAssertTrue($itemService->isLocked($rentItemId), 'Item with Requested rental must be locked');
        mpAssertTrue(!$itemService->checkAvailability($rentItemId), 'checkAvailability() should flag active request');

        mpAssertThrows(
            ItemLockedException::class,
            static fn () => $itemService->updateItem($rentItemId, $ownerId, [
                'name' => 'Should Not Edit',
                'description' => 'Attempted edit while active rental request exists.',
                'category_id' => $catCalcId,
                'item_condition' => 'Good',
                'listing_type' => 'Rent',
                'rent_price_per_day' => '99',
            ]),
            'Locked item must reject edits'
        );

        mpAssertThrows(
            ItemLockedException::class,
            static fn () => $itemService->deleteItem($rentItemId, $ownerId),
            'Locked item must reject deletion'
        );

        // Transition $buyItemId through Reserved -> Sold using Member 3 integration API
        $itemService->setStatus($buyItemId, ItemStatus::Reserved);
        $reservedBrowse = $catalogService->getAvailableItems(['q' => 'DBMS']);
        mpAssertSame(0, $reservedBrowse['total'], 'Reserved item must not appear in browse results');

        $reservedDetail = $catalogService->getItemDetails($buyItemId, $otherId);
        mpAssertTrue($reservedDetail['actions']['show_unavailable'], 'Reserved item must display Unavailable');
        mpAssertTrue(!$reservedDetail['actions']['can_buy'], 'Reserved item must hide Buy');

        $itemService->setStatus($buyItemId, ItemStatus::Sold);
        mpAssertThrows(
            InvalidStateException::class,
            static fn () => $itemService->setStatus($buyItemId, ItemStatus::Available),
            'Sold item status must be final'
        );
    });

    // 9. Pending purchase lock check
    mpRecordTest('Locking', 'Blocks editing/deleting when item has a pending purchase', static function () use (
        $pdo,
        $itemService,
        $ownerId,
        $otherId,
        $bothItemId
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO purchases (item_id, buyer_id, seller_id, amount, status)
             VALUES (:item_id, :buyer_id, :seller_id, 220, "Confirmed")'
        );
        $stmt->execute([
            ':item_id' => $bothItemId,
            ':buyer_id' => $otherId,
            ':seller_id' => $ownerId,
        ]);

        mpAssertTrue($itemService->isLocked($bothItemId), 'Item with Confirmed purchase must be locked');
        mpAssertThrows(
            ItemLockedException::class,
            static fn () => $itemService->deleteItem($bothItemId, $ownerId),
            'Item with pending purchase cannot be deleted'
        );
    });
} finally {
    Database::reset();
    $adminPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
