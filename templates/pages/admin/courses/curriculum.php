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
/** @var bool $editable */
/** @var ?string $error */
/** @var ?string $flash */

$base = '/admin/courses/' . $course->courseId . '/versions/' . $version->versionId;
$versionBase = $base;
$chapterCount = count($modules);
$lessonCount = 0;
foreach ($modules as $node) {
    $lessonCount += count($node['content_items']);
}
$plural = static fn (int $n, string $one, string $many): string => (string) $n . ' ' . ($n === 1 ? $one : $many);
$releaseShort = static function (\Academy\Domain\Courses\Module $module): string {
    return match ($module->releaseRule) {
        ModuleReleaseRule::SEQUENTIAL => 'After previous chapter',
        ModuleReleaseRule::DAYS_AFTER_START => $module->releaseDay === null ? 'On a set day' : 'Opens on day ' . (string) $module->releaseDay,
        default => 'Open from the start',
    };
};
$kindHints = [
    LessonKind::TEXT => 'Plain text',
    LessonKind::RICH_TEXT => 'Bold, lists, links',
    LessonKind::PDF => 'Upload a PDF',
    LessonKind::VIDEO_EMBED => 'YouTube or Vimeo',
    LessonKind::VIDEO_LINK => 'Opens in a new tab',
    LessonKind::VIDEO_UPLOAD => 'Upload a video file',
    LessonKind::PODCAST => 'Audio link',
    LessonKind::AUDIO_UPLOAD => 'Upload an audio file',
    LessonKind::LIVE_SESSION => 'Scheduled class',
    LessonKind::QUIZ => 'Questions to pass',
];
$pageStyles = ['/assets/vendor/trumbowyg/ui/trumbowyg.min.css'];
$pageScripts = [
    '/assets/vendor/trumbowyg/trumbowyg.min.js',
    '/assets/js/acad/course-author.js',
];

