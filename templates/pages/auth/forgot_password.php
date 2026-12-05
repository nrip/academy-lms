<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Application\Branding\AcademyBranding $branding */

ob_start();
?>
<div class="acad-login mx-auto">
    <p class="acad-eyebrow mb-2"><?= $e->html($branding->name) ?></p>
    <h1 class="acad-login__title h3 mb-3"><?= $e->html('Forgot password') ?></h1>
    <p class="text-muted mb-4">
        <?= $e->html('Enter your email and we will send reset instructions if an account exists.') ?>
    </p>

    <form method="post" action="/forgot-password" class="acad-login__panel">
        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
        <div class="mb-3">
            <label class="form-label" for="email"><?= $e->html('Email') ?></label>
            <input
                class="form-control"
                type="email"
                id="email"
                name="email"
                required
                autocomplete="username"
            >
        </div>
        <button type="submit" class="btn btn-primary w-100"><?= $e->html('Send reset link') ?></button>
    </form>

    <p class="mt-3 mb-0">
        <a href="/login" class="acad-page-nav__link"><?= $e->html('Back to sign in') ?></a>
    </p>
    <?php if ($branding->supportEmail !== ''): ?>
        <p class="mt-2 mb-0 small text-muted">
            <?= $e->html('Need help? Contact ') ?>
            <a href="mailto:<?= $e->attr($branding->supportEmail) ?>"><?= $e->html($branding->supportEmail) ?></a>
        </p>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
