<?php

declare(strict_types=1);

use Academy\Application\Admissions\ApplicationSubmissionBlockerPresenter;
use Academy\Domain\Admissions\ApplicationStatus;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Application\Admissions\ApplicationWorkspaceView $view */
/** @var string|null $flashOk */

$application = $view->application;
$blockerItems = ApplicationSubmissionBlockerPresenter::presentMany($view->blockers, $application->applicationId);
$hasRequirements = $view->requirements !== [];
$uploadedCount = count($view->currentDocumentsByRequirementId);
$mandatoryCount = 0;
foreach ($view->requirements as $requirement) {
    if ($requirement->mandatory) {
        ++$mandatoryCount;
    }
}

$statusPill = match ($application->status) {
    ApplicationStatus::DRAFT => 'acad-pill acad-pill--neutral',
    ApplicationStatus::PAYMENT_PENDING => 'acad-pill acad-pill--info',
    ApplicationStatus::ADMITTED => 'acad-pill acad-pill--success',
    ApplicationStatus::REJECTED => 'acad-pill acad-pill--danger',
    ApplicationStatus::RESUBMISSION_REQUESTED => 'acad-pill acad-pill--warning',
    default => 'acad-pill acad-pill--info',
};

$statusLabel = match ($application->status) {
    ApplicationStatus::DRAFT => 'Draft',
    ApplicationStatus::SUBMITTED => 'Submitted',
    ApplicationStatus::DOCUMENTS_INCOMPLETE => 'Documents incomplete',
    ApplicationStatus::UNDER_REVIEW => 'Under review',
    ApplicationStatus::RESUBMISSION_REQUESTED => 'Corrections requested',
    ApplicationStatus::PAYMENT_PENDING => 'Payment pending',
    ApplicationStatus::AWAITING_VERIFICATION => 'Awaiting verification',
    ApplicationStatus::ADMITTED => 'Admitted',
    ApplicationStatus::REJECTED => 'Not approved',
    ApplicationStatus::WITHDRAWN => 'Withdrawn',
    ApplicationStatus::EXPIRED => 'Expired',
    default => ucwords(str_replace('_', ' ', $application->status)),
};

$profilePercent = max(0, min(100, (int) $view->profileCompleteness->percentage));

