<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Domain\Courses\Course $course */
/** @var \Academy\Domain\Courses\CourseVersion $version */
/** @var list<\Academy\Domain\Courses\Batch> $batches */
/** @var ?string $error */
/** @var ?string $flash */
/** @var array<string, mixed>|null $posted */

$posted = $posted ?? null;
$batches = $batches ?? [];
$val = static function (string $key, string $fallback) use ($posted, $version): string {
    if (is_array($posted) && array_key_exists($key, $posted)) {
        return (string) $posted[$key];
    }

    return match ($key) {
        'title' => $version->title,
        'description' => $version->description,
        'learning_objectives' => $version->learningObjectives,
        'intended_audience' => $version->intendedAudience,
        'syllabus_summary' => $version->syllabusSummary,
        'delivery_type' => $version->deliveryType,
        'duration_text' => $version->durationText,
        'validity_period_days' => $version->validityPeriodDays === null ? '' : (string) $version->validityPeriodDays,
        'standard_fee' => $version->standardFee,
        'gst_rate' => $version->gstRate,
        'currency' => $version->currency,
        'certificate_type' => $version->certificateType,
        default => $fallback,
    };
};

$versionBase = '/admin/courses/' . $course->courseId . '/versions/' . $version->versionId;
/** @var array{chapters: int, lessons: int} $outline */
$outline = $outline ?? ['chapters' => 0, 'lessons' => 0];
/** @var \Academy\Application\Courses\CoursePublishReadinessChecklist|null $readiness */
$readiness = $readiness ?? new \Academy\Application\Courses\CoursePublishReadinessChecklist([]);
$readinessDone = static function (string $key) use ($readiness): bool {
    foreach ($readiness->items as $item) {
        if ($item['key'] === $key) {
            return $item['done'];
        }
    }

    return false;
};
$stepDone = [
    1 => $readinessDone('info') && $readinessDone('fee'),
    2 => $readinessDone('chapters') && $readinessDone('lessons'),
    3 => $readinessDone('eligibility'),
    4 => $readiness->items !== [] && $readiness->requiredComplete(),
];
$nextItem = null;
foreach ($readiness->items as $item) {
    if ($item['required'] && !$item['done']) {
        $nextItem = $item;
        break;
    }
}
$pageScripts = ['/assets/js/acad/course-author.js'];
$batchLabel = static function (string $status): string {
    return match ($status) {
        'open_for_applications' => 'Open for applications',
        'open_for_enrolment' => 'Open for enrolment',
        'in_progress' => 'In progress',
        'planned' => 'Planned',
        'full' => 'Full',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'archived' => 'Archived',
        default => 'Batch',
    };
};