ob_start();
?>
<div class="acad-admin-curriculum">
    <?php
    $crumbs = [
        ['label' => 'Courses', 'href' => '/admin/courses'],
        ['label' => $course->masterTitle, 'href' => '/admin/courses/' . $course->courseId],
        ['label' => 'Edition ' . (string) $version->versionNumber, 'href' => $base],
        ['label' => 'Chapters and lessons'],
    ];
    require dirname(__DIR__, 3) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-3">
        <h1 class="acad-page-header__title mb-1"><?= $e->html('Chapters and lessons') ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html($course->masterTitle) ?>
            · <?= $e->html('Edition ' . (string) $version->versionNumber) ?>
            · <?= $e->html($plural($chapterCount, 'chapter', 'chapters') . ', ' . $plural($lessonCount, 'lesson', 'lessons')) ?>
            · <?= $e->html($version->isLocked() ? 'Published, read only' : 'Draft, you can edit') ?>
        </p>
    </header>
    <?php
    $currentStep = 3;
    require dirname(__DIR__, 3) . '/partials/author_steps.php';
    ?>

    <?php if ($flash !== null): ?>
        <div class="alert alert-success" role="status"><?= $e->html($flash) ?></div>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <?php if (!$editable): ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span><?= $e->html('This edition is published, so chapters and lessons cannot be changed. Create the next edition to start from a copy.') ?></span>
            <?php
            $action = $base . '/clone';
            $buttonClass = 'btn btn-primary btn-sm';
            $label = 'Create the next edition';
            require dirname(__DIR__, 3) . '/partials/clone_edition_form.php';
            ?>
        </div>
    <?php endif; ?>

    <div class="acad-author-toolbar mb-3">
        <?php if ($editable): ?>
            <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="collapse"
                    data-bs-target="#add-chapter" aria-expanded="<?= $modules === [] ? 'true' : 'false' ?>" aria-controls="add-chapter">
                <?= $e->html('+ Add chapter') ?>
            </button>
        <?php endif; ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= $e->attr($base) ?>/preview"><?= $e->html('Preview as learner') ?></a>
        <?php if ($chapterCount > 1): ?>
            <span class="acad-author-toolbar__spacer"></span>
            <button class="btn btn-link btn-sm" type="button" data-acad-collapse-all="close"><?= $e->html('Collapse all') ?></button>
            <button class="btn btn-link btn-sm" type="button" data-acad-collapse-all="open"><?= $e->html('Expand all') ?></button>
        <?php endif; ?>
    </div>

    <?php if ($editable): ?>
        <div class="collapse<?= $modules === [] ? ' show' : '' ?> mb-4" id="add-chapter">
            <form method="post" action="<?= $e->attr($base . '/modules') ?>" class="acad-panel row g-3">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <div class="col-12">
                    <h2 class="h5 mb-0"><?= $e->html($modules === [] ? 'Start with your first chapter' : 'New chapter') ?></h2>
                    <p class="text-muted small mb-0"><?= $e->html('A chapter groups related lessons. You add the lessons next.') ?></p>
                </div>
                <?php
                $idSuffix = 'new';
                $chapter = null;
                require __DIR__ . '/_chapter_fields.php';
                ?>
                <div class="col-12 d-flex gap-2">
                    <button class="btn btn-primary" type="submit"><?= $e->html('Create chapter') ?></button>
                    <?php if ($modules !== []): ?>
                        <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#add-chapter"><?= $e->html('Cancel') ?></button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($modules === [] && !$editable): ?>
        <div class="acad-empty"><p class="mb-0"><?= $e->html('This edition has no chapters.') ?></p></div>
    <?php endif; ?>

    <?php foreach ($modules as $chapterIndex => $node): ?>
        <?php
        $module = $node['module'];
        $modulePath = $base . '/modules/' . $module->moduleId;
        $mid = (string) $module->moduleId;
        $lessons = $node['content_items'];
        $isFirstChapter = $chapterIndex === array_key_first($modules);
        $isLastChapter = $chapterIndex === array_key_last($modules);
        ?>
        <section class="acad-chapter mb-3" id="chapter-<?= $e->attr($mid) ?>">
            <header class="acad-chapter__head">
                <button class="acad-chapter__toggle" type="button" data-bs-toggle="collapse"
                        data-bs-target="#chapter-body-<?= $e->attr($mid) ?>" aria-expanded="true"
                        aria-controls="chapter-body-<?= $e->attr($mid) ?>">
                    <span class="acad-chapter__num"><?= $e->html((string) ($chapterIndex + 1)) ?></span>
                    <span class="acad-chapter__text">
                        <span class="acad-chapter__title"><?= $e->html($module->title) ?></span>
                        <span class="acad-chapter__meta">
                            <?= $e->html($plural(count($lessons), 'lesson', 'lessons')) ?>
                            · <?= $e->html($releaseShort($module)) ?>
                            <?php if (!$module->mandatoryFlag): ?>
                                · <?= $e->html('Optional') ?>
                            <?php endif; ?>
                        </span>
                    </span>
                </button>
                <?php if ($editable): ?>
                    <div class="acad-chapter__tools">
                        <form method="post" action="<?= $e->attr($modulePath . '/move') ?>" class="acad-move">
                            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                            <button class="btn btn-outline-secondary btn-sm" type="submit" name="direction" value="up"
                                    aria-label="<?= $e->attr('Move chapter up') ?>" title="<?= $e->attr('Move up') ?>"<?= $isFirstChapter ? ' disabled' : '' ?>>&#9650;</button>
                            <button class="btn btn-outline-secondary btn-sm" type="submit" name="direction" value="down"
                                    aria-label="<?= $e->attr('Move chapter down') ?>" title="<?= $e->attr('Move down') ?>"<?= $isLastChapter ? ' disabled' : '' ?>>&#9660;</button>
                        </form>
                        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse"
                                data-bs-target="#chapter-settings-<?= $e->attr($mid) ?>" aria-expanded="false"
                                aria-controls="chapter-settings-<?= $e->attr($mid) ?>">
                            <?= $e->html('Chapter settings') ?>
                        </button>
                        <form method="post" action="<?= $e->attr($modulePath . '/delete') ?>"
                              data-acad-confirm="<?= $e->attr('Delete the chapter "' . $module->title . '"? This cannot be undone.') ?>">
                            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                            <button class="btn btn-outline-danger btn-sm" type="submit"
                                    <?= $lessons !== [] ? 'disabled title="' . $e->attr('Remove its lessons first') . '"' : '' ?>>
                                <?= $e->html('Delete') ?>
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </header>

            <div class="collapse show" id="chapter-body-<?= $e->attr($mid) ?>" data-acad-chapter-body>
                <div class="acad-chapter__body">
                    <?php if ($editable): ?>
                        <div class="collapse mb-3" id="chapter-settings-<?= $e->attr($mid) ?>">
                            <form method="post" action="<?= $e->attr($modulePath) ?>" class="row g-3 acad-subpanel">
                                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                <?php
                                $idSuffix = 'edit-' . $mid;
                                $chapter = $module;
                                require __DIR__ . '/_chapter_fields.php';
                                ?>
                                <div class="col-12 d-flex gap-2">
                                    <button class="btn btn-primary btn-sm" type="submit"><?= $e->html('Save chapter') ?></button>
                                    <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse"
                                            data-bs-target="#chapter-settings-<?= $e->attr($mid) ?>"><?= $e->html('Cancel') ?></button>
                                </div>
                            </form>
                        </div>
                    <?php elseif ($module->description !== ''): ?>
                        <p class="text-muted small"><?= $e->html($module->description) ?></p>
                    <?php endif; ?>

                    <?php if ($lessons === []): ?>
                        <p class="text-muted small mb-3"><?= $e->html($editable ? 'No lessons yet. Add the first one below.' : 'No lessons in this chapter.') ?></p>
                    <?php else: ?>
                        <ul class="acad-lessons list-unstyled mb-3">
                            <?php foreach ($lessons as $lessonIndex => $item): ?>
                                <?php
                                $cid = (string) $item->contentId;
                                $kind = LessonKind::fromItem($item);
                                $isFirstLesson = $lessonIndex === array_key_first($lessons);
                                $isLastLesson = $lessonIndex === array_key_last($lessons);
                                ?>
                                <li class="acad-lesson" id="lesson-<?= $e->attr($cid) ?>">
                                    <div class="acad-lesson__row">
                                        <span class="acad-lesson__index"><?= $e->html((string) ($lessonIndex + 1)) ?></span>
                                        <span class="acad-lesson__title"><?= $e->html($item->title) ?></span>
                                        <span class="acad-kind-badge"><?= $e->html(LessonKind::labelForItem($item)) ?></span>
                                        <?php if ($editable): ?>
                                            <span class="acad-lesson__tools">
                                                <form method="post" action="<?= $e->attr($modulePath . '/content/' . $cid . '/move') ?>" class="acad-move">
                                                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                                    <button class="btn btn-outline-secondary btn-sm" type="submit" name="direction" value="up"
                                                            aria-label="<?= $e->attr('Move lesson up') ?>" title="<?= $e->attr('Move up') ?>"<?= $isFirstLesson ? ' disabled' : '' ?>>&#9650;</button>
                                                    <button class="btn btn-outline-secondary btn-sm" type="submit" name="direction" value="down"
                                                            aria-label="<?= $e->attr('Move lesson down') ?>" title="<?= $e->attr('Move down') ?>"<?= $isLastLesson ? ' disabled' : '' ?>>&#9660;</button>
                                                </form>
                                                <?php if ($kind === LessonKind::QUIZ): ?>
                                                    <a class="btn btn-outline-primary btn-sm"
                                                       href="/admin/content-items/<?= $e->attr($cid) ?>/assessment"><?= $e->html('Edit quiz') ?></a>
                                                <?php endif; ?>
                                                <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse"
                                                        data-bs-target="#lesson-edit-<?= $e->attr($cid) ?>" aria-expanded="false"
                                                        aria-controls="lesson-edit-<?= $e->attr($cid) ?>"><?= $e->html('Edit') ?></button>
                                                <form method="post" action="<?= $e->attr($modulePath . '/content/' . $cid . '/delete') ?>"
                                                      data-acad-confirm="<?= $e->attr('Delete the lesson "' . $item->title . '"? This cannot be undone.') ?>">
                                                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                                    <button class="btn btn-outline-danger btn-sm" type="submit"><?= $e->html('Delete') ?></button>
                                                </form>
                                            </span>
                                        <?php elseif ($kind === LessonKind::QUIZ): ?>
                                            <span class="acad-lesson__tools">
                                                <a class="btn btn-outline-secondary btn-sm"
                                                   href="/admin/content-items/<?= $e->attr($cid) ?>/assessment"><?= $e->html('View quiz') ?></a>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($editable): ?>
                                        <div class="collapse" id="lesson-edit-<?= $e->attr($cid) ?>">
                                            <form method="post" enctype="multipart/form-data"
                                                  action="<?= $e->attr($modulePath . '/content/' . $cid) ?>"
                                                  class="row g-3 acad-subpanel" data-acad-lesson-form>
                                                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                                <div class="col-12">
                                                    <label class="form-label" for="lt_<?= $e->attr($cid) ?>"><?= $e->html('Lesson title') ?></label>
                                                    <input class="form-control" id="lt_<?= $e->attr($cid) ?>" name="title" required maxlength="255"
                                                           value="<?= $e->attr($item->title) ?>">
                                                </div>
                                                <?php
                                                $idSuffix = 'edit-' . $cid;
                                                $selectedKind = $kind;
                                                $lesson = $item;
                                                $lockedKind = true;
                                                require __DIR__ . '/_lesson_fields.php';
                                                ?>
                                                <div class="col-12 d-flex gap-2">
                                                    <button class="btn btn-primary btn-sm" type="submit"><?= $e->html('Save lesson') ?></button>
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse"
                                                            data-bs-target="#lesson-edit-<?= $e->attr($cid) ?>"><?= $e->html('Cancel') ?></button>
                                                </div>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if ($editable): ?>
                        <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="collapse"
                                data-bs-target="#add-lesson-<?= $e->attr($mid) ?>" aria-expanded="false"
                                aria-controls="add-lesson-<?= $e->attr($mid) ?>"><?= $e->html('+ Add lesson') ?></button>
                        <div class="collapse mt-3" id="add-lesson-<?= $e->attr($mid) ?>">
                            <form method="post" enctype="multipart/form-data"
                                  action="<?= $e->attr($modulePath . '/content') ?>" class="row g-3 acad-subpanel"
                                  data-acad-lesson-form>
                                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                <div class="col-12">
                                    <div class="form-label mb-2"><?= $e->html('1. What kind of lesson is it?') ?></div>
                                    <div class="acad-kind-picker" role="radiogroup" aria-label="<?= $e->attr('Lesson type') ?>">
                                        <?php foreach (LessonKind::labels() as $value => $label): ?>
                                            <?php $rid = 'kind_' . $mid . '_' . $value; ?>
                                            <input class="btn-check" type="radio" name="lesson_kind" id="<?= $e->attr($rid) ?>"
                                                   value="<?= $e->attr($value) ?>" data-acad-lesson-kind
                                                   <?= $value === LessonKind::TEXT ? 'checked' : '' ?>>
                                            <label class="btn btn-outline-secondary acad-kind-picker__tile" for="<?= $e->attr($rid) ?>">
                                                <span class="acad-kind-picker__name"><?= $e->html($label) ?></span>
                                                <span class="acad-kind-picker__hint"><?= $e->html($kindHints[$value] ?? '') ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="ctitle_<?= $e->attr($mid) ?>"><?= $e->html('2. Lesson title') ?></label>
                                    <input class="form-control" id="ctitle_<?= $e->attr($mid) ?>" name="title" required maxlength="255"
                                           placeholder="e.g. Understanding Obesity">
                                </div>
                                <?php
                                $idSuffix = 'new-' . $mid;
                                $selectedKind = LessonKind::TEXT;
                                $lesson = null;
                                $lockedKind = false;
                                require __DIR__ . '/_lesson_fields.php';
                                ?>
                                <div class="col-12 d-flex gap-2">
                                    <button class="btn btn-primary btn-sm" type="submit"><?= $e->html('Add lesson') ?></button>
                                    <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse"
                                            data-bs-target="#add-lesson-<?= $e->attr($mid) ?>"><?= $e->html('Cancel') ?></button>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php endforeach; ?>

    <?php if ($modules !== []): ?>
        <p class="d-flex justify-content-between align-items-center mt-4">
            <a class="btn btn-outline-secondary btn-sm" href="<?= $e->attr($base) ?>"><?= $e->html('Back to course details') ?></a>
            <a class="btn btn-primary btn-sm" href="<?= $e->attr($base) ?>/admission"><?= $e->html('Next: Eligibility') ?></a>
        </p>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