ob_start();
?>
<div class="acad-application-detail">
    <?php
    $crumbs = [
        ['label' => 'My learning', 'href' => '/dashboard'],
        ['label' => 'Application'],
    ];
    require dirname(__DIR__, 2) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('My application') ?></p>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h1 class="acad-page-header__title mb-0"><?= $e->html($application->applicationNumber) ?></h1>
            <span class="<?= $e->attr($statusPill) ?>"><?= $e->html($statusLabel) ?></span>
        </div>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('Finish the checklist below, then submit when everything is ready.') ?>
        </p>
    </header>

    <?php if ($flashOk === 'resubmitted'): ?>
        <div class="alert alert-success" role="status"><?= $e->html('Your corrections have been resubmitted for review.') ?></div>
    <?php endif; ?>

    <?php if ($application->status === ApplicationStatus::RESUBMISSION_REQUESTED): ?>
        <div class="alert alert-warning" role="status">
            <?= $e->html('Your reviewer has requested document corrections.') ?>
            <a class="alert-link" href="/applications/<?= $e->attr($application->applicationId) ?>/corrections"><?= $e->html('View corrections') ?></a>
        </div>
    <?php endif; ?>

    <?php if ($application->status === ApplicationStatus::PAYMENT_PENDING): ?>
        <div class="alert alert-info" role="status">
            <?= $e->html('Your application has been approved. Continue to payment when you are ready.') ?>
            <a class="alert-link" href="/applications/<?= $e->attr($application->applicationId) ?>/payment"><?= $e->html('Go to payment') ?></a>
        </div>
    <?php endif; ?>

    <?php if ($application->status === ApplicationStatus::REJECTED): ?>
        <div class="alert alert-danger" role="status">
            <?= $e->html('Your application was not approved.') ?>
        </div>
    <?php endif; ?>

    <?php if ($view->canReapply): ?>
        <div class="alert alert-info" role="status">
            <p class="mb-2"><?= $e->html('You can start a new application for this batch. Your previous application stays on record.') ?></p>
            <form method="post" action="/applications" class="d-inline">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <input type="hidden" name="batch_id" value="<?= $e->attr((string) $application->batchId) ?>">
                <button type="submit" class="btn btn-primary"><?= $e->html('Apply again') ?></button>
            </form>
        </div>
    <?php elseif ($view->continueApplicationId !== null): ?>
        <div class="alert alert-info" role="status">
            <?= $e->html('You already started a new application for this batch.') ?>
            <a class="alert-link" href="/applications/<?= $e->attr((string) $view->continueApplicationId) ?>"><?= $e->html('Continue application') ?></a>
        </div>
    <?php endif; ?>

    <?php if ($application->isDraft()): ?>
        <?php if ($blockerItems !== []): ?>
            <section class="acad-next-step mb-4" aria-labelledby="application-checklist-heading">
                <h2 id="application-checklist-heading" class="h5 mb-2"><?= $e->html('Before you can submit') ?></h2>
                <p class="text-muted small mb-3"><?= $e->html('Resolve each item below. Links take you to the right place.') ?></p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($blockerItems as $item): ?>
                        <li class="acad-next-step__item">
                            <div>
                                <div class="acad-next-step__label fw-semibold"><?= $e->html($item['label']) ?></div>
                                <div class="small text-muted"><?= $e->html($item['detail']) ?></div>
                            </div>
                            <?php if ($item['href'] !== null && $item['action'] !== null): ?>
                                <a class="btn btn-primary" href="<?= $e->attr($item['href']) ?>"><?= $e->html($item['action']) ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php else: ?>
            <div class="alert alert-success" role="status"><?= $e->html('All submission requirements are met. You can submit this application.') ?></div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="acad-ops-panel mb-4">
        <h2 class="h6 text-uppercase text-muted mb-3"><?= $e->html('Application summary') ?></h2>
        <dl class="row mb-0 acad-application-summary">
            <dt class="col-sm-4"><?= $e->html('Batch') ?></dt>
            <dd class="col-sm-8">#<?= $e->html($application->batchId) ?></dd>

            <dt class="col-sm-4"><?= $e->html('Course edition') ?></dt>
            <dd class="col-sm-8">#<?= $e->html($application->courseVersionId) ?></dd>

            <dt class="col-sm-4"><?= $e->html('Declaration') ?></dt>
            <dd class="col-sm-8">
                <?php if ($view->declarationAccepted): ?>
                    <span class="acad-pill acad-pill--success"><?= $e->html('Accepted') ?></span>
                <?php else: ?>
                    <span class="acad-pill acad-pill--warning"><?= $e->html('Not accepted yet') ?></span>
                <?php endif; ?>
            </dd>

            <dt class="col-sm-4"><?= $e->html('Profile completeness') ?></dt>
            <dd class="col-sm-8">
                <div class="acad-progress-inline" role="img" aria-label="<?= $e->attr($profilePercent . '% complete') ?>">
                    <div class="progress" style="height: 0.55rem; max-width: 12rem;">
                        <div
                            class="progress-bar<?= $profilePercent < 100 ? '' : ' bg-success' ?>"
                            style="width: <?= $e->attr((string) $profilePercent) ?>%;"
                        ></div>
                    </div>
                    <span class="small ms-2"><?= $e->html($profilePercent . '%') ?></span>
                </div>
            </dd>

            <?php if ($hasRequirements): ?>
                <dt class="col-sm-4"><?= $e->html('Documents') ?></dt>
                <dd class="col-sm-8">
                    <?= $e->html($uploadedCount . ' uploaded') ?>
                    <?php if ($mandatoryCount > 0): ?>
                        <span class="text-muted small"><?= $e->html(' · ' . $mandatoryCount . ' mandatory') ?></span>
                    <?php endif; ?>
                </dd>
            <?php endif; ?>

            <dt class="col-sm-4"><?= $e->html('Created') ?></dt>
            <dd class="col-sm-8"><?= $e->html($application->createdAt->format('d M Y H:i')) ?> UTC</dd>
        </dl>
    </div>

    <?php if ($application->isDraft()): ?>
        <div class="acad-page-header__actions">
            <a class="btn btn-outline-primary" href="/applications/<?= $e->attr($application->applicationId) ?>/edit"><?= $e->html('Edit declaration') ?></a>
            <?php if ($hasRequirements): ?>
                <a class="btn btn-outline-primary" href="/applications/<?= $e->attr($application->applicationId) ?>/documents"><?= $e->html('Manage documents') ?></a>
            <?php endif; ?>
            <a class="btn btn-outline-primary" href="/profile"><?= $e->html('Update profile') ?></a>
            <?php if ($view->canSubmit()): ?>
                <form method="post" action="/applications/<?= $e->attr($application->applicationId) ?>/submit" class="d-inline">
                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                    <button type="submit" class="btn btn-primary"><?= $e->html('Submit application') ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php
$content = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
