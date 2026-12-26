<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Database\Database;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Repositories\UserBalanceRepository;
use CampusRent\Support\CsrfGuard;
use CampusRent\Support\Session;

$dbReady = false;
$tableCount = 0;
$categoryCount = 0;
$dbError = null;

try {
    $pdo = Database::getInstance()->getConnection();
    $dbReady = true;
    $tableCount = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
    $categoryCount = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
} catch (DataAccessException | Throwable $e) {
    $dbError = 'Database connection is unavailable. Verify MySQL is running and campusrent.sql is imported.';
}

$studentIdKey = (string) campusrent_config('session_student_id_key', 'student_id');
$studentId = Session::get($studentIdKey);
$currentStudent = null;
if ($dbReady && is_numeric($studentId) && (int) $studentId > 0) {
    $currentStudent = (new UserBalanceRepository())->findById((int) $studentId);
}

$pageTitle = 'Overview';
$activeNav = 'home';
$csrfToken = CsrfGuard::token();
$flashSuccess = Session::pullFlash('success');
$flashError = Session::pullFlash('error');

require __DIR__ . '/views/layouts/header.php';
?>

<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">CampusRent Foundation</h1>
        <p class="cr-page-subtitle">Member 4 workspace — Coin Management (M7), Handover Management (M8), and Shared Database Foundation (M9).</p>
    </div>
</div>

<section class="cr-summary-row" aria-label="Module readiness">
    <div class="cr-summary-card <?= $dbReady ? 'cr-summary-card--primary' : '' ?>">
        <div class="cr-summary-label">Database status (M9)</div>
        <div class="cr-summary-value" style="font-size: 1.35rem;">
            <?= $dbReady ? 'Connected' : 'Offline' ?>
        </div>
        <div class="cr-summary-meta">
            <?= $dbReady ? "{$tableCount} tables · {$categoryCount} reference categories" : 'Check config/database.php' ?>
        </div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">Initial signup grant</div>
        <div class="cr-summary-value" style="font-size: 1.35rem;">
            <?= (int) campusrent_config('initial_coin_balance', 250) ?><span class="cr-summary-unit">coins</span>
        </div>
        <div class="cr-summary-meta">Configurable in config/app.php (TBD-01)</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">Active session</div>
        <div class="cr-summary-value" style="font-size: 1.35rem;">
            <?= $currentStudent !== null ? e($currentStudent->getUsn()) : 'Signed out' ?>
        </div>
        <div class="cr-summary-meta">
            <?= $currentStudent !== null ? e($currentStudent->getName()) : 'Awaiting Member 1 AuthService session' ?>
        </div>
    </div>
</section>

<?php if ($dbError !== null): ?>
    <div class="cr-alert cr-alert-error" role="alert"><?= e($dbError) ?></div>
<?php endif; ?>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Marketplace module (Member 2)</h2>
    </div>
    <div class="cr-card-body">
        <p style="margin: 0 0 14px; font-size: 0.9rem; color: var(--cr-text-muted);">
            List campus items for rent, sale, or both, manage your listings with active-transaction lock protection, browse available items, and filter by keyword, category, and listing type.
        </p>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="<?= e(url('marketplace.php')) ?>" class="cr-btn cr-btn-primary cr-btn-sm">Browse Marketplace</a>
            <a href="<?= e(url('marketplace.php?action=my_listings')) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">My Listings</a>
            <a href="<?= e(url('marketplace.php?action=create')) ?>" class="cr-btn cr-btn-teal cr-btn-sm">Add Item</a>
        </div>
    </div>
</section>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Member 4 modules</h2>
    </div>
    <div class="cr-card-body">
        <div class="cr-detail-grid">
            <div>
                <h3 style="margin: 0 0 6px; font-size: 1rem; color: var(--cr-navy);">Coin Management (M7)</h3>
                <p style="margin: 0 0 14px; font-size: 0.9rem; color: var(--cr-text-muted);">
                    Sole authority for coin balance updates via <code>CoinService</code>. Enforces row locks, atomic transactions, non-negative balances, idempotency, and an immutable ledger covering <code>Signup</code>, <code>Hold</code>, <code>Release</code>, <code>Refund</code>, <code>BuyDebit</code>, and <code>BuyCredit</code>.
                </p>
                <a href="<?= e(url('coins.php')) ?>" class="cr-btn cr-btn-primary cr-btn-sm">Open Coin History</a>
            </div>
            <div>
                <h3 style="margin: 0 0 6px; font-size: 1rem; color: var(--cr-navy);">Campus Handover (M8)</h3>
                <p style="margin: 0 0 14px; font-size: 0.9rem; color: var(--cr-text-muted);">
                    Records campus meeting location, date, time, and a unique 6-character verification code. Codes are shown only to the renter or buyer and verified once by the owner or seller.
                </p>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <a href="<?= e(url('handover.php')) ?>" class="cr-btn cr-btn-primary cr-btn-sm">Open Handovers</a>
                    <a href="<?= e(url('handover.php?action=create')) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">Schedule Handover</a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php if ($currentStudent === null): ?>
    <section class="cr-card">
        <div class="cr-card-header">
            <h2 class="cr-card-title">Integration note</h2>
        </div>
        <div class="cr-card-body">
            <p style="margin: 0; font-size: 0.9rem; color: var(--cr-text-muted);">
                Student registration and login belong to <strong>Member 1 (M1 Authentication)</strong>. Once Member 1's <code>AuthService::login()</code> sets <code>$_SESSION['student_id']</code>, the Coin History and Campus Handover pages automatically display that student's real balance, ledger entries, and scheduled exchanges. No fake balances or sample transactions are injected into the production database.
            </p>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/views/layouts/footer.php'; ?>
