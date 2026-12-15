<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $message */
/** @var string $requestId */
/** @var int $status */
/** @var string|null $debugDetail */
/** @var bool $showLogin */
/** @var string|null $homeHref */

$showLogin = $showLogin ?? false;
$homeHref = $homeHref ?? '/';

ob_start();
?>
<div class="acad-smoke-panel">
    <h1 class="h3 mb-3"><?= $e->html($title) ?></h1>
    <p class="mb-4"><?= $e->html($message) ?></p>
    <p class="mb-3 d-flex flex-wrap gap-2">
        <?php if ($showLogin): ?>
            <a class="btn btn-primary" href="/login"><?= $e->html('Sign in') ?></a>
        <?php endif; ?>
        <?php if (is_string($homeHref) && $homeHref !== ''): ?>
            <a class="btn btn-outline-secondary" href="<?= $e->attr($homeHref) ?>"><?= $e->html('Go to home') ?></a>
        <?php endif; ?>
    </p>
    <?php if ($requestId !== ''): ?>
        <p class="small text-secondary mb-0"><?= $e->html('If you contact support, share reference ') ?><code><?= $e->html($requestId) ?></code>.</p>
    <?php endif; ?>
    <?php if ($debugDetail !== null): ?>
        <p class="small text-secondary mt-3 mb-0"><?= $e->html($debugDetail) ?></p>
    <?php endif; ?>
</div>
<?php
$content = (string) ob_get_clean();
require dirname(__DIR__) . '/layouts/base.php';
