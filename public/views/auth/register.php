<?php
/**
 * Student Registration View (M1 Authentication)
 *
 * Expected variables:
 *   - $csrfToken (string)
 *   - $initialCoins (int)
 *   - $old (array<string, string>)
 *   - $errors (array<string, string>)
 *   - $formError (?string)
 */
$old = $old ?? [];
$errors = $errors ?? [];
$formError = $formError ?? null;
$initialCoins = (int) ($initialCoins ?? 250);
?>
<section class="cr-card cr-auth-card" aria-labelledby="register-title">
    <div class="cr-card-body">
        <div class="cr-auth-header">
            <h1 id="register-title" class="cr-page-title">Create your account</h1>
            <p class="cr-page-subtitle">
                Join CampusRent with your college details to rent, lend, and trade on campus.
            </p>
        </div>

        <div class="cr-alert cr-alert-info" style="font-size: 0.85rem;">
            New student accounts receive <strong><?= number_format($initialCoins) ?> welcome coins</strong> automatically upon registration.
        </div>

        <?php if ($formError !== null): ?>
            <div class="cr-alert cr-alert-error" role="alert"><?= e($formError) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('register.php')) ?>" novalidate autocomplete="on" id="register-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="cr-form-stack">
                <div class="cr-form-group">
                    <label for="register-name" class="cr-label">Full name</label>
                    <input
                        type="text"
                        id="register-name"
                        name="name"
                        class="cr-input <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                        value="<?= e($old['name'] ?? '') ?>"
                        placeholder="e.g. Meenakshi Devi D"
                        maxlength="100"
                        autocomplete="name"
                        required
                    >
                    <?php if (isset($errors['name'])): ?>
                        <span class="cr-field-error" role="alert"><?= e($errors['name']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group">
                    <label for="register-email" class="cr-label">Email address</label>
                    <input
                        type="email"
                        id="register-email"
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
                    <label for="register-usn" class="cr-label">University Seat Number (USN)</label>
                    <input
                        type="text"
                        id="register-usn"
                        name="usn"
                        class="cr-input cr-mono <?= isset($errors['usn']) ? 'is-invalid' : '' ?>"
                        value="<?= e($old['usn'] ?? '') ?>"
                        placeholder="e.g. 1CD24CS185"
                        maxlength="20"
                        autocapitalize="characters"
                        required
                    >
                    <span class="cr-help">5 to 20 letters or digits. Must be unique per student.</span>
                    <?php if (isset($errors['usn'])): ?>
                        <span class="cr-field-error" role="alert"><?= e($errors['usn']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group">
                    <label for="register-password" class="cr-label">Password</label>
                    <div class="cr-password-wrap">
                        <input
                            type="password"
                            id="register-password"
                            name="password"
                            class="cr-input <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                            placeholder="At least 8 characters"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <button type="button" class="cr-password-toggle" data-toggle-password="register-password" aria-label="Show password">Show</button>
                    </div>
                    <?php if (isset($errors['password'])): ?>
                        <span class="cr-field-error" role="alert"><?= e($errors['password']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="cr-form-group">
                    <label for="register-confirm-password" class="cr-label">Confirm password</label>
                    <div class="cr-password-wrap">
                        <input
                            type="password"
                            id="register-confirm-password"
                            name="confirm_password"
                            class="cr-input <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                            placeholder="Re-enter your password"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <button type="button" class="cr-password-toggle" data-toggle-password="register-confirm-password" aria-label="Show confirm password">Show</button>
                    </div>
                    <span class="cr-field-error" id="password-match-hint" role="alert" hidden>Passwords do not match.</span>
                    <?php if (isset($errors['confirm_password'])): ?>
                        <span class="cr-field-error" role="alert"><?= e($errors['confirm_password']) ?></span>
                    <?php endif; ?>
                </div>

                <button type="submit" class="cr-btn cr-btn-primary cr-btn-block">Create account</button>
            </div>
        </form>
    </div>

    <div class="cr-card-footer cr-auth-footer">
        <span>Already have an account?</span>
        <a href="<?= e(url('login.php')) ?>" class="cr-auth-link">Sign in</a>
    </div>
</section>
