<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $status */
/** @var \Academy\Application\Branding\AcademyBranding $branding */

$success = $status === 'success';

ob_start();
?>
<div class="acad-login mx-auto">
    <p class="acad-eyebrow mb-2"><?= $e->html($branding->name) ?></p>
    <h1 class="acad-login__title h3 mb-3"><?= $e->html($success ? 'Password updated' : 'Reset link unavailable') ?></h1>

    <div class="acad-login__panel">
        <?php if ($success): ?>
            <div class="alert alert-success mb-3" role="status">
                <?= $e->html('Your password has been updated. You can now sign in with your new password.') ?>
            </div>
            <a href="/login" class="btn btn-primary w-100"><?= $e->html('Sign in') ?></a>
        <?php else: ?>
            <div class="alert alert-warning mb-3" role="status">
                <?= $e->html('This password reset link is no longer valid. Request a new one to continue.') ?>
            </div>
            <a href="/forgot-password" class="btn btn-primary w-100"><?= $e->html('Request a new link') ?></a>
        <?php endif; ?>
    </div>

    <?php if (!$success): ?>
        <p class="mt-3 mb-0">
            <a href="/login" class="acad-page-nav__link"><?= $e->html('Back to sign in') ?></a>
        </p>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
