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
            · <?= $e->html($version->isLocked() ? 'Published — cannot be changed' : 'Draft (editable)') ?>
        </p>
    </header>
    <nav class="acad-author-steps mb-3" aria-label="Course setup">
        <a class="acad-author-steps__item" href="<?= $e->attr($base) ?>"><?= $e->html('1. Course details') ?></a>
        <span class="acad-author-steps__item acad-author-steps__item--current"><?= $e->html('2. Chapters & lessons') ?></span>
        <a class="acad-author-steps__item" href="<?= $e->attr($base) ?>/admission"><?= $e->html('3. Eligibility') ?></a>
        <a class="acad-author-steps__item" href="<?= $e->attr($base) ?>#pricing"><?= $e->html('4. Pricing') ?></a>
        <a class="acad-author-steps__item" href="<?= $e->attr($base) ?>#publish"><?= $e->html('5. Review & publish') ?></a>
    </nav>
    <p class="mb-3">
        <a class="btn btn-outline-secondary btn-sm" href="<?= $e->attr($base) ?>/preview"><?= $e->html('Preview as learner') ?></a>
    </p>

    <?php if ($flash !== null): ?>
        <div class="alert alert-success"><?= $e->html($flash) ?></div>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="alert alert-danger"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <?php if (!$editable): ?>
        <div class="alert alert-warning">
            <?= $e->html('This edition is published. Chapters and lessons cannot be changed. Create the next edition from the course page to edit.') ?>
        </div>
    <?php endif; ?>

    <section class="mb-4">
        <h2 class="h5"><?= $e->html('Outline') ?></h2>
        <?php if ($modules === []): ?>
            <p class="text-muted mb-2"><?= $e->html('No chapters yet.') ?></p>
            <p class="mb-0"><?= $e->html('Create your first chapter below, then add lessons to it.') ?></p>
        <?php else: ?>
            <ol class="list-group list-group-numbered mb-0">
                <?php foreach ($modules as $node): ?>
                    <?php $module = $node['module']; ?>
                    <li class="list-group-item">
                        <div class="fw-semibold"><?= $e->html('Chapter ' . (string) $module->sequence . ': ' . $module->title) ?></div>
                        <?php if ($module->description !== ''): ?>
                            <div class="small text-muted"><?= $e->html($module->description) ?></div>
                        <?php endif; ?>
                        <div class="small text-muted"><?= $e->html(ModuleReleaseRule::describe($module->releaseRule, $module->releaseDay)) ?></div>
                        <?php if ($node['content_items'] === []): ?>
                            <div class="small text-muted mt-1"><?= $e->html('No lessons yet. Add your first lesson below.') ?></div>
                        <?php else: ?>
                            <ul class="mt-2 mb-0">
                                <?php foreach ($node['content_items'] as $item): ?>
                                    <li>
                                        <?= $e->html($item->title) ?>
                                        <span class="text-muted small">(<?= $e->html(LessonKind::labelForItem($item)) ?>)</span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <?php if ($editable): ?>
        <section class="mb-5 border-top pt-4">
            <h2 class="h5"><?= $e->html('Add chapter') ?></h2>
            <form method="post" action="<?= $e->attr($base . '/modules') ?>" class="row g-3">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <div class="col-md-6">
                    <label class="form-label" for="module_title"><?= $e->html('Title') ?></label>
                    <input class="form-control" id="module_title" name="title" required maxlength="255"
                           placeholder="e.g. Introduction to Metabolic Health">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="release_rule"><?= $e->html('Release rule') ?></label>
                    <select class="form-select" id="release_rule" name="release_rule" data-acad-release-rule>
                        <option value="immediate" selected><?= $e->html('Open when the course opens') ?></option>
                        <option value="sequential"><?= $e->html('After the previous chapter') ?></option>
                        <option value="days_after_start"><?= $e->html('On a set day of the course') ?></option>
                    </select>
                    <div class="form-text"><?= $e->html('Open immediately, after the previous chapter, or on a fixed day counted from when the learner starts.') ?></div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="release_day"><?= $e->html('Course day (for "set day")') ?></label>
                    <input class="form-control" id="release_day" name="release_day" type="number"
                           min="1" max="<?= $e->attr((string) ModuleReleaseRule::MAX_RELEASE_DAY) ?>" step="1"
                           placeholder="e.g. 31">
                    <div class="form-text"><?= $e->html('Day 1 is the day the learner starts, so day 31 opens 30 days later. Used only with "On a set day of the course".') ?></div>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" value="1" id="module_mandatory" name="mandatory_flag" checked>
                        <label class="form-check-label" for="module_mandatory"><?= $e->html('Mandatory') ?></label>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="module_description"><?= $e->html('Description') ?></label>
                    <textarea class="form-control" id="module_description" name="description" rows="2"></textarea>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary" type="submit"><?= $e->html('Create chapter') ?></button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php foreach ($modules as $node): ?>
        <?php
        $module = $node['module'];
        $modulePath = $base . '/modules/' . $module->moduleId;
        ?>
        <section class="mb-5 border rounded p-3">
            <h2 class="h5 mb-3">
                <?= $e->html('Chapter ' . (string) $module->sequence . ': ' . $module->title) ?>
            </h2>

            <?php if ($editable): ?>
                <form method="post" action="<?= $e->attr($modulePath) ?>" class="row g-2 mb-3">
                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                    <div class="col-md-5">
                        <label class="form-label" for="mod_title_<?= $e->attr((string) $module->moduleId) ?>"><?= $e->html('Title') ?></label>
                        <input class="form-control" id="mod_title_<?= $e->attr((string) $module->moduleId) ?>"
                               name="title" required value="<?= $e->attr($module->title) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="mod_release_<?= $e->attr((string) $module->moduleId) ?>"><?= $e->html('Release') ?></label>
                        <select class="form-select" id="mod_release_<?= $e->attr((string) $module->moduleId) ?>" name="release_rule">
                            <option value="immediate" <?= $module->releaseRule === 'immediate' ? 'selected' : '' ?>><?= $e->html('Open when the course opens') ?></option>
                            <option value="sequential" <?= $module->releaseRule === 'sequential' ? 'selected' : '' ?>><?= $e->html('After the previous chapter') ?></option>
                            <option value="days_after_start" <?= $module->releaseRule === 'days_after_start' ? 'selected' : '' ?>><?= $e->html('On a set day of the course') ?></option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="mod_day_<?= $e->attr((string) $module->moduleId) ?>"><?= $e->html('Course day') ?></label>
                        <input class="form-control" id="mod_day_<?= $e->attr((string) $module->moduleId) ?>" name="release_day"
                               type="number" min="1" max="<?= $e->attr((string) ModuleReleaseRule::MAX_RELEASE_DAY) ?>" step="1"
                               value="<?= $e->attr($module->releaseDay === null ? '' : (string) $module->releaseDay) ?>">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" value="1"
                                   id="mod_mand_<?= $e->attr((string) $module->moduleId) ?>" name="mandatory_flag"
                                <?= $module->mandatoryFlag ? 'checked' : '' ?>>
                            <label class="form-check-label" for="mod_mand_<?= $e->attr((string) $module->moduleId) ?>"><?= $e->html('Mandatory') ?></label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="mod_desc_<?= $e->attr((string) $module->moduleId) ?>"><?= $e->html('Description') ?></label>
                        <textarea class="form-control" id="mod_desc_<?= $e->attr((string) $module->moduleId) ?>"
                                  name="description" rows="2"><?= $e->html($module->description) ?></textarea>
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button class="btn btn-outline-primary btn-sm" type="submit"><?= $e->html('Save chapter') ?></button>
                    </div>
                </form>
                <form method="post" action="<?= $e->attr($modulePath . '/delete') ?>" class="mb-4"
                      onsubmit="return confirm('Delete this chapter? It must have no lessons.');">
                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                    <button class="btn btn-outline-danger btn-sm" type="submit"><?= $e->html('Delete chapter') ?></button>
                </form>
            <?php endif; ?>

            <h3 class="h6"><?= $e->html('Lessons') ?></h3>
            <?php if ($node['content_items'] === []): ?>
                <p class="text-muted small"><?= $e->html('No lessons in this chapter yet.') ?></p>
            <?php else: ?>
                <?php foreach ($node['content_items'] as $item): ?>
                    <?php $kind = LessonKind::fromItem($item); ?>
                    <div class="border-start border-3 ps-3 mb-3">
                        <div class="fw-semibold"><?= $e->html($item->title) ?>
                            <span class="badge text-bg-light"><?= $e->html(LessonKind::labelForItem($item)) ?></span>
                        </div>
                        <?php if ($item->contentType === 'mcq_assessment'): ?>
                            <div class="mt-1">
                                <a class="btn btn-outline-secondary btn-sm"
                                   href="/admin/content-items/<?= $e->attr((string) $item->contentId) ?>/assessment">
                                    <?= $e->html('Edit quiz') ?>
                                </a>
                            </div>
                        <?php endif; ?>

                        <?php if ($editable): ?>
                            <form method="post" enctype="multipart/form-data"
                                  action="<?= $e->attr($modulePath . '/content/' . $item->contentId) ?>"
                                  class="row g-2 mt-2" data-acad-lesson-form>
                                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                <div class="col-md-6">
                                    <label class="form-label"><?= $e->html('Title') ?></label>
                                    <input class="form-control form-control-sm" name="title" required
                                           value="<?= $e->attr($item->title) ?>">
                                </div>
                                <div class="col-md-6 d-flex align-items-end">
                                    <p class="small text-muted mb-2"><?= $e->html(LessonKind::labelForItem($item)) ?></p>
                                </div>
                                <?php
                                $idSuffix = 'edit-' . (string) $item->contentId;
                                $selectedKind = $kind;
                                $lesson = $item;
                                $lockedKind = true;
                                require __DIR__ . '/_lesson_fields.php';
                                ?>
                                <div class="col-12 d-flex gap-2">
                                    <button class="btn btn-outline-primary btn-sm" type="submit"><?= $e->html('Save lesson') ?></button>
                                </div>
                            </form>
                            <form method="post"
                                  action="<?= $e->attr($modulePath . '/content/' . $item->contentId . '/delete') ?>"
                                  class="mt-1"
                                  onsubmit="return confirm('Delete this lesson?');">
                                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                <button class="btn btn-outline-danger btn-sm" type="submit"><?= $e->html('Delete lesson') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($editable): ?>
                <form method="post" enctype="multipart/form-data"
                      action="<?= $e->attr($modulePath . '/content') ?>" class="row g-2 mt-3 bg-light p-3 rounded"
                      data-acad-lesson-form>
                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                    <div class="col-12"><strong><?= $e->html('Add a lesson') ?></strong></div>
                    <div class="col-md-4">
                        <label class="form-label" for="kind_<?= $e->attr((string) $module->moduleId) ?>"><?= $e->html('Lesson type') ?></label>
                        <select class="form-select form-select-sm" id="kind_<?= $e->attr((string) $module->moduleId) ?>"
                                name="lesson_kind" data-acad-lesson-kind>
                            <?php foreach (LessonKind::labels() as $value => $label): ?>
                                <option value="<?= $e->attr($value) ?>" <?= $value === LessonKind::TEXT ? 'selected' : '' ?>><?= $e->html($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="ctitle_<?= $e->attr((string) $module->moduleId) ?>"><?= $e->html('Title') ?></label>
                        <input class="form-control form-control-sm" id="ctitle_<?= $e->attr((string) $module->moduleId) ?>"
                               name="title" required maxlength="255"
                               placeholder="e.g. Understanding Obesity">
                    </div>
                    <?php
                    $idSuffix = 'new-' . (string) $module->moduleId;
                    $selectedKind = LessonKind::TEXT;
                    $lesson = null;
                    $lockedKind = false;
                    require __DIR__ . '/_lesson_fields.php';
                    ?>
                    <div class="col-12">
                        <button class="btn btn-primary btn-sm" type="submit"><?= $e->html('Add lesson') ?></button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
