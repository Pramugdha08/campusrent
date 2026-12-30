<?php
/**
 * Update College Email View (for legacy non-Cambridge accounts)
 *
 * Expected variables:
 *   - $csrfToken (string)
 *   - $student (CampusRent\Models\Student)
 *   - $emailIssue (?string)
 *   - $emailInput (string)
 *   - $errors (array<string, string>)
 *   - $formError (?string)
 */
$errors = $errors ?? [];
$formError = $formError ?? null;
$emailIssue = $emailIssue ?? null;
$emailInput = (string) ($emailInput ?? '');
?>
<section class="cr-card cr-auth-card" aria-labelledby="update-email-title">
    <div class="cr-card-body">
        <div class="cr-auth-header">
            <h1 id="update-email-title" class="cr-page-title">Update your college email</h1>
            <p class="cr-page-subtitle">
                Enter an eligible Cambridge college email address to continue using CampusRent.
            </p>
        </div>

        <?php if ($formError !== null): ?>
            <div class="cr-alert cr-alert-error" role="alert"><?= e($formError) ?></div>
        <?php endif; ?>

        <div class="cr-alert cr-alert-info" style="font-size: 0.875rem;">
            <div><strong>Current email:</strong> <span class="cr-mono"><?= e($student->getEmail()) ?></span></div>
            <?php if ($emailIssue !== null): ?>
                <div style="margin-top: 6px;"><?= e($emailIssue) ?></div>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= e(url('update_email.php')) ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="cr-form-group">
                <label for="update-email-input" class="cr-label">Cambridge college email</label>
                <input
                    type="email"
                    id="update-email-input"
                    name="email"
                    maxlength="150"
                    placeholder="munmun.24cse@cambridge.edu.in"
                    value="<?= e($emailInput) ?>"
                    class="cr-input <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                    required
                >
                <?php if (isset($errors['email'])): ?>
                    <span class="cr-field-error" role="alert"><?= e($errors['email']) ?></span>
                <?php endif; ?>
            </div>

            <div class="cr-form-actions" style="margin-top: 16px;">
                <button type="submit" class="cr-btn cr-btn-primary cr-btn-block">Update Email</button>
            </div>
        </form>
    </div>

    <div class="cr-card-footer cr-auth-footer">
        <a href="<?= e(url('dashboard.php')) ?>" class="cr-auth-link">Back to dashboard</a>
        <form method="post" action="<?= e(url('logout.php')) ?>" style="display: inline;">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <button type="submit" class="cr-auth-link" style="background: none; border: none; padding: 0; font: inherit; cursor: pointer;">Sign out</button>
        </form>
    </div>
</section>
