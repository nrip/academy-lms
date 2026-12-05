<?php

declare(strict_types=1);

use Academy\Domain\Courses\LessonKind;
use Academy\Domain\Courses\ModuleReleaseRule;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Domain\Courses\Course $course */
/** @var \Academy\Domain\Courses\CourseVersion $version */
/** @var list<array{module: \Academy\Domain\Courses\Module, content_items: list<\Academy\Domain\Courses\ContentItem>}> $modules */

$base = '/admin/courses/' . $course->courseId . '/versions/' . $version->versionId;

ob_start();
?>
<div class="acad-admin-preview">
    <?php
    $crumbs = [
        ['label' => 'Edition', 'href' => $base],
        ['label' => 'Learner preview'],
    ];
    require dirname(__DIR__, 3) . '/partials/page_nav.php';
    ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="btn btn-outline-primary btn-sm" href="<?= $e->attr($base . '/curriculum') ?>"><?= $e->html('Edit chapters') ?></a>
    </div>
    <div class="alert alert-info mb-3">
        <?= $e->html('Preview as learner — read-only outline. No enrolment is created and progress is not written.') ?>
    </div>
    <header class="acad-page-header mb-4">
        <h1 class="acad-page-header__title mb-1"><?= $e->html($course->masterTitle) ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('Edition ' . (string) $version->versionNumber . ' · ' . $version->title) ?>
        </p>
    </header>

    <?php if ($modules === []): ?>
        <div class="acad-empty">
            <p class="fw-semibold mb-1"><?= $e->html('No chapters yet') ?></p>
            <p class="text-muted mb-3"><?= $e->html('Add chapters and lessons before previewing the learner journey.') ?></p>
            <a class="btn btn-primary" href="<?= $e->attr($base . '/curriculum') ?>"><?= $e->html('Create your first chapter') ?></a>
        </div>
    <?php else: ?>
        <?php
        $chapterNumber = 0;
        foreach ($modules as $node):
            ++$chapterNumber;
            $module = $node['module'];
            ?>
            <section class="mb-4">
                <p class="small text-muted mb-1"><?= $e->html('Chapter ' . (string) $chapterNumber) ?></p>
                <h2 class="h5"><?= $e->html($module->title) ?></h2>
                <p class="small text-muted mb-1"><?= $e->html(ModuleReleaseRule::describe($module->releaseRule, $module->releaseDay)) ?></p>
                <?php if ($module->description !== ''): ?>
                    <p class="text-muted small"><?= $e->html($module->description) ?></p>
                <?php endif; ?>
                <?php if ($node['content_items'] === []): ?>
                    <p class="text-muted small"><?= $e->html('No lessons in this chapter yet.') ?></p>
                <?php else: ?>
                    <ul class="list-group">
                        <?php foreach ($node['content_items'] as $item): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <span><?= $e->html($item->title) ?></span>
                                <span class="badge text-bg-light border"><?= $e->html(LessonKind::labelForItem($item)) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
