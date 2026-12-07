<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var list<\Academy\Application\Learning\FacultyQuestionQueueItemView> $questions */

$india = new DateTimeZone('Asia/Kolkata');

ob_start();
?>
<header class="acad-page-header mb-4">
    <p class="acad-eyebrow mb-2"><?= $e->html('Academy') ?></p>
    <h1 class="acad-page-header__title"><?= $e->html('Ask the academy') ?></h1>
    <p class="acad-page-header__lead mb-0"><?= $e->html('Private learner questions about enrolment, schedule, certificates, and payment. No SLA clock in this inbox.') ?></p>
</header>

<section class="acad-panel" aria-labelledby="academy-qa-heading">
    <h2 id="academy-qa-heading" class="h5"><?= $e->html('Questions') ?></h2>
    <?php if ($questions === []): ?>
        <div class="acad-empty">
            <p class="fw-semibold mb-1"><?= $e->html('No academy questions yet') ?></p>
            <p class="text-muted mb-0"><?= $e->html('When learners choose Ask the academy on a lesson, their questions appear here.') ?></p>
        </div>
    <?php else: ?>
        <div class="list-group">
            <?php foreach ($questions as $question): ?>
                <a class="list-group-item list-group-item-action" href="/admin/academy-questions/<?= $e->attr((string) $question->questionId) ?>">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-semibold"><?= $e->html($question->lessonTitle) ?></div>
                            <div class="small text-muted">
                                <?= $e->html($question->courseTitle . ' · ' . $question->learnerName) ?>
                                <?php if ($question->categoryLabel !== null): ?>
                                    · <?= $e->html($question->categoryLabel) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-end">
                            <span class="badge text-bg-light border"><?= $e->html($question->statusLabel) ?></span>
                            <div class="small text-muted mt-1">
                                <?= $e->html($question->askedAt->setTimezone($india)->format('j M Y, g:i a') . ' IST') ?>
                            </div>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
