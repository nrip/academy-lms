<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Application\Courses\CourseAdminCourseDetail $detail */
/** @var ?string $flash */
/** @var ?string $error */
/** @var bool $canUploadCover */
/** @var string $coverLimit */

ob_start();
$course = $detail->course;
?>
<div class="acad-admin-course-show">
    <?php
    $crumbs = [
        ['label' => 'Courses', 'href' => '/admin/courses'],
        ['label' => $course->masterTitle],
    ];
    require dirname(__DIR__, 3) . '/partials/page_nav.php';
    ?>
    <?php
    $courseBase = '/admin/courses/' . (string) $course->courseId;
    $draftVersion = null;
    foreach ($detail->versions as $candidate) {
        if (!$candidate->isLocked()) {
            $draftVersion = $candidate;
            break;
        }
    }
    ?>
    <header class="acad-page-header mb-3 d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h1 class="acad-page-header__title mb-1"><?= $e->html($course->masterTitle) ?></h1>
            <p class="acad-page-header__lead mb-0"><?= $e->html($course->courseCode) ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($draftVersion !== null): ?>
                <a class="btn btn-primary" href="<?= $e->attr($courseBase . '/versions/' . (string) $draftVersion->versionId) ?>">
                    <?= $e->html('Continue editing Edition ' . (string) $draftVersion->versionNumber) ?>
                </a>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="<?= $e->attr($courseBase) ?>/analytics"><?= $e->html('Course insights') ?></a>
            <a class="btn btn-outline-secondary" href="<?= $e->attr($courseBase) ?>/question-bank"><?= $e->html('Question bank') ?></a>
        </div>
    </header>
    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>
    <?php if ($flash !== null): ?>
        <div class="alert alert-success" role="status"><?= $e->html($flash) ?></div>
    <?php endif; ?>

    <div class="acad-split acad-split--wide">
        <div>
            <h2 class="h5"><?= $e->html('Editions') ?></h2>
            <?php if ($detail->versions === []): ?>
                <div class="acad-empty">
                    <p class="fw-semibold mb-1"><?= $e->html('No editions yet') ?></p>
                    <p class="text-muted mb-0"><?= $e->html('A new course usually starts with Edition 1. Open it from the course list after creation.') ?></p>
                </div>
            <?php else: ?>
                <ul class="list-group">
                    <?php foreach ($detail->versions as $version): ?>
                        <?php $versionPath = $courseBase . '/versions/' . (string) $version->versionId; ?>
                        <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="fw-semibold">
                                    <?= $e->html('Edition ' . (string) $version->versionNumber) ?>
                                    <span class="badge <?= $version->isPublished() ? 'text-bg-success' : ($version->isLocked() ? 'text-bg-secondary' : 'text-bg-warning') ?>">
                                        <?= $e->html($version->isPublished() ? 'Published' : ($version->isLocked() ? 'Locked' : 'Draft')) ?>
                                    </span>
                                </div>
                                <div class="small text-muted"><?= $e->html($version->title) ?></div>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm <?= $version->isLocked() ? 'btn-outline-secondary' : 'btn-primary' ?>" href="<?= $e->attr($versionPath) ?>">
                                    <?= $e->html($version->isLocked() ? 'View' : 'Edit') ?>
                                </a>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $e->attr($versionPath) ?>/catalogue"><?= $e->html('Catalogue page') ?></a>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $e->attr($versionPath) ?>/curriculum"><?= $e->html('Chapters') ?></a>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $e->attr($versionPath) ?>/admission"><?= $e->html('Eligibility') ?></a>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $e->attr($versionPath) ?>/preview"><?= $e->html('Preview') ?></a>
                                <?php if ($version->isLocked()): ?>
                                    <?php
                                    $action = $versionPath . '/clone';
                                    $buttonClass = 'btn btn-sm btn-primary';
                                    $label = 'Create the next edition';
                                    require dirname(__DIR__, 3) . '/partials/clone_edition_form.php';
                                    ?>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <div>
            <section class="acad-panel">
                <h2 class="h5"><?= $e->html('Course image') ?></h2>
                <?php if ($detail->course->hasCover()): ?>
                    <img class="acad-cover-preview mb-3" src="<?= $e->attr($courseBase . '/cover') ?>" alt="">
                <?php else: ?>
                    <p class="text-muted small"><?= $e->html('No image yet. The public page shows a letter until you add one.') ?></p>
                <?php endif; ?>
                <?php if ($canUploadCover): ?>
                    <form method="post" enctype="multipart/form-data" action="<?= $e->attr($courseBase . '/cover') ?>">
                        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                        <label class="form-label" for="cover_image"><?= $e->html($detail->course->hasCover() ? 'Replace image' : 'Add an image') ?></label>
                        <input class="form-control form-control-sm mb-2" id="cover_image" name="cover_image" type="file" accept="image/jpeg,image/png,image/webp" required>
                        <p class="form-text"><?= $e->html('JPG, PNG, or WebP, up to ' . $coverLimit . ' MB. Replacing the image does not change a published edition.') ?></p>
                        <button class="btn btn-outline-primary btn-sm" type="submit"><?= $e->html('Save image') ?></button>
                    </form>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
