<?php

declare(strict_types=1);

use Academy\Domain\Courses\BatchAvailability;
use Academy\Domain\Courses\CatalogueBlockType;
use Academy\Domain\Courses\CatalogueCopyHtml;
use Academy\Domain\Courses\CatalogueFaq;
use Academy\Domain\Courses\FacultyRoster;
use Academy\Domain\Courses\FeeDisplay;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var \Academy\Domain\Courses\Course $course */
/** @var \Academy\Domain\Courses\CourseVersion $version */
/** @var list<\Academy\Domain\Courses\EligibilityRule> $eligibilityRules */
/** @var list<\Academy\Domain\Courses\CourseDocumentRequirement> $documentRequirements */
/** @var list<array{batch: \Academy\Domain\Courses\Batch, availability: BatchAvailability}> $batches */
/** @var \Academy\Domain\Security\AuthContext|null $auth */
/** @var string $csrf */
/** @var bool $cataloguePreview */

$cataloguePreview = $cataloguePreview ?? false;
$copyHtml = $copyHtml ?? new CatalogueCopyHtml();
$layout = $layout ?? $version->cataloguePage();
$facultyMembers = FacultyRoster::fromStored($version->faculty);
$faqItems = CatalogueFaq::fromStored($version->faq);
$feeLabel = FeeDisplay::formatted(
    FeeDisplay::inclusiveAmount($version->standardFee, $version->gstRate),
    $version->currency,
);
$coursePath = '/courses/' . $course->slug;
$loginApplyHref = '/login?return_to=' . rawurlencode($coursePath);
$registerHref = '/register';
$hasSelectableBatch = false;
foreach ($batches as $entry) {
    if ($entry['availability']->selectable) {
        $hasSelectableBatch = true;
        break;
    }
}
?>
<div class="acad-course-detail<?= $cataloguePreview ? ' acad-course-detail--preview' : '' ?>">
    <?php foreach ($layout->blocks as $block): ?>
        <?php if ($block->type === CatalogueBlockType::HERO): ?>
            <div class="acad-course-hero mb-4">
                <?php if ($course->hasCover()): ?>
                    <div class="acad-course-hero__media">
                        <img src="<?= $e->attr('/courses/' . $course->slug . '/cover') ?>" alt="">
                    </div>
                <?php endif; ?>
                <div class="acad-course-hero__main">
                    <h1 class="acad-course-hero__title"><?= $e->html($version->title) ?></h1>
                    <p class="acad-course-hero__meta text-muted mb-3">
                        <?= $e->html($version->durationText) ?>
                        <?php if ($version->deliveryType !== ''): ?>
                            &middot; <?= $e->html($version->deliveryType) ?>
                        <?php endif; ?>
                        <?php if ($version->certificateType !== ''): ?>
                            &middot; <?= $e->html($version->certificateType) ?>
                        <?php endif; ?>
                    </p>
                    <p class="acad-course-hero__fee mb-0">
                        <span class="acad-course-hero__fee-amount"><?= $e->html($feeLabel) ?></span>
                        <span class="text-muted small"><?= $e->html('GST inclusive') ?></span>
                    </p>
                </div>
                <div class="acad-course-hero__cta">
                    <?php if ($hasSelectableBatch): ?>
                        <a class="btn btn-primary btn-lg<?= $cataloguePreview ? ' disabled' : '' ?>" href="#batches"><?= $e->html('Find a batch to apply') ?></a>
                        <?php if ($auth !== null && $auth->authenticated): ?>
                            <p class="small text-muted mb-0 mt-2">
                                <?= $e->html('Open intakes are listed below — pick one and press Apply.') ?>
                            </p>
                        <?php else: ?>
                            <p class="small mb-0 mt-2">
                                <?= $e->html('Browse open intakes below, then') ?>
                                <a href="<?= $e->attr($loginApplyHref) ?>"><?= $e->html('sign in') ?></a>
                                <?= $e->html('or') ?>
                                <a href="<?= $e->attr($registerHref) ?>"><?= $e->html('create an account') ?></a>
                                <?= $e->html('to apply.') ?>
                            </p>
                        <?php endif; ?>
                    <?php else: ?>
                        <a class="btn btn-outline-secondary btn-lg<?= $cataloguePreview ? ' disabled' : '' ?>" href="#batches"><?= $e->html('View batch availability') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::OVERVIEW): ?>
            <div class="acad-panel mb-4">
                <h2 class="h6"><?= $e->html('Overview') ?></h2>
                <div class="acad-catalogue-copy"><?= $copyHtml->toSafeHtml($version->description) ?></div>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::OBJECTIVES): ?>
            <div class="acad-panel mb-4">
                <h2 class="h6"><?= $e->html('What you will learn') ?></h2>
                <div class="acad-catalogue-copy"><?= $copyHtml->toSafeHtml($version->learningObjectives) ?></div>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::AUDIENCE): ?>
            <div class="acad-panel mb-4">
                <h2 class="h6"><?= $e->html('Who should attend') ?></h2>
                <div class="acad-catalogue-copy"><?= $copyHtml->toSafeHtml($version->intendedAudience) ?></div>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::SYLLABUS): ?>
            <div class="acad-panel mb-4">
                <h2 class="h6"><?= $e->html('Syllabus summary') ?></h2>
                <div class="acad-catalogue-copy mb-0"><?= $copyHtml->toSafeHtml($version->syllabusSummary) ?></div>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::FACULTY && $facultyMembers !== []): ?>
            <div class="acad-panel mb-4">
                <h2 class="h6"><?= $e->html('Faculty') ?></h2>
                <ul class="list-unstyled mb-0 acad-faculty-list">
                    <?php foreach ($facultyMembers as $member): ?>
                        <li class="mb-3">
                            <div class="fw-semibold"><?= $e->html($member['name']) ?></div>
                            <?php if ($member['credentials'] !== ''): ?>
                                <div class="small text-muted"><?= $e->html($member['credentials']) ?></div>
                            <?php endif; ?>
                            <?php if ($member['bio'] !== ''): ?>
                                <div class="acad-catalogue-copy small mt-1"><?= $copyHtml->toSafeHtml($member['bio']) ?></div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::ELIGIBILITY && $eligibilityRules !== []): ?>
            <div class="acad-panel mb-4">
                <h2 class="h6"><?= $e->html('Eligibility') ?></h2>
                <ul class="mb-0">
                    <?php foreach ($eligibilityRules as $rule): ?>
                        <li><?= $e->html($rule->displayLabel) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::DOCUMENTS && $documentRequirements !== []): ?>
            <div class="acad-panel mb-4">
                <h2 class="h6"><?= $e->html('Documents required at application') ?></h2>
                <ul class="mb-0">
                    <?php foreach ($documentRequirements as $requirement): ?>
                        <li>
                            <?= $e->html($requirement->documentName) ?>
                            <?php if (!$requirement->mandatory): ?>
                                <span class="text-muted small"><?= $e->html('(optional)') ?></span>
                            <?php endif; ?>
                            <?php if ($requirement->description !== ''): ?>
                                <div class="small text-muted"><?= $e->html($requirement->description) ?></div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::FAQ && $faqItems !== []): ?>
            <div class="acad-panel mb-4">
                <h2 class="h6"><?= $e->html('Frequently asked questions') ?></h2>
                <div class="accordion" id="acad-faq">
                    <?php foreach ($faqItems as $index => $item): ?>
                        <?php $fid = 'faq-' . (string) $index; ?>
                        <div class="accordion-item">
                            <h3 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#<?= $e->attr($fid) ?>" aria-expanded="false">
                                    <?= $e->html($item['question']) ?>
                                </button>
                            </h3>
                            <div id="<?= $e->attr($fid) ?>" class="accordion-collapse collapse" data-bs-parent="#acad-faq">
                                <div class="accordion-body acad-catalogue-copy"><?= $copyHtml->toSafeHtml($item['answer']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::HTML): ?>
            <div class="acad-panel mb-4">
                <?php if ($block->heading !== ''): ?>
                    <h2 class="h6"><?= $e->html($block->heading) ?></h2>
                <?php endif; ?>
                <div class="acad-catalogue-copy mb-0"><?= $copyHtml->toSafeHtml($block->body) ?></div>
            </div>
        <?php elseif ($block->type === CatalogueBlockType::BATCHES): ?>
            <div class="acad-panel" id="batches">
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                    <h2 class="h5 mb-0"><?= $e->html('Choose a start date') ?></h2>
                    <?php if (!$cataloguePreview): ?>
                        <a class="small" href="/courses/<?= $e->attr($course->slug) ?>/batches"><?= $e->html('View all batches') ?></a>
                    <?php endif; ?>
                </div>
                <?php if ($batches === []): ?>
                    <p class="text-muted mb-0"><?= $e->html('No batches are scheduled yet.') ?></p>
                <?php endif; ?>
                <ul class="list-group list-group-flush acad-batch-list">
                    <?php foreach ($batches as $entry): ?>
                        <?php $batch = $entry['batch']; $availability = $entry['availability']; ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2 px-0">
                            <div>
                                <span class="fw-semibold"><?= $e->html($batch->name) ?></span>
                                <span class="text-muted small d-block">
                                    <?= $e->html($batch->startsAt->format('d M Y')) ?> &ndash; <?= $e->html($batch->endsAt->format('d M Y')) ?>
                                </span>
                            </div>
                            <?php if ($cataloguePreview): ?>
                                <span class="badge text-bg-light border"><?= $e->html($availability->label()) ?></span>
                            <?php elseif ($availability->selectable): ?>
                                <?php if ($auth !== null && $auth->authenticated): ?>
                                    <form method="post" action="/applications">
                                        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                        <input type="hidden" name="batch_id" value="<?= $e->attr($batch->batchId) ?>">
                                        <button class="btn btn-primary btn-sm" type="submit"><?= $e->html('Apply') ?></button>
                                    </form>
                                <?php else: ?>
                                    <div class="d-flex flex-wrap gap-2 justify-content-end">
                                        <a class="btn btn-primary btn-sm" href="<?= $e->attr($loginApplyHref) ?>">
                                            <?= $e->html('Sign in to apply') ?>
                                        </a>
                                        <a class="btn btn-outline-primary btn-sm" href="<?= $e->attr($registerHref) ?>">
                                            <?= $e->html('Create account') ?>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge text-bg-secondary"><?= $e->html($availability->label()) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
