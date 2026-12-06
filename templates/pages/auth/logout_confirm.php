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
    <h1 class="acad-login__title h3 mb-3"><?= $e->html('Sign out') ?></h1>
    <p class="text-muted mb-4">
        <?= $e->html('Confirm that you want to end this session on this device.') ?>
    </p>

    <form method="post" action="/logout" class="acad-login__panel">
        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
        <button type="submit" class="btn btn-primary w-100"><?= $e->html('Sign out') ?></button>
    </form>

    <p class="mt-3 mb-0">
        <a href="/dashboard" class="acad-page-nav__link"><?= $e->html('Stay signed in') ?></a>
    </p>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
