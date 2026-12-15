<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var string|null $error */
/** @var string|null $notice */
/** @var string|null $return_to */
/** @var \Academy\Application\Branding\AcademyBranding $branding */

$notice = $notice ?? null;

ob_start();
?>
<div class="acad-login mx-auto">
    <p class="acad-eyebrow mb-2"><?= $e->html($branding->name) ?></p>
    <h1 class="acad-login__title h3 mb-3"><?= $e->html('Sign in') ?></h1>
    <p class="text-muted mb-4"><?= $e->html('Sign in with your academy account to continue.') ?></p>

    <?php if ($notice !== null && $notice !== ''): ?>
        <div class="alert alert-info" role="status"><?= $e->html($notice) ?></div>
    <?php endif; ?>

    <?php if ($error !== null && $error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/login" class="acad-login__panel">
        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
        <?php if (isset($return_to) && is_string($return_to) && $return_to !== ''): ?>
            <input type="hidden" name="return_to" value="<?= $e->attr($return_to) ?>">
        <?php endif; ?>
        <div class="mb-3">
            <label class="form-label" for="email"><?= $e->html('Email') ?></label>
            <input class="form-control" type="email" id="email" name="email" required autocomplete="username">
        </div>
        <div class="mb-3">
            <label class="form-label" for="password"><?= $e->html('Password') ?></label>
            <div class="input-group">
                <input class="form-control" type="password" id="password" name="password" required
                       autocomplete="current-password" data-acad-password-input>
                <button class="btn btn-outline-secondary" type="button" data-acad-password-toggle
                        aria-controls="password" aria-pressed="false">
                    <?= $e->html('Show') ?>
                </button>
            </div>
        </div>
        <button type="submit" class="btn btn-primary w-100"><?= $e->html('Sign in') ?></button>
    </form>
    <p class="mt-3 mb-0"><a href="/forgot-password"><?= $e->html('Forgot password?') ?></a></p>
    <p class="mt-2 mb-0">
        <?= $e->html('New here?') ?>
        <a href="/register"><?= $e->html('Create an account') ?></a>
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
