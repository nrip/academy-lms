<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $formAction */
/** @var string $csrf */
/** @var bool $hasCookie */
/** @var \Academy\Application\Branding\AcademyBranding $branding */

ob_start();
?>
<div class="acad-login mx-auto">
    <p class="acad-eyebrow mb-2"><?= $e->html($branding->name) ?></p>
    <h1 class="acad-login__title h3 mb-3"><?= $e->html('Confirm password reset') ?></h1>

    <?php if ($hasCookie): ?>
        <p class="text-muted mb-4">
            <?= $e->html('Click confirm to continue resetting your password.') ?>
        </p>
        <form method="post" action="<?= $e->attr($formAction) ?>" class="acad-login__panel">
            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
            <button type="submit" class="btn btn-primary w-100"><?= $e->html('Confirm password reset') ?></button>
        </form>
    <?php else: ?>
        <div class="alert alert-warning" role="status">
            <?= $e->html('This confirmation link is no longer valid.') ?>
        </div>
        <p class="mb-0">
            <a href="/forgot-password" class="btn btn-primary"><?= $e->html('Request a new link') ?></a>
        </p>
    <?php endif; ?>

    <p class="mt-3 mb-0">
        <a href="/login" class="acad-page-nav__link"><?= $e->html('Back to sign in') ?></a>
    </p>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
