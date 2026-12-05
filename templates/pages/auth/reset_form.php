<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var string|null $error */
/** @var \Academy\Application\Branding\AcademyBranding $branding */

ob_start();
?>
<div class="acad-login mx-auto">
    <p class="acad-eyebrow mb-2"><?= $e->html($branding->name) ?></p>
    <h1 class="acad-login__title h3 mb-3"><?= $e->html('Choose a new password') ?></h1>
    <p class="text-muted mb-4">
        <?= $e->html('Use at least 12 characters. Avoid reusing an old password.') ?>
    </p>

    <?php if ($error !== null && $error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/reset-password" class="acad-login__panel">
        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
        <div class="mb-3">
            <label class="form-label" for="password"><?= $e->html('New password') ?></label>
            <div class="input-group">
                <input
                    class="form-control"
                    type="password"
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    minlength="12"
                    maxlength="128"
                    data-acad-password-input
                >
                <button
                    class="btn btn-outline-secondary"
                    type="button"
                    data-acad-password-toggle
                    aria-controls="password"
                    aria-pressed="false"
                >
                    <?= $e->html('Show') ?>
                </button>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="password_confirm"><?= $e->html('Confirm password') ?></label>
            <input
                class="form-control"
                type="password"
                id="password_confirm"
                name="password_confirm"
                required
                autocomplete="new-password"
                minlength="12"
                maxlength="128"
            >
        </div>
        <button type="submit" class="btn btn-primary w-100"><?= $e->html('Update password') ?></button>
    </form>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
