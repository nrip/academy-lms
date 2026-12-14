<?php

declare(strict_types=1);

use Academy\Domain\Courses\CatalogueBlockType;
use Academy\Domain\Courses\CatalogueCopyHtml;
use Academy\Domain\Courses\CatalogueFaq;
use Academy\Domain\Courses\CatalogueLayout;
use Academy\Domain\Courses\FacultyRoster;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Domain\Courses\Course $course */
/** @var \Academy\Domain\Courses\CourseVersion $version */
/** @var list<\Academy\Domain\Courses\EligibilityRule> $eligibilityRules */
/** @var list<\Academy\Domain\Courses\CourseDocumentRequirement> $documentRequirements */
/** @var list<array{batch: \Academy\Domain\Courses\Batch, availability: \Academy\Domain\Courses\BatchAvailability}> $batches */
/** @var ?string $error */
/** @var ?string $flash */
/** @var array<string, mixed>|null $posted */

$posted = $posted ?? null;
$versionBase = '/admin/courses/' . $course->courseId . '/versions/' . $version->versionId;
$copyHtml = new CatalogueCopyHtml();
$layout = CatalogueLayout::fromStored($version->catalogueLayout);
if (is_array($posted) && isset($posted['blocks']) && is_array($posted['blocks'])) {
    try {
        $layout = CatalogueLayout::fromInput($posted['blocks'], new \Academy\Domain\Courses\RestrictedHtmlSanitiser());
    } catch (\Academy\Domain\Exception\ValidationException) {
        $layout = CatalogueLayout::fromStored($version->catalogueLayout);
    }
}

$val = static function (string $key) use ($posted, $version): string {
    if (is_array($posted) && array_key_exists($key, $posted)) {
        return (string) $posted[$key];
    }

    return match ($key) {
        'description' => $version->description,
        'learning_objectives' => $version->learningObjectives,
        'intended_audience' => $version->intendedAudience,
        'syllabus_summary' => $version->syllabusSummary,
        default => '',
    };
};

$facultyMembers = FacultyRoster::fromStored($version->faculty);
if (is_array($posted)) {
    $names = is_array($posted['faculty_name'] ?? null) ? array_values($posted['faculty_name']) : [];
    $creds = is_array($posted['faculty_credentials'] ?? null) ? array_values($posted['faculty_credentials']) : [];
    $bios = is_array($posted['faculty_bio'] ?? null) ? array_values($posted['faculty_bio']) : [];
    $count = max(count($names), count($creds), count($bios));
    $rebuilt = [];
    for ($i = 0; $i < $count; $i++) {
        $rebuilt[] = [
            'name' => (string) ($names[$i] ?? ''),
            'credentials' => (string) ($creds[$i] ?? ''),
            'bio' => (string) ($bios[$i] ?? ''),
        ];
    }
    if ($rebuilt !== []) {
        $facultyMembers = $rebuilt;
    }
}

$faqItems = CatalogueFaq::fromStored($version->faq);
if (is_array($posted)) {
    $questions = is_array($posted['faq_question'] ?? null) ? array_values($posted['faq_question']) : [];
    $answers = is_array($posted['faq_answer'] ?? null) ? array_values($posted['faq_answer']) : [];
    $count = max(count($questions), count($answers));
    $rebuiltFaq = [];
    for ($i = 0; $i < $count; $i++) {
        $rebuiltFaq[] = [
            'question' => (string) ($questions[$i] ?? ''),
            'answer' => (string) ($answers[$i] ?? ''),
        ];
    }
    if ($rebuiltFaq !== []) {
        $faqItems = $rebuiltFaq;
    }
}

if ($facultyMembers === []) {
    $facultyMembers = [['name' => '', 'credentials' => '', 'bio' => '']];
}
if ($faqItems === []) {
    $faqItems = [['question' => '', 'answer' => '']];
}

$usedLive = [];
foreach ($layout->blocks as $block) {
    if (CatalogueBlockType::isLive($block->type)) {
        $usedLive[$block->type] = true;
    }
}

$cataloguePreview = true;
$auth = null;
$layoutForPreview = $layout;
$pageStyles = ['/assets/vendor/trumbowyg/ui/trumbowyg.min.css'];
$pageScripts = [
    '/assets/vendor/trumbowyg/trumbowyg.min.js',
    '/assets/js/acad/course-author.js',
    '/assets/js/acad/course-catalogue.js',
];

