<?php

declare(strict_types=1);

/**
 * CampusRent — Cambridge-Only Direct Registration Test Suite (No OTP / No SMTP)
 *
 * Uses an isolated disposable database `campusrent_cit_reg_test` imported verbatim
 * from `database/campusrent.sql` and dropped in finally. Never touches real data.
 *
 * Run: C:\php83\php.exe tests\test_cit_registration.php
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Database\Database;
use CampusRent\Exceptions\DuplicateAccountException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Repositories\CoinTransactionRepository;
use CampusRent\Repositories\UserRepository;
use CampusRent\Services\AuthService;
use CampusRent\Services\CoinService;
use CampusRent\Support\Validator;

$baseConfig = require dirname(__DIR__) . '/config/database.php';
$testDbName = 'campusrent_cit_reg_test';
$passed = 0;
$failed = 0;

function recordTest(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$name} — " . $e::class . ": {$e->getMessage()}\n";
    }
}

function assertSame(mixed $expected, mixed $actual, string $msg): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf('%s (expected %s, got %s)', $msg, var_export($expected, true), var_export($actual, true)));
    }
}

function assertThrows(string $cls, callable $fn, string $msg): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $cls) {
            return;
        }
        throw new RuntimeException(sprintf('%s (expected %s, got %s: %s)', $msg, $cls, $e::class, $e->getMessage()));
    }
    throw new RuntimeException(sprintf('%s (expected %s, none thrown)', $msg, $cls));
}

$sqlFile = dirname(__DIR__) . '/database/campusrent.sql';
$testSql = str_replace('`campusrent`', "`{$testDbName}`", (string) file_get_contents($sqlFile));
$adminPdo = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=%s', $baseConfig['host'], $baseConfig['port'], $baseConfig['charset']),
    $baseConfig['username'],
    $baseConfig['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$adminPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
$tmpFile = sys_get_temp_dir() . '/campusrent_cit_reg_test.sql';
file_put_contents($tmpFile, $testSql);
$cmd = sprintf(
    '%s -h %s -P %d -u %s %s < %s 2>&1',
    escapeshellarg('C:\\xampp\\mysql\\bin\\mysql.exe'),
    escapeshellarg((string) $baseConfig['host']),
    (int) $baseConfig['port'],
    escapeshellarg((string) $baseConfig['username']),
    $baseConfig['password'] !== '' ? '-p' . escapeshellarg((string) $baseConfig['password']) : '',
    escapeshellarg($tmpFile)
);
exec($cmd, $out, $exit);
@unlink($tmpFile);
if ($exit !== 0) {
    fwrite(STDERR, "Failed importing schema:\n" . implode("\n", $out) . "\n");
    exit(1);
}

try {
    $db = Database::configure(array_merge($baseConfig, ['database' => $testDbName]));
    $pdo = $db->getConnection();
    $userRepo = new UserRepository($db);
    $coinService = new CoinService($db);
    $coinLedger = new CoinTransactionRepository($db);
    $auth = new AuthService($db, $userRepo, $coinService, $coinLedger);

    echo "=== CampusRent Cambridge-Only Direct Registration Tests (PHP " . PHP_VERSION . ") ===\n\n";

    recordTest('Accepts all 7 allowed branches at @cambridge.edu.in', function (): void {
        foreach (['cse', 'ise', 'ece', 'aiml', 'aids', 'me', 'cv'] as $branch) {
            $res = Validator::validateCambridgeStudentEmail("Munmun.24{$branch}@cambridge.edu.in", null, null, 4, 2027, 2026);
            assertSame(true, $res['ok'], "Branch {$branch} accepted");
            assertSame(strtoupper($branch), $res['branch'], 'Uppercase branch');
            assertSame(2024, $res['admission_year'], 'Admission year');
            assertSame(2028, $res['expected_graduation_year'], 'Graduation year');
        }
    });

    recordTest('Rejects Gmail, Yahoo, Outlook, other domains, bad formats, unsupported branches, and old/future batches', function (): void {
        $bad = [
            'user@gmail.com',
            'user@yahoo.com',
            'user@outlook.com',
            'user.24cse@rvce.edu.in',
            'user.24cse@iitb.ac.in',
            'user24cse@cambridge.edu.in',
            'user.2024cse@cambridge.edu.in',
            'user1.24cse@cambridge.edu.in',
            'a.b.24cse@cambridge.edu.in',
            'user.24bba@cambridge.edu.in',
            'user.22cse@cambridge.edu.in', // 2026 < 2027
            'user.21ise@cambridge.edu.in', // 2025 < 2027
            'user.29cse@cambridge.edu.in', // future
        ];
        foreach ($bad as $email) {
            $res = Validator::validateCambridgeStudentEmail($email, null, null, 4, 2027, 2026);
            assertSame(false, $res['ok'], "Rejected: {$email}");
        }
    });

    recordTest('Direct registration completes immediately with hashed password, mandatory USN, and 250 welcome coins (no OTP)', function () use ($auth, $coinService): void {
        assertThrows(ValidationException::class, fn () => $auth->register('Priya Nair', 'priya.25aiml@cambridge.edu.in', '', 'StrongPass@123', 'StrongPass@123'), 'Empty USN rejected');
        assertThrows(ValidationException::class, fn () => $auth->register('Priya Nair', 'priya@gmail.com', '1CD25AI001', 'StrongPass@123', 'StrongPass@123'), 'Gmail rejected');

        $student = $auth->register('Priya Nair', 'priya.25aiml@cambridge.edu.in', '1CD25AI001', 'StrongPass@123', 'StrongPass@123');
        assertSame(true, $student->isVerified(), 'Active immediately without OTP');
        assertSame('AIML', $student->getBranch(), 'Branch saved');
        assertSame(2025, $student->getAdmissionYear(), 'Admission year saved');
        assertSame(2029, $student->getExpectedGraduationYear(), 'Grad year saved');
        assertSame(250, $coinService->getBalance((int) $student->getId()), '250 welcome coins credited');
        assertSame(true, $student->verifyPassword('StrongPass@123'), 'Password hashed properly');
        assertSame((int) $student->getId(), (int) $auth->requireVerifiedStudent()->getId(), 'Allowed immediately on backend');
    });

    recordTest('Duplicate email and duplicate USN rejected', function () use ($auth): void {
        assertThrows(DuplicateAccountException::class, fn () => $auth->register('Other', 'priya.25aiml@cambridge.edu.in', '1CD25AI099', 'StrongPass@123', 'StrongPass@123'), 'Duplicate email rejected');
        assertThrows(DuplicateAccountException::class, fn () => $auth->register('Other', 'other.25cse@cambridge.edu.in', '1CD25AI001', 'StrongPass@123', 'StrongPass@123'), 'Duplicate USN rejected');
    });

    recordTest('Legacy Gmail account blocked until updated to Cambridge email, with NO duplicate initial coins', function () use ($pdo, $coinService, $auth): void {
        $stmt = $pdo->prepare(
            'INSERT INTO students (name, email, usn, password_hash, coin_balance, is_verified)
             VALUES (:name, :email, :usn, :hash, 0, 0)'
        );
        $stmt->execute([
            ':name' => 'Legacy User',
            ':email' => 'legacy@gmail.com',
            ':usn' => '1CD24CS158',
            ':hash' => password_hash('LegacyPass@123', PASSWORD_DEFAULT),
        ]);
        $legacyId = (int) $pdo->lastInsertId();
        $coinService->grantInitialCoins($legacyId);

        $auth->login('legacy@gmail.com', 'LegacyPass@123');
        assertThrows(InvalidStateException::class, fn () => $auth->requireVerifiedStudent(), 'Legacy Gmail blocked on backend');
        assertThrows(ValidationException::class, fn () => $auth->updateInstitutionalEmail($legacyId, 'still@outlook.com'), 'Cannot update to Outlook');
        assertThrows(DuplicateAccountException::class, fn () => $auth->updateInstitutionalEmail($legacyId, 'priya.25aiml@cambridge.edu.in'), 'Cannot claim existing email');

        $updated = $auth->updateInstitutionalEmail($legacyId, 'legacy.24cse@cambridge.edu.in');
        assertSame(true, $updated->isVerified(), 'Active after updating to eligible Cambridge email');
        assertSame('legacy.24cse@cambridge.edu.in', $updated->getEmail(), 'Email updated');
        assertSame(250, $coinService->getBalance($legacyId), 'MUST NOT grant duplicate welcome coins');
        $signupCount = (int) $pdo->query("SELECT COUNT(*) FROM coin_transactions WHERE student_id = {$legacyId} AND txn_type = 'Signup'")->fetchColumn();
        assertSame(1, $signupCount, 'Single Signup coin grant');
        assertSame($legacyId, (int) $auth->requireVerifiedStudent()->getId(), 'Allowed after updating email');
    });

    recordTest('email_otps table does not exist in schema', function () use ($pdo): void {
        $exists = $pdo->query("SHOW TABLES LIKE 'email_otps'")->fetchColumn();
        assertSame(false, $exists, 'email_otps table must be removed');
    });
} finally {
    $adminPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
}

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
