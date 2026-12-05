<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Application\Admissions\ApplicationWorkspaceView $view */
/** @var string|null $error */

$application = $view->application;

ob_start();
?>
<div class="acad-application-edit">
    <?php
    $crumbs = [
        ['label' => 'My learning', 'href' => '/dashboard'],
        ['label' => 'Application', 'href' => '/applications/' . $application->applicationId],
        ['label' => 'Declaration'],
    ];
    require dirname(__DIR__, 2) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('Application declaration') ?></p>
        <h1 class="acad-page-header__title mb-2"><?= $e->html($application->applicationNumber) ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('Confirm that the information in your application and profile is accurate.') ?>
        </p>
    </header>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <section class="acad-ops-panel">
        <h2 class="h5 mb-2"><?= $e->html('Declaration') ?></h2>
        <p class="text-muted small mb-3"><?= $e->html('Version ' . $view->requiredDeclarationVersion) ?></p>

        <?php if ($view->declarationAccepted): ?>
            <div class="alert alert-success mb-0" role="status">
                <?= $e->html('You have already accepted this declaration.') ?>
            </div>
        <?php else: ?>
            <form method="post" action="/applications/<?= $e->attr($application->applicationId) ?>">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="declaration" required>
                    <label class="form-check-label" for="declaration">
                        <?= $e->html('I confirm the information I have provided is accurate and I accept the terms of this declaration.') ?>
                    </label>
                </div>
                <button type="submit" class="btn btn-primary"><?= $e->html('Accept declaration') ?></button>
            </form>
        <?php endif; ?>
    </section>

    <p class="mt-3 mb-0">
        <a href="/applications/<?= $e->attr($application->applicationId) ?>" class="acad-page-nav__link"><?= $e->html('Back to application') ?></a>
    </p>
</div>
<?php
$content = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
