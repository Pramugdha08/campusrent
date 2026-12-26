<?php
/**
 * Student Login View (M1 Authentication)
 *
 * Expected variables:
 *   - $csrfToken (string)
 *   - $next (string)
 *   - $old (array<string, string>)
 *   - $errors (array<string, string>)
 *   - $formError (?string)
 */
$old = $old ?? [];
$errors = $errors ?? [];
$formError = $formError ?? null;
$next = $next ?? 'dashboard.php';
?>
<section class="cr-card cr-auth-card" aria-labelledby="login-title">
    <div class="cr-card-body">
        <div class="cr-auth-header">
            <h1 id="login-title" class="cr-page-title">Sign in</h1>
            <p class="cr-page-subtitle">
                Access your CampusRent dashboard, profile, coins, and campus handovers.
            </p>
        </div>

        <?php if ($formError !== null): ?>
            <div class="cr-alert cr-alert-error" role="alert"><?= e($formError) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('login.php')) ?>" novalidate autocomplete="on" id="login-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="next" value="<?= e($next) ?>">

            <div class="cr-form-stack">
                <div class="cr-form-group">
                    <label for="login-email" class="cr-label">Email address</label>
                    <input
                        type="email"
                        id="login-email"
                        name="email"
                        class="cr-input <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                        value="<?= e($old['email'] ?? '') ?>"
                        placeholder="student@college.edu"
                        maxlength="150"
                        autocomplete="email"
                        required
                    >
                    <?php if (isset($errors['email'])): ?>
                        <span class="cr-field-error" role="alert"><?= e($errors['email']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group">
                    <label for="login-password" class="cr-label">Password</label>
                    <div class="cr-password-wrap">
                        <input
                            type="password"
                            id="login-password"
                            name="password"
                            class="cr-input <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                            placeholder="Enter your password"
                            maxlength="72"
                            autocomplete="current-password"
                            required
                        >
                        <button type="button" class="cr-password-toggle" data-toggle-password="login-password" aria-label="Show password">Show</button>
                    </div>
                    <?php if (isset($errors['password'])): ?>
                        <span class="cr-field-error" role="alert"><?= e($errors['password']) ?></span>
                    <?php endif; ?>
                </div>

                <button type="submit" class="cr-btn cr-btn-primary cr-btn-block">Sign in</button>
            </div>
        </form>
    </div>

    <div class="cr-card-footer cr-auth-footer">
        <span>New to CampusRent?</span>
        <a href="<?= e(url('register.php')) ?>" class="cr-auth-link">Create a student account</a>
    </div>
</section>
