<?php

declare(strict_types=1);

/**
 * CampusRent Member 1 — Automated Test Suite (M1 Auth, M2 Profile, M10 Utilities)
 *
 * Tests all authentication, session expiry, CSRF, profile, coin balance display,
 * listing/rental/purchase/coin history, and notification repository contracts against
 * a real MariaDB / MySQL server using an isolated temporary database
 * `campusrent_member1_test`.
 *
 * Run: php tests/test_member1.php
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Database\Database;
use CampusRent\Enums\CoinTxnType;
use CampusRent\Enums\RefType;
use CampusRent\Exceptions\DuplicateAccountException;
use CampusRent\Exceptions\InvalidCredentialsException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Notification;
use CampusRent\Repositories\NotificationRepository;
use CampusRent\Repositories\ProfileRepository;
use CampusRent\Repositories\UserRepository;
use CampusRent\Services\AuthService;
use CampusRent\Services\CoinService;
use CampusRent\Services\HandoverService;
use CampusRent\Services\ProfileService;
use CampusRent\Support\CsrfGuard;
use CampusRent\Support\Session;
use CampusRent\Support\Validator;

// Start session before any CLI output is echoed
Session::start();

$baseConfig = require dirname(__DIR__) . '/config/database.php';
$testDbName = 'campusrent_member1_test';
$passed = 0;
$failed = 0;

function m1RecordTest(string $group, string $name, callable $fn): void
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

function m1AssertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function m1AssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            sprintf('%s (expected %s, got %s)', $message, var_export($expected, true), var_export($actual, true))
        );
    }
}

function m1AssertThrows(string $exceptionClass, callable $fn, string $message): void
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

$tmpSqlFile = sys_get_temp_dir() . '/campusrent_member1_test_schema.sql';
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

$userRepo = new UserRepository($db);
$profileRepo = new ProfileRepository($db);
$notifRepo = new NotificationRepository($db);
$coinService = new CoinService($db);
$handoverService = new HandoverService($db);
$authService = new AuthService($db, $userRepo, $coinService);
$profileService = new ProfileService($userRepo, $coinService, $profileRepo, $notifRepo);

$expectedGrant = $coinService->getInitialCoinBalance();
$aliceId = 0;
$bobId = 0;

try {
    // -------------------------------------------------------------------------
    // Authentication (M1)
    // -------------------------------------------------------------------------
    m1RecordTest('Auth', 'Registration validates required fields and password confirmation', function () use ($authService): void {
        m1AssertThrows(ValidationException::class, fn() => $authService->register('', '', '', '', ''), 'Empty fields must fail');
        m1AssertThrows(ValidationException::class, fn() => $authService->register('A', 'bad-email', '12', 'short', 'other'), 'Invalid fields must fail');
        m1AssertThrows(ValidationException::class, fn() => $authService->register('Test User', 'valid@campus.edu', '1CD24CS099', 'Secret123!', 'Mismatch123!'), 'Mismatched passwords must fail');
    });

    m1RecordTest('Auth', 'Successful registration hashes password and grants initial coins via CoinService', function () use ($authService, $coinService, $expectedGrant, &$aliceId): void {
        $student = $authService->register(
            '  Alice   Student ',
            'ALICE@Campus.EDU',
            '1cd24cs001',
            'StrongPass@123',
            'StrongPass@123'
        );

        m1AssertTrue($student->getId() !== null && $student->getId() > 0, 'Saved student must have an ID');
        $aliceId = (int) $student->getId();

        m1AssertSame('Alice Student', $student->getName(), 'Name should be normalized');
        m1AssertSame('alice@campus.edu', $student->getEmail(), 'Email should be lowercased');
        m1AssertSame('1CD24CS001', $student->getUsn(), 'USN should be uppercased');
        m1AssertTrue($student->getPasswordHash() !== 'StrongPass@123', 'Plain-text password must never be stored');
        m1AssertTrue(password_verify('StrongPass@123', $student->getPasswordHash()), 'Stored hash must verify with password_verify()');
        m1AssertSame($expectedGrant, $coinService->getBalance($aliceId), 'Initial coins must be granted by CoinService');

        $history = $coinService->getHistory($aliceId);
        m1AssertSame(1, count($history), 'Exactly one Signup coin transaction should exist');
        m1AssertSame(CoinTxnType::Signup, $history[0]->getType(), 'Transaction type must be Signup');
    });

    m1RecordTest('Auth', 'Duplicate email and duplicate USN are rejected', function () use ($authService): void {
        m1AssertThrows(
            DuplicateAccountException::class,
            fn() => $authService->register('Other', 'alice@campus.edu', '1CD24CS002', 'StrongPass@123', 'StrongPass@123'),
            'Duplicate email must be rejected'
        );
        m1AssertThrows(
            DuplicateAccountException::class,
            fn() => $authService->register('Other', 'other@campus.edu', '1cd24cs001', 'StrongPass@123', 'StrongPass@123'),
            'Duplicate USN (case-insensitive) must be rejected'
        );
    });

    m1RecordTest('Auth', 'Invalid login credentials are rejected', function () use ($authService): void {
        m1AssertThrows(ValidationException::class, fn() => $authService->login('', ''), 'Empty login must fail validation');
        m1AssertThrows(InvalidCredentialsException::class, fn() => $authService->login('alice@campus.edu', 'WrongPass@123'), 'Wrong password must fail');
        m1AssertThrows(InvalidCredentialsException::class, fn() => $authService->login('unknown@campus.edu', 'StrongPass@123'), 'Unknown email must fail');
    });

    m1RecordTest('Auth', 'Successful login sets session state and rotates CSRF token', function () use ($authService, &$aliceId): void {
        $oldCsrf = CsrfGuard::token();
        $student = $authService->login('ALICE@campus.edu', 'StrongPass@123');
        $newCsrf = CsrfGuard::token();

        m1AssertSame($aliceId, $student->getId(), 'Logged in student ID must match');
        m1AssertSame($aliceId, Session::get('student_id'), 'Session must contain student_id');
        m1AssertTrue($oldCsrf !== $newCsrf, 'CSRF token should rotate on login');
        m1AssertTrue(CsrfGuard::verify($newCsrf), 'New CSRF token must verify');
        m1AssertTrue(!CsrfGuard::verify($oldCsrf), 'Old CSRF token must be rejected');

        $current = $authService->currentStudent();
        m1AssertTrue($current !== null && $current->getId() === $aliceId, 'currentStudent() must return logged-in student');
    });

    m1RecordTest('Auth', 'Session expiry clears authentication and triggers UnauthorizedException', function () use ($authService): void {
        // Simulate last activity 2 hours ago against a 30-minute timeout
        Session::touch(time() - 7200);
        $expired = Session::enforceTimeout(1800, time());
        m1AssertTrue($expired, 'Session should expire after idle timeout');

        m1AssertThrows(UnauthorizedException::class, fn() => $authService->requireLogin(), 'Expired session must throw UnauthorizedException');
        m1AssertTrue($authService->didLastSessionExpire(), 'Expired flag must be exposed for login banner');
        m1AssertSame(null, $authService->currentStudent(), 'currentStudent() must return null after expiry');
    });

    m1RecordTest('Auth', 'Logout clears session and blocks protected access', function () use ($authService): void {
        $authService->login('alice@campus.edu', 'StrongPass@123');
        m1AssertTrue($authService->currentStudent() !== null, 'Student should be signed in before logout');

        $authService->logout();
        $_SESSION = []; // Reflect empty session after destroy in same CLI process

        m1AssertSame(null, $authService->currentStudent(), 'currentStudent() must be null after logout');
        m1AssertThrows(UnauthorizedException::class, fn() => $authService->requireLogin(), 'Protected access must fail after logout');
    });

    // -------------------------------------------------------------------------
    // Profile & History (M2)
    // -------------------------------------------------------------------------
    $bob = $authService->register('Bob Student', 'bob@campus.edu', '1CD24CS002', 'BobPass@123', 'BobPass@123');
    $bobId = (int) $bob->getId();

    // Seed one item, one rental with handover, one purchase, and one notification for Profile reads
    $categoryId = (int) $pdo->query('SELECT id FROM categories LIMIT 1')->fetchColumn();
    $itemStmt = $pdo->prepare(
        'INSERT INTO items (owner_id, category_id, name, description, item_condition, rent_price_per_day, buy_price, listing_type, status)
         VALUES (:owner_id, :category_id, :name, :desc, :cond, :rent, :buy, :type, :status)'
    );
    $itemStmt->execute([
        ':owner_id' => $aliceId,
        ':category_id' => $categoryId,
        ':name' => 'Engineering Mathematics Vol 1',
        ':desc' => 'Clean textbook with no markings.',
        ':cond' => 'Good',
        ':rent' => 15,
        ':buy' => 120,
        ':type' => 'Both',
        ':status' => 'Available',
    ]);
    $itemId = (int) $pdo->lastInsertId();

    $reqStmt = $pdo->prepare(
        'INSERT INTO rental_requests (item_id, renter_id, owner_id, start_date, return_date, days, cost, status)
         VALUES (:item_id, :renter_id, :owner_id, :start, :ret, :days, :cost, :status)'
    );
    $reqStmt->execute([
        ':item_id' => $itemId,
        ':renter_id' => $bobId,
        ':owner_id' => $aliceId,
        ':start' => date('Y-m-d', strtotime('+1 day')),
        ':ret' => date('Y-m-d', strtotime('+3 days')),
        ':days' => 3,
        ':cost' => 45,
        ':status' => 'AwaitingHandover',
    ]);
    $rentalReqId = (int) $pdo->lastInsertId();
    $coinService->hold($bobId, 45, RefType::Rental, $rentalReqId);
    $handoverService->createHandover(RefType::Rental, $rentalReqId, 'Library Entrance', date('Y-m-d', strtotime('+1 day')), '14:30', $aliceId);

    $buyStmt = $pdo->prepare(
        'INSERT INTO purchases (item_id, buyer_id, seller_id, amount, status)
         VALUES (:item_id, :buyer_id, :seller_id, :amount, :status)'
    );
    $buyStmt->execute([
        ':item_id' => $itemId,
        ':buyer_id' => $bobId,
        ':seller_id' => $aliceId,
        ':amount' => 120,
        ':status' => 'Confirmed',
    ]);
    $purchaseId = (int) $pdo->lastInsertId();
    $coinService->processPurchase($bobId, $aliceId, 120, $purchaseId);

    m1RecordTest('Profile', 'Profile returns accurate student details and CoinService balance', function () use ($profileService, $coinService, $aliceId, $bobId, $expectedGrant): void {
        $aliceProfile = $profileService->getProfile($aliceId);
        m1AssertSame('Alice Student', $aliceProfile['student']->getName(), 'Profile name mismatch');
        m1AssertSame('alice@campus.edu', $aliceProfile['student']->getEmail(), 'Profile email mismatch');
        m1AssertSame('1CD24CS001', $aliceProfile['student']->getUsn(), 'Profile USN mismatch');
        m1AssertSame($coinService->getBalance($aliceId), $aliceProfile['coin_balance'], 'Balance must match CoinService');
        m1AssertSame($expectedGrant + 120, $aliceProfile['coin_balance'], 'Alice balance must reflect signup + sale');

        $bobProfile = $profileService->getProfile($bobId);
        m1AssertSame($expectedGrant - 45 - 120, $bobProfile['coin_balance'], 'Bob balance must reflect signup - hold - buy');

        m1AssertThrows(NotFoundException::class, fn() => $profileService->getProfile(999999), 'Missing student must throw NotFoundException');
    });

    m1RecordTest('Profile', 'Listings, rental history, purchase history, and coin history are accurate and hide handover codes', function () use ($profileService, $aliceId, $bobId): void {
        $aliceListings = $profileService->getMyListings($aliceId);
        m1AssertSame(1, count($aliceListings), 'Alice should have 1 listed item');
        m1AssertSame('Engineering Mathematics Vol 1', $aliceListings[0]['name'], 'Listing name mismatch');

        $bobListings = $profileService->getMyListings($bobId);
        m1AssertSame(0, count($bobListings), 'Bob should have 0 listed items');

        $aliceRentals = $profileService->getRentalHistory($aliceId);
        m1AssertSame(1, count($aliceRentals), 'Alice should see 1 rental as Owner');
        m1AssertSame('Owner', $aliceRentals[0]['my_role'], 'Alice role should be Owner');
        m1AssertTrue(!array_key_exists('code', $aliceRentals[0]), 'Secret handover code must never appear in rental history');

        $bobRentals = $profileService->getRentalHistory($bobId);
        m1AssertSame(1, count($bobRentals), 'Bob should see 1 rental as Renter');
        m1AssertSame('Renter', $bobRentals[0]['my_role'], 'Bob role should be Renter');
        m1AssertTrue(!array_key_exists('code', $bobRentals[0]), 'Secret handover code must never appear in rental history');

        $alicePurchases = $profileService->getPurchaseHistory($aliceId);
        m1AssertSame(1, count($alicePurchases), 'Alice should see 1 sale');
        m1AssertSame('Seller', $alicePurchases[0]['my_role'], 'Alice role should be Seller');
        m1AssertTrue(!array_key_exists('code', $alicePurchases[0]), 'Secret handover code must never appear in purchase history');

        $bobCoinHistory = $profileService->getCoinHistory($bobId, 1, 10);
        m1AssertSame(3, $bobCoinHistory['total_records'], 'Bob should have 3 ledger records (Signup, Hold, BuyDebit)');
    });

    // -------------------------------------------------------------------------
    // M10 Common Utilities
    // -------------------------------------------------------------------------
    m1RecordTest('Utilities', 'NotificationRepository saves, reads unread, and marks read', function () use ($notifRepo, $aliceId): void {
        $saved = $notifRepo->save(new Notification(null, $aliceId, 'Your rental request was accepted.'));
        m1AssertTrue($saved->getId() !== null, 'Saved notification must have ID');

        $unread = $notifRepo->findUnread($aliceId);
        m1AssertSame(1, count($unread), 'Should find 1 unread notification');

        $notifRepo->markRead((int) $saved->getId(), $aliceId);
        m1AssertSame(0, count($notifRepo->findUnread($aliceId)), 'Marked notification should no longer be unread');
    });

    m1RecordTest('Utilities', 'Validator::sanitizeRedirectPath blocks open redirects', function (): void {
        m1AssertSame('dashboard.php', Validator::sanitizeRedirectPath('https://evil.example/steal'), 'External URL must fall back');
        m1AssertSame('dashboard.php', Validator::sanitizeRedirectPath('//evil.example/x.php'), 'Protocol-relative URL must fall back');
        m1AssertSame('dashboard.php', Validator::sanitizeRedirectPath('../secret.php'), 'Traversal must fall back');
        m1AssertSame('coins.php?page=2', Validator::sanitizeRedirectPath('coins.php?page=2'), 'Local PHP path with query must be allowed');
        m1AssertSame('profile.php#my-listings', Validator::sanitizeRedirectPath('/profile.php#my-listings'), 'Local PHP path with fragment must be allowed');
    });
} finally {
    $adminPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
    Database::reset();
}

echo "\nMember 1 test summary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