/** @var array<int, bool>|null $stepDone */
$stepDone = $stepDone ?? null;
/** @var \Academy\Application\Courses\CoursePublishReadinessChecklist|null $readiness */
$readiness = $readiness ?? null;

ob_start();
?>
<div class="acad-admin-catalogue" data-acad-catalogue-builder>
    <?php
    $crumbs = [
        ['label' => 'Courses', 'href' => '/admin/courses'],
        ['label' => $course->masterTitle, 'href' => '/admin/courses/' . $course->courseId],
        ['label' => 'Edition ' . (string) $version->versionNumber, 'href' => $versionBase],
        ['label' => 'Catalogue page'],
    ];
    require dirname(__DIR__, 3) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-3">
        <h1 class="acad-page-header__title mb-1"><?= $e->html('Catalogue page') ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('This is the public course page learners see. It starts from the default layout. Add, remove or reorder sections. Custom sections use the same Bold / Italic toolbar as lessons.') ?>
        </p>
    </header>
    <?php
    $currentStep = 2;
    require dirname(__DIR__, 3) . '/partials/author_steps.php';
    ?>
    <?php if ($flash !== null): ?>
        <div class="alert alert-success" role="status"><?= $e->html($flash) ?></div>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <?php if ($version->isLocked()): ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <p class="mb-1 fw-semibold"><?= $e->html('This edition is published and cannot be edited.') ?></p>
                <p class="mb-0"><?= $e->html('Create the next edition to start from a copy of this catalogue page.') ?></p>
            </div>
            <?php
            $action = $versionBase . '/clone';
            $buttonClass = 'btn btn-primary';
            $label = 'Create the next edition';
            require dirname(__DIR__, 3) . '/partials/clone_edition_form.php';
            ?>
        </div>
        <?php
        $layout = $version->cataloguePage();
        require dirname(__DIR__, 2) . '/courses/_detail_body.php';
        ?>
    <?php else: ?>
        <form method="post" action="<?= $e->attr($versionBase) ?>/catalogue" class="acad-catalogue-builder">
            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
            <div class="row g-4">
                <div class="col-lg-5">
                    <section class="acad-panel mb-3">
                        <h2 class="h5"><?= $e->html('Page sections') ?></h2>
                        <p class="small text-muted"><?= $e->html('The default order matches today’s public course page. Move a section up or down, or add a custom section.') ?></p>
                        <ol class="acad-block-list list-unstyled mb-3" data-acad-block-list>
                            <?php foreach ($layout->blocks as $index => $block): ?>
                                <li class="acad-block-list__item" data-acad-block data-block-type="<?= $e->attr($block->type) ?>">
                                    <input type="hidden" name="blocks[<?= $e->attr((string) $index) ?>][id]" value="<?= $e->attr($block->id) ?>">
                                    <input type="hidden" name="blocks[<?= $e->attr((string) $index) ?>][type]" value="<?= $e->attr($block->type) ?>">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <strong><?= $e->html(CatalogueBlockType::label($block->type)) ?></strong>
                                        <span class="btn-group btn-group-sm">
                                            <button class="btn btn-outline-secondary" type="button" data-acad-block-up><?= $e->html('Up') ?></button>
                                            <button class="btn btn-outline-secondary" type="button" data-acad-block-down><?= $e->html('Down') ?></button>
                                            <button class="btn btn-outline-danger" type="button" data-acad-block-remove><?= $e->html('Remove') ?></button>
                                        </span>
                                    </div>
                                    <?php if ($block->type === CatalogueBlockType::HTML): ?>
                                        <label class="form-label mt-2" for="block_h_<?= $e->attr($block->id) ?>"><?= $e->html('Heading') ?></label>
                                        <input class="form-control mb-2" id="block_h_<?= $e->attr($block->id) ?>"
                                               name="blocks[<?= $e->attr((string) $index) ?>][heading]"
                                               value="<?= $e->attr($block->heading) ?>" maxlength="120">
                                        <label class="form-label" for="block_b_<?= $e->attr($block->id) ?>"><?= $e->html('Text') ?></label>
                                        <textarea class="form-control" id="block_b_<?= $e->attr($block->id) ?>"
                                                  name="blocks[<?= $e->attr((string) $index) ?>][body]" rows="4"
                                                  data-acad-rich><?= $e->html($block->body) ?></textarea>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <div class="d-flex flex-wrap gap-2 align-items-end">
                            <div>
                                <label class="form-label" for="add_block_type"><?= $e->html('Add a section') ?></label>
                                <select class="form-select" id="add_block_type" data-acad-block-type>
                                    <?php foreach (CatalogueBlockType::all() as $type): ?>
                                        <?php if (isset($usedLive[$type])) {
                                            continue;
                                        } ?>
                                        <option value="<?= $e->attr($type) ?>"><?= $e->html(CatalogueBlockType::label($type)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button class="btn btn-outline-primary" type="button" data-acad-block-add><?= $e->html('Add') ?></button>
                        </div>
                    </section>

                    <section class="acad-panel mb-3" id="copy">
                        <h2 class="h5"><?= $e->html('Default page copy') ?></h2>
                        <p class="small text-muted"><?= $e->html('These words fill the standard sections. Use the toolbar — you do not type HTML.') ?></p>
                        <div class="mb-3">
                            <label class="form-label" for="description"><?= $e->html('Overview') ?></label>
                            <textarea class="form-control" id="description" name="description" rows="4" required data-acad-rich><?= $e->html($val('description')) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="learning_objectives"><?= $e->html('What you will learn') ?></label>
                            <textarea class="form-control" id="learning_objectives" name="learning_objectives" rows="4" required data-acad-rich><?= $e->html($val('learning_objectives')) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="intended_audience"><?= $e->html('Who should attend') ?></label>
                            <textarea class="form-control" id="intended_audience" name="intended_audience" rows="3" required data-acad-rich><?= $e->html($val('intended_audience')) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="syllabus_summary"><?= $e->html('Syllabus summary') ?></label>
                            <textarea class="form-control" id="syllabus_summary" name="syllabus_summary" rows="3" required data-acad-rich><?= $e->html($val('syllabus_summary')) ?></textarea>
                        </div>
                    </section>

                    <section class="acad-panel mb-3">
                        <h2 class="h5"><?= $e->html('Faculty') ?></h2>
                        <p class="small text-muted"><?= $e->html('Shown on the course card and on the faculty section of this page.') ?></p>
                        <div data-acad-repeater="faculty">
                            <?php foreach ($facultyMembers as $index => $member): ?>
                                <div class="acad-repeater-row border rounded p-3 mb-2" data-acad-repeater-row>
                                    <div class="mb-2">
                                        <label class="form-label"><?= $e->html('Name') ?></label>
                                        <input class="form-control" name="faculty_name[]" value="<?= $e->attr($member['name']) ?>" maxlength="120">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label"><?= $e->html('Credentials') ?></label>
                                        <input class="form-control" name="faculty_credentials[]" value="<?= $e->attr($member['credentials']) ?>" maxlength="160" placeholder="e.g. MD, FICP">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label"><?= $e->html('Short bio') ?></label>
                                        <textarea class="form-control" name="faculty_bio[]" rows="3" data-acad-rich><?= $e->html($member['bio']) ?></textarea>
                                    </div>
                                    <button class="btn btn-outline-danger btn-sm" type="button" data-acad-repeater-remove><?= $e->html('Remove') ?></button>
                                </div>
                            <?php endforeach; ?>
                            <button class="btn btn-outline-secondary btn-sm" type="button" data-acad-repeater-add="faculty"><?= $e->html('Add faculty') ?></button>
                        </div>
                    </section>

                    <section class="acad-panel mb-3">
                        <h2 class="h5"><?= $e->html('Frequently asked questions') ?></h2>
                        <div data-acad-repeater="faq">
                            <?php foreach ($faqItems as $item): ?>
                                <div class="acad-repeater-row border rounded p-3 mb-2" data-acad-repeater-row>
                                    <div class="mb-2">
                                        <label class="form-label"><?= $e->html('Question') ?></label>
                                        <input class="form-control" name="faq_question[]" value="<?= $e->attr($item['question']) ?>" maxlength="200">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label"><?= $e->html('Answer') ?></label>
                                        <textarea class="form-control" name="faq_answer[]" rows="3" data-acad-rich><?= $e->html($item['answer']) ?></textarea>
                                    </div>
                                    <button class="btn btn-outline-danger btn-sm" type="button" data-acad-repeater-remove><?= $e->html('Remove') ?></button>
                                </div>
                            <?php endforeach; ?>
                            <button class="btn btn-outline-secondary btn-sm" type="button" data-acad-repeater-add="faq"><?= $e->html('Add a question') ?></button>
                        </div>
                    </section>
                </div>
                <div class="col-lg-7">
                    <div class="acad-catalogue-preview">
                        <p class="acad-catalogue-preview__label"><?= $e->html('Preview — save to refresh') ?></p>
                        <?php
                        $layout = $layoutForPreview;
                        require dirname(__DIR__, 2) . '/courses/_detail_body.php';
                        ?>
                    </div>
                </div>
            </div>
            <div class="acad-savebar">
                <button class="btn btn-outline-secondary" type="submit" name="reset_layout" value="1"><?= $e->html('Reset sections to default') ?></button>
                <span class="d-flex gap-2 ms-auto">
                    <button class="btn btn-primary" type="submit"><?= $e->html('Save catalogue page') ?></button>
                    <a class="btn btn-outline-primary" href="<?= $e->attr($versionBase) ?>/curriculum"><?= $e->html('Next: Chapters & lessons') ?></a>
                </span>
            </div>
        </form>
        <template id="acad-block-html-template">
            <li class="acad-block-list__item" data-acad-block data-block-type="html">
                <input type="hidden" data-acad-block-id name="blocks[__i__][id]" value="">
                <input type="hidden" name="blocks[__i__][type]" value="html">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <strong><?= $e->html(CatalogueBlockType::label(CatalogueBlockType::HTML)) ?></strong>
                    <span class="btn-group btn-group-sm">
                        <button class="btn btn-outline-secondary" type="button" data-acad-block-up><?= $e->html('Up') ?></button>
                        <button class="btn btn-outline-secondary" type="button" data-acad-block-down><?= $e->html('Down') ?></button>
                        <button class="btn btn-outline-danger" type="button" data-acad-block-remove><?= $e->html('Remove') ?></button>
                    </span>
                </div>
                <label class="form-label mt-2"><?= $e->html('Heading') ?></label>
                <input class="form-control mb-2" name="blocks[__i__][heading]" maxlength="120">
                <label class="form-label"><?= $e->html('Text') ?></label>
                <textarea class="form-control" name="blocks[__i__][body]" rows="4" data-acad-rich></textarea>
            </li>
        </template>
        <template id="acad-block-live-template">
            <li class="acad-block-list__item" data-acad-block data-block-type="">
                <input type="hidden" data-acad-block-id name="blocks[__i__][id]" value="">
                <input type="hidden" data-acad-block-type-field name="blocks[__i__][type]" value="">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <strong data-acad-block-label></strong>
                    <span class="btn-group btn-group-sm">
                        <button class="btn btn-outline-secondary" type="button" data-acad-block-up><?= $e->html('Up') ?></button>
                        <button class="btn btn-outline-secondary" type="button" data-acad-block-down><?= $e->html('Down') ?></button>
                        <button class="btn btn-outline-danger" type="button" data-acad-block-remove><?= $e->html('Remove') ?></button>
                    </span>
                </div>
            </li>
        </template>
        <template id="acad-faculty-template">
            <div class="acad-repeater-row border rounded p-3 mb-2" data-acad-repeater-row>
                <div class="mb-2">
                    <label class="form-label"><?= $e->html('Name') ?></label>
                    <input class="form-control" name="faculty_name[]" maxlength="120">
                </div>
                <div class="mb-2">
                    <label class="form-label"><?= $e->html('Credentials') ?></label>
                    <input class="form-control" name="faculty_credentials[]" maxlength="160">
                </div>
                <div class="mb-2">
                    <label class="form-label"><?= $e->html('Short bio') ?></label>
                    <textarea class="form-control" name="faculty_bio[]" rows="3" data-acad-rich></textarea>
                </div>
                <button class="btn btn-outline-danger btn-sm" type="button" data-acad-repeater-remove><?= $e->html('Remove') ?></button>
            </div>
        </template>
        <template id="acad-faq-template">
            <div class="acad-repeater-row border rounded p-3 mb-2" data-acad-repeater-row>
                <div class="mb-2">
                    <label class="form-label"><?= $e->html('Question') ?></label>
                    <input class="form-control" name="faq_question[]" maxlength="200">
                </div>
                <div class="mb-2">
                    <label class="form-label"><?= $e->html('Answer') ?></label>
                    <textarea class="form-control" name="faq_answer[]" rows="3" data-acad-rich></textarea>
                </div>
                <button class="btn btn-outline-danger btn-sm" type="button" data-acad-repeater-remove><?= $e->html('Remove') ?></button>
            </div>
        </template>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
