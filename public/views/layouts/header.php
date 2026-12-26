```php
<?php
/**
 * Shared CampusRent Layout Header (Navbar + Sidebar Navigation)
 *
 * Expected variables:
 *   - $pageTitle (string)
 *   - $activeNav (string: 'home' | 'dashboard' | 'profile' | 'marketplace' | 'my_listings' | 'add_item' | 'coins' | 'handover' | 'login' | 'register' | '')
 *   - $currentStudent (?CampusRent\Models\Student)
 *   - $csrfToken (string)
 *   - $hideSidebar (bool, optional — used on focused auth pages)
 */
$pageTitle = $pageTitle ?? 'CampusRent';
$activeNav = $activeNav ?? '';
$currentStudent = $currentStudent ?? null;
$csrfToken = $csrfToken ?? \CampusRent\Support\CsrfGuard::token();
$hideSidebar = !empty($hideSidebar);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="CampusRent — Student campus rental and marketplace platform with internal coins and verified campus handovers.">
    <title><?= e($pageTitle) ?> · CampusRent</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/campusrent.css')) ?>">
</head>
<body>
<header class="cr-navbar">
    <div class="cr-navbar-inner">
        <a href="<?= e(url($currentStudent !== null ? 'dashboard.php' : 'index.php')) ?>" class="cr-brand">
            <span class="cr-brand-mark" aria-hidden="true">CR</span>
            <span>CampusRent</span>
        </a>

        <div class="cr-nav-right">
            <?php if ($currentStudent !== null): ?>
                <a href="<?= e(url('coins.php')) ?>" class="cr-nav-balance" title="View coin history">
                    <span><?= number_format($currentStudent->getCoinBalance()) ?> coins</span>
                </a>
                <a href="<?= e(url('profile.php')) ?>" class="cr-nav-user" title="View profile">
                    <span><?= e($currentStudent->getName()) ?></span>
                    <span class="cr-nav-usn"><?= e($currentStudent->getUsn()) ?></span>
                </a>
                <form method="post" action="<?= e(url('logout.php')) ?>" class="cr-nav-logout-form">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="cr-nav-logout-btn">Logout</button>
                </form>
            <?php else: ?>
                <a href="<?= e(url('login.php')) ?>" class="cr-nav-auth-link <?= $activeNav === 'login' ? 'is-active' : '' ?>">Log in</a>
                <a href="<?= e(url('register.php')) ?>" class="cr-btn cr-btn-teal cr-btn-sm">Register</a>
            <?php endif; ?>

            <?php if (!$hideSidebar): ?>
                <button
                    type="button"
                    id="cr-mobile-nav-toggle"
                    class="cr-mobile-toggle"
                    aria-expanded="false"
                    aria-controls="cr-sidebar"
                >
                    Menu
                </button>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if ($hideSidebar): ?>
<main class="cr-auth-shell">
    <?php if (!empty($flashSuccess)): ?>
        <div class="cr-alert cr-alert-success" role="status"><?= e($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="cr-alert cr-alert-error" role="alert"><?= e($flashError) ?></div>
    <?php endif; ?>
<?php else: ?>
<div class="cr-shell">
    <aside id="cr-sidebar" class="cr-sidebar" aria-label="Primary navigation">
        <nav class="cr-sidebar-card">
            <div class="cr-sidebar-label">Navigation</div>
            <ul class="cr-nav-list">
                <?php if ($currentStudent !== null): ?>
                    <li>
                        <a href="<?= e(url('dashboard.php')) ?>" class="cr-nav-link <?= $activeNav === 'dashboard' ? 'is-active' : '' ?>">
                            <span>Dashboard</span>
                        </a>
                    </li>
                <?php endif; ?>
                <li>
                    <a href="<?= e(url('index.php')) ?>" class="cr-nav-link <?= $activeNav === 'home' ? 'is-active' : '' ?>">
                        <span>Overview</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('marketplace.php')) ?>" class="cr-nav-link <?= $activeNav === 'marketplace' ? 'is-active' : '' ?>">
                        <span>Browse Marketplace</span>
                        <span class="cr-nav-tag">M4</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('marketplace.php?action=create')) ?>" class="cr-nav-link <?= $activeNav === 'add_item' ? 'is-active' : '' ?>">
                        <span>Add Listing</span>
                        <span class="cr-nav-tag">M3</span>
                    </a>
                </li>
            </ul>

            <div class="cr-sidebar-divider"></div>
            <div class="cr-sidebar-label">My Activity</div>
            <ul class="cr-nav-list">
                <li>
                    <a href="<?= e(url('marketplace.php?action=my_listings')) ?>" class="cr-nav-link <?= $activeNav === 'my_listings' ? 'is-active' : '' ?>">
                        <span>My Listings</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('profile.php#rental-history')) ?>" class="cr-nav-link">
                        <span>My Rentals</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('profile.php#purchase-history')) ?>" class="cr-nav-link">
                        <span>My Purchases</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('coins.php')) ?>" class="cr-nav-link <?= $activeNav === 'coins' ? 'is-active' : '' ?>">
                        <span>Coin History</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('handover.php')) ?>" class="cr-nav-link <?= $activeNav === 'handover' ? 'is-active' : '' ?>">
                        <span>Campus Handovers</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('handover.php?action=create')) ?>" class="cr-nav-link">
                        <span>Schedule Handover</span>
                    </a>
                </li>
            </ul>

            <div class="cr-sidebar-divider"></div>
            <div class="cr-sidebar-label">Account</div>
            <ul class="cr-nav-list">
                <?php if ($currentStudent !== null): ?>
                    <li>
                        <a href="<?= e(url('profile.php')) ?>" class="cr-nav-link <?= $activeNav === 'profile' ? 'is-active' : '' ?>">
                            <span>Profile</span>
                        </a>
                    </li>
                    <li>
                        <form method="post" action="<?= e(url('logout.php')) ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="cr-nav-link cr-sidebar-logout">
                                <span>Logout</span>
                            </button>
                        </form>
                    </li>
                <?php else: ?>
                    <li>
                        <a href="<?= e(url('login.php')) ?>" class="cr-nav-link">
                            <span>Log in</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= e(url('register.php')) ?>" class="cr-nav-link">
                            <span>Register</span>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>
    </aside>

    <main class="cr-main">
        <?php if (!empty($flashSuccess)): ?>
            <div class="cr-alert cr-alert-success" role="status"><?= e($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
            <div class="cr-alert cr-alert-error" role="alert"><?= e($flashError) ?></div>
        <?php endif; ?>
<?php endif; ?>
```