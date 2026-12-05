<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var \Academy\Application\Branding\AcademyBranding $branding */

ob_start();
?>
<div class="acad-login mx-auto">
    <p class="acad-eyebrow mb-2"><?= $e->html($branding->name) ?></p>
    <h1 class="acad-login__title h3 mb-3"><?= $e->html('Check your email') ?></h1>
    <div class="acad-login__panel">
        <p class="mb-0">
            <?= $e->html('If an account matches that email, password reset instructions have been sent. Check your inbox and spam folder.') ?>
        </p>
    </div>
    <p class="mt-3 mb-0">
        <a href="/login" class="btn btn-primary"><?= $e->html('Back to sign in') ?></a>
    </p>
    <?php if ($branding->supportEmail !== ''): ?>
        <p class="mt-3 mb-0 small text-muted">
            <?= $e->html('Need help? Contact ') ?>
            <a href="mailto:<?= $e->attr($branding->supportEmail) ?>"><?= $e->html($branding->supportEmail) ?></a>
        </p>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
