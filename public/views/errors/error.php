<?php
/**
 * Clean error page — never leaks SQL queries, file paths, or stack traces.
 */
$statusCode = $statusCode ?? 500;
$errorTitle = $errorTitle ?? 'Unable to load page';
$errorMessage = $errorMessage ?? 'Something went wrong while processing your request.';
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title"><?= e($errorTitle) ?></h1>
        <p class="cr-page-subtitle">HTTP <?= (int) $statusCode ?></p>
    </div>
</div>

<section class="cr-card">
    <div class="cr-card-body">
        <div class="cr-alert cr-alert-error" style="margin-bottom: 18px;">
            <?= e($errorMessage) ?>
        </div>
        <div style="display: flex; gap: 12px; flex-wrap: wrap;">
            <?php if ((int) $statusCode === 401): ?>
                <a href="<?= e(url('login.php')) ?>" class="cr-btn cr-btn-primary">Sign In</a>
                <a href="<?= e(url('register.php')) ?>" class="cr-btn cr-btn-secondary">Create Account</a>
            <?php else: ?>
                <a href="<?= e(url('index.php')) ?>" class="cr-btn cr-btn-primary">Back to Overview</a>
                <a href="<?= e(url('coins.php')) ?>" class="cr-btn cr-btn-secondary">Coin History</a>
                <a href="<?= e(url('handover.php')) ?>" class="cr-btn cr-btn-secondary">Handovers</a>
            <?php endif; ?>
        </div>
    </div>
</section>