ob_start();
?>
<div class="acad-admin-course-version">
    <?php
    $crumbs = [
        ['label' => 'Courses', 'href' => '/admin/courses'],
        ['label' => $course->masterTitle, 'href' => '/admin/courses/' . $course->courseId],
        ['label' => 'Edition ' . (string) $version->versionNumber],
    ];
    require dirname(__DIR__, 3) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-3 d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h1 class="acad-page-header__title mb-1"><?= $e->html($course->masterTitle) ?></h1>
            <p class="acad-page-header__lead mb-0">
                <?= $e->html('Edition ' . (string) $version->versionNumber) ?>
                · <?= $e->html($version->isPublished() ? 'Published, read only' : ($version->isLocked() ? 'Locked, read only' : 'Draft, you can edit')) ?>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="<?= $e->attr($versionBase) ?>/preview"><?= $e->html('Preview as learner') ?></a>
            <?php if ($version->isLocked()): ?>
                <?php
                $action = $versionBase . '/clone';
                $buttonClass = 'btn btn-primary btn-sm';
                $label = 'Create the next edition';
                require dirname(__DIR__, 3) . '/partials/clone_edition_form.php';
                ?>
            <?php endif; ?>
            <div class="dropdown">
                <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <?= $e->html('More') ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <?php if (!$version->isLocked()): ?>
                    <li>
                        <form method="post" action="<?= $e->attr($versionBase) ?>/clone">
                            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                            <button class="dropdown-item" type="submit"><?= $e->html('Create the next edition') ?></button>
                        </form>
                    </li>
                    <?php endif; ?>
                    <?php if ($version->isLocked()): ?>
                        <li><a class="dropdown-item" href="<?= $e->attr($versionBase) ?>/batches/new"><?= $e->html('Create batch') ?></a></li>
                    <?php endif; ?>
                    <?php if ($course->slug !== '' && $version->isPublished()): ?>
                        <li><a class="dropdown-item" href="/courses/<?= $e->attr($course->slug) ?>" target="_blank" rel="noopener"><?= $e->html('View catalogue page') ?></a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </header>
    <?php
    $currentStep = 1;
    require dirname(__DIR__, 3) . '/partials/author_steps.php';
    ?>
    <?php if ($flash !== null): ?>
        <div class="alert alert-success" role="status"><?= $e->html($flash) ?></div>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <?php if (!$version->isLocked() && $readiness->items !== []): ?>
        <div class="acad-next-step mb-4">
            <?php if ($nextItem !== null): ?>
                <div>
                    <div class="acad-next-step__label"><?= $e->html('Next step') ?></div>
                    <div class="fw-semibold"><?= $e->html($nextItem['label']) ?></div>
                    <div class="small text-muted"><?= $e->html($nextItem['help']) ?></div>
                </div>
                <?php if ($nextItem['href'] !== null): ?>
                    <a class="btn btn-primary" href="<?= $e->attr($nextItem['href']) ?>"><?= $e->html('Continue') ?></a>
                <?php endif; ?>
            <?php else: ?>
                <div>
                    <div class="acad-next-step__label"><?= $e->html('All required steps are done') ?></div>
                    <div class="small text-muted"><?= $e->html('Review the checklist below, then publish when you are ready.') ?></div>
                </div>
                <a class="btn btn-success" href="#publish"><?= $e->html('Review & publish') ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($version->isLocked()): ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <p class="mb-1 fw-semibold"><?= $e->html('This edition is published and cannot be edited.') ?></p>
                <p class="mb-0"><?= $e->html('Create the next edition to start from a copy of this one. The published edition stays as learners see it.') ?></p>
            </div>
            <?php
            $action = $versionBase . '/clone';
            $buttonClass = 'btn btn-primary';
            $label = 'Create the next edition';
            require dirname(__DIR__, 3) . '/partials/clone_edition_form.php';
            ?>
        </div>
        <section class="acad-panel mb-4">
            <dl class="row mb-0">
                <dt class="col-sm-3"><?= $e->html('Title') ?></dt><dd class="col-sm-9"><?= $e->html($version->title) ?></dd>
                <dt class="col-sm-3"><?= $e->html('Fee') ?></dt>
                <dd class="col-sm-9"><?= $e->html($version->currency . ' ' . $version->standardFee . ' + GST ' . $version->gstRate . '%') ?></dd>
                <dt class="col-sm-3"><?= $e->html('Delivery') ?></dt><dd class="col-sm-9"><?= $e->html($version->deliveryType . ' · ' . $version->durationText) ?></dd>
                <dt class="col-sm-3"><?= $e->html('Description') ?></dt><dd class="col-sm-9"><?= $e->html($version->description) ?></dd>
                <dt class="col-sm-3"><?= $e->html('Contents') ?></dt>
                <dd class="col-sm-9">
                    <?= $e->html((string) $outline['chapters'] . ' chapters, ' . (string) $outline['lessons'] . ' lessons') ?>
                    · <a href="<?= $e->attr($versionBase) ?>/curriculum"><?= $e->html('View chapters') ?></a>
                </dd>
            </dl>
        </section>
    <?php else: ?>
        <form method="post" action="<?= $e->attr($versionBase) ?>" class="acad-course-form mb-4">
            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">

            <section class="acad-panel mb-3" id="about">
                <h2 class="h5"><?= $e->html('About the course') ?></h2>
                <p class="text-muted small"><?= $e->html('This is what learners read on the course page.') ?></p>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="title"><?= $e->html('Title') ?></label>
                        <input class="form-control" id="title" name="title" required value="<?= $e->attr($val('title', '')) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="description"><?= $e->html('Description') ?></label>
                        <textarea class="form-control" id="description" name="description" rows="4" required><?= $e->html($val('description', '')) ?></textarea>
                        <div class="form-text"><?= $e->html('Two or three sentences on what the course covers.') ?></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="learning_objectives"><?= $e->html('What learners will achieve') ?></label>
                        <textarea class="form-control" id="learning_objectives" name="learning_objectives" rows="3" required><?= $e->html($val('learning_objectives', '')) ?></textarea>
                        <div class="form-text"><?= $e->html('Learning objectives. One per line works well.') ?></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="intended_audience"><?= $e->html('Who it is for') ?></label>
                        <textarea class="form-control" id="intended_audience" name="intended_audience" rows="3" required><?= $e->html($val('intended_audience', '')) ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="syllabus_summary"><?= $e->html('Syllabus summary') ?></label>
                        <textarea class="form-control" id="syllabus_summary" name="syllabus_summary" rows="3" required><?= $e->html($val('syllabus_summary', '')) ?></textarea>
                    </div>
                </div>
            </section>

            <section class="acad-panel mb-3" id="delivery">
                <h2 class="h5"><?= $e->html('How it is delivered') ?></h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="delivery_type"><?= $e->html('Delivery type') ?></label>
                        <input class="form-control" id="delivery_type" name="delivery_type" required placeholder="e.g. online or blended"
                               value="<?= $e->attr($val('delivery_type', '')) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="duration_text"><?= $e->html('Duration') ?></label>
                        <input class="form-control" id="duration_text" name="duration_text" required placeholder="e.g. 6 weeks, self-paced"
                               value="<?= $e->attr($val('duration_text', '')) ?>">
                    </div>
                </div>
            </section>

            <section class="acad-panel mb-3" id="pricing">
                <h2 class="h5"><?= $e->html('Fee') ?></h2>
                <div class="row g-3">
                    <div class="col-sm-5 col-md-4">
                        <label class="form-label" for="standard_fee"><?= $e->html('Standard fee') ?></label>
                        <input class="form-control" id="standard_fee" name="standard_fee" required inputmode="decimal" placeholder="e.g. 15000.00"
                               data-acad-fee value="<?= $e->attr($val('standard_fee', '')) ?>">
                    </div>
                    <div class="col-sm-4 col-md-4">
                        <label class="form-label" for="gst_rate"><?= $e->html('GST rate %') ?></label>
                        <input class="form-control" id="gst_rate" name="gst_rate" required inputmode="decimal" placeholder="e.g. 18"
                               data-acad-gst value="<?= $e->attr($val('gst_rate', '')) ?>">
                    </div>
                    <div class="col-sm-3 col-md-4">
                        <label class="form-label" for="currency"><?= $e->html('Currency') ?></label>
                        <input class="form-control" id="currency" name="currency" required maxlength="3"
                               data-acad-currency value="<?= $e->attr($val('currency', 'INR')) ?>">
                    </div>
                    <div class="col-12">
                        <div class="acad-fee-preview" data-acad-fee-total aria-live="polite"></div>
                    </div>
                </div>
            </section>

            <section class="acad-panel mb-3" id="certificate">
                <h2 class="h5"><?= $e->html('Certificate') ?></h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="certificate_type"><?= $e->html('Certificate type') ?></label>
                        <input class="form-control" id="certificate_type" name="certificate_type" required placeholder="e.g. Certificate of Completion"
                               value="<?= $e->attr($val('certificate_type', '')) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="validity_period_days"><?= $e->html('Valid for (days, optional)') ?></label>
                        <input class="form-control" id="validity_period_days" name="validity_period_days" inputmode="numeric"
                               placeholder="Leave empty if it does not expire" value="<?= $e->attr($val('validity_period_days', '')) ?>">
                    </div>
                </div>
            </section>

            <div class="acad-savebar">
                <span class="text-muted small d-none d-sm-inline"><?= $e->html('Saving keeps this edition a draft.') ?></span>
                <span class="d-flex gap-2 ms-auto">
                    <button class="btn btn-primary" type="submit"><?= $e->html('Save draft') ?></button>
                    <a class="btn btn-outline-primary" href="<?= $e->attr($versionBase) ?>/curriculum"><?= $e->html('Next: Chapters & lessons') ?></a>
                </span>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($batches !== []): ?>
        <div class="mb-4">
            <h2 class="h5"><?= $e->html('Batches') ?></h2>
            <ul class="list-group">
                <?php foreach ($batches as $batch): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>
                            <?= $e->html($batch->batchCode . ' — ' . $batch->name) ?>
                            <span class="text-muted small"><?= $e->html('(' . $batchLabel($batch->status) . ')') ?></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php elseif ($version->isLocked()): ?>
        <div class="acad-empty mb-4">
            <p class="mb-1 fw-semibold"><?= $e->html('No batches yet') ?></p>
            <p class="text-muted small mb-2"><?= $e->html('Create a batch so learners can apply to this edition.') ?></p>
            <a class="btn btn-outline-success btn-sm" href="<?= $e->attr($versionBase) ?>/batches/new"><?= $e->html('Create batch') ?></a>
        </div>
    <?php endif; ?>

    <?php
    $showPublishAction = !$version->isLocked();
    $publishAction = $versionBase . '/publish';
    $locked = $version->isLocked();
    require dirname(__DIR__, 3) . '/partials/publish_readiness.php';
    ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
