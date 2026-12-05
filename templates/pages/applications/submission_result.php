<?php

declare(strict_types=1);

use Academy\Application\Admissions\ApplicationSubmissionBlockerPresenter;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var \Academy\Application\Admissions\ApplicationWorkspaceView $view */
/** @var bool $ok */

$application = $view->application;
$blockerItems = ApplicationSubmissionBlockerPresenter::presentMany($view->blockers, $application->applicationId);

ob_start();
?>
<div class="acad-submission-result">
    <?php
    $crumbs = [
        ['label' => 'My learning', 'href' => '/dashboard'],
        ['label' => 'Application', 'href' => '/applications/' . $application->applicationId],
        ['label' => 'Submitted'],
    ];
    require dirname(__DIR__, 2) . '/partials/page_nav.php';
    ?>
    <?php if ($ok): ?>
        <div class="alert alert-success" role="status">
            <h1 class="h4 mb-2"><?= $e->html('Application submitted') ?></h1>
            <p class="mb-0">
                <?= $e->html('Your application ' . $application->applicationNumber . ' is now with the academy for the next step.') ?>
            </p>
        </div>
    <?php else: ?>
        <section class="acad-next-step mb-3" aria-labelledby="submission-failed-heading">
            <h1 id="submission-failed-heading" class="h4 mb-2"><?= $e->html('Submission could not be completed') ?></h1>
            <?php if ($blockerItems !== []): ?>
                <p class="text-muted small mb-3"><?= $e->html('Resolve these items, then try again.') ?></p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($blockerItems as $item): ?>
                        <li class="acad-next-step__item">
                            <div>
                                <div class="fw-semibold"><?= $e->html($item['label']) ?></div>
                                <div class="small text-muted"><?= $e->html($item['detail']) ?></div>
                            </div>
                            <?php if ($item['href'] !== null && $item['action'] !== null): ?>
                                <a class="btn btn-primary" href="<?= $e->attr($item['href']) ?>"><?= $e->html($item['action']) ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="mb-0"><?= $e->html('Please review your application and try again.') ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <p class="mt-3 mb-0"><a href="/applications/<?= $e->attr($application->applicationId) ?>" class="acad-page-nav__link"><?= $e->html('Back to application') ?></a></p>
</div>
<?php
$content = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
