<?php
/**
 * Shared CampusRent Layout Header (Navbar + Sidebar Navigation)
 *
 * Expected variables:
 *   - $pageTitle (string)
 *   - $activeNav (string: 'home' | 'marketplace' | 'my_listings' | 'add_item' | 'coins' | 'handover' | '')
 *   - $currentStudent (?CampusRent\Models\Student)
 */
$pageTitle = $pageTitle ?? 'CampusRent';
$activeNav = $activeNav ?? '';
$currentStudent = $currentStudent ?? null;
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
        <a href="<?= e(url('index.php')) ?>" class="cr-brand">
            <span class="cr-brand-mark" aria-hidden="true">CR</span>
            <span>CampusRent</span>
        </a>

        <div class="cr-nav-right">
            <?php if ($currentStudent !== null): ?>
                <a href="<?= e(url('coins.php')) ?>" class="cr-nav-balance" title="View coin history">
                    <span><?= number_format($currentStudent->getCoinBalance()) ?> coins</span>
                </a>
                <div class="cr-nav-user">
                    <span><?= e($currentStudent->getName()) ?></span>
                    <span class="cr-nav-usn"><?= e($currentStudent->getUsn()) ?></span>
                </div>
            <?php endif; ?>

            <button
                type="button"
                id="cr-mobile-nav-toggle"
                class="cr-mobile-toggle"
                aria-expanded="false"
                aria-controls="cr-sidebar"
            >
                Menu
            </button>
        </div>
    </div>
</header>

<div class="cr-shell">
    <aside id="cr-sidebar" class="cr-sidebar" aria-label="Primary navigation">
        <nav class="cr-sidebar-card">
            <div class="cr-sidebar-label">Workspace</div>
            <ul class="cr-nav-list">
                <li>
                    <a href="<?= e(url('index.php')) ?>" class="cr-nav-link <?= $activeNav === 'home' ? 'is-active' : '' ?>">
                        <span>Overview</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('marketplace.php')) ?>" class="cr-nav-link <?= $activeNav === 'marketplace' ? 'is-active' : '' ?>">
                        <span>Marketplace</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('marketplace.php?action=my_listings')) ?>" class="cr-nav-link <?= $activeNav === 'my_listings' ? 'is-active' : '' ?>">
                        <span>My Listings</span>
                    </a>
                </li>
                <li>
                    <a href="<?= e(url('marketplace.php?action=create')) ?>" class="cr-nav-link <?= $activeNav === 'add_item' ? 'is-active' : '' ?>">
                        <span>Add Item</span>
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
            <div class="cr-sidebar-label">Team Modules</div>
            <ul class="cr-nav-list">
                <li><span class="cr-nav-link is-disabled"><span>Profile &amp; Auth</span><span class="cr-nav-tag">M1/M2</span></span></li>
                <li><span class="cr-nav-link is-disabled"><span>Rentals &amp; Purchases</span><span class="cr-nav-tag">M5/M6</span></span></li>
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
