<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var array{course_code: string, slug: string, master_title: string} $values */
/** @var ?string $error */

$pageScripts = ['/assets/js/acad/course-author.js'];

ob_start();
?>
<div class="acad-admin-courses-new">
    <?php
    $crumbs = [
        ['label' => 'Courses', 'href' => '/admin/courses'],
        ['label' => 'New course'],
    ];
    require dirname(__DIR__, 3) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-3">
        <h1 class="acad-page-header__title mb-1"><?= $e->html('New course') ?></h1>
        <p class="acad-page-header__lead mb-0"><?= $e->html('Start with the title. You can fill in everything else afterwards, and nothing is public until you publish.') ?></p>
    </header>
    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>
    <div class="acad-split">
        <div>
            <form method="post" action="/admin/courses" class="acad-panel row g-3">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <div class="col-12">
                    <label class="form-label" for="master_title"><?= $e->html('Course title') ?></label>
                    <input class="form-control form-control-lg" id="master_title" name="master_title" required maxlength="255"
                           autofocus data-acad-suggest-from placeholder="e.g. Certificate Course in Obesity Management"
                           value="<?= $e->attr($values['master_title']) ?>">
                </div>
                <div class="col-md-7">
                    <label class="form-label" for="slug"><?= $e->html('Web address') ?></label>
                    <div class="input-group">
                        <span class="input-group-text">/courses/</span>
                        <input class="form-control" id="slug" name="slug" required maxlength="128"
                               data-acad-suggest-slug value="<?= $e->attr($values['slug']) ?>">
                    </div>
                    <div class="form-text"><?= $e->html('Filled in from the title. Lowercase letters, numbers and hyphens.') ?></div>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="course_code"><?= $e->html('Course code') ?></label>
                    <input class="form-control" id="course_code" name="course_code" required maxlength="64"
                           data-acad-suggest-code value="<?= $e->attr($values['course_code']) ?>">
                    <div class="form-text"><?= $e->html('Your internal reference. Change it if you have a naming scheme.') ?></div>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary" type="submit"><?= $e->html('Create draft course') ?></button>
                    <a class="btn btn-link" href="/admin/courses"><?= $e->html('Cancel') ?></a>
                </div>
            </form>
        </div>
        <div>
            <ol class="acad-next-list">
                <li><strong><?= $e->html('Details and fee') ?></strong> <?= $e->html('What the course is and what it costs.') ?></li>
                <li><strong><?= $e->html('Catalogue page') ?></strong> <?= $e->html('Design the public course page, starting from the default layout.') ?></li>
                <li><strong><?= $e->html('Chapters and lessons') ?></strong> <?= $e->html('Build the learning content.') ?></li>
                <li><strong><?= $e->html('Eligibility') ?></strong> <?= $e->html('Who may apply and which documents are needed.') ?></li>
                <li><strong><?= $e->html('Review and publish') ?></strong> <?= $e->html('Check the list, then publish. Publishing locks the edition.') ?></li>
            </ol>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
