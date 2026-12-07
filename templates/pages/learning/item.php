<?php

declare(strict_types=1);

use Academy\Domain\Courses\ContentItemType;
use Academy\Domain\Courses\LessonKind;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Application\Learning\LearnerPlayerItemDetailView $detail */
/** @var ?string $error */

$base = '/learning/enrolments/' . $detail->enrolment->enrolmentId;

ob_start();
?>
<div class="acad-learner-item">
    <?php
    $crumbs = [
        ['label' => 'Course outline', 'href' => $base],
        ['label' => $detail->item->title],
    ];
    require dirname(__DIR__, 2) . '/partials/page_nav.php';
    ?>
    <p class="text-muted small mb-1"><?= $e->html($detail->courseTitle . ' · Chapter: ' . $detail->module->title) ?></p>
    <h1 class="acad-page-header__title mb-1"><?= $e->html($detail->item->title) ?></h1>
    <p class="mb-3"><span class="badge text-bg-light border"><?= $e->html(LessonKind::labelForItem($detail->item)) ?></span></p>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <?php if ($detail->progress->isCompleted()): ?>
        <div class="alert alert-success"><?= $e->html('Lesson completed') ?></div>
    <?php endif; ?>

    <?php
    /** @var bool $bookmarked */
    $bookmarked = $bookmarked ?? false;
    /** @var string $noteBody */
    $noteBody = $noteBody ?? '';
    /** @var ?string $flash */
    $flash = $flash ?? null;
    ?>
    <?php if ($flash !== null): ?>
        <div class="alert alert-success"><?= $e->html($flash) ?></div>
    <?php endif; ?>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php if ($bookmarked): ?>
            <form method="post" action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/bookmark/remove') ?>">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $e->html('Remove bookmark') ?></button>
            </form>
        <?php else: ?>
            <form method="post" action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/bookmark') ?>">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <button type="submit" class="btn btn-sm btn-outline-primary"><?= $e->html('Save for later') ?></button>
            </form>
        <?php endif; ?>
    </div>

    <div class="acad-lesson-stage">
    <?php
    $type = $detail->item->contentType;
    $delivery = $detail->item->delivery;
    $india = new \DateTimeZone('Asia/Kolkata');
    $formatWhen = static function (?\DateTimeImmutable $at) use ($india, $e): string {
        if ($at === null) {
            return '';
        }

        return $e->html($at->setTimezone($india)->format('j M Y, g:i a') . ' IST');
    };
    ?>
    <?php if ($type === ContentItemType::MCQ_ASSESSMENT): ?>
        <?php if ($detail->assessment === null): ?>
            <div class="alert alert-warning">
                <?= $e->html('Assessment configuration is not available for this item.') ?>
            </div>
        <?php else: ?>
            <p class="mb-3">
                <?= $e->html($detail->assessment->title) ?>
                · <?= $e->html((string) $detail->assessment->questionsPerAttempt . ' questions') ?>
                · <?= $e->html('Pass ' . $detail->assessment->passThresholdPercent . '%') ?>
                · <?= $e->html('Attempts used ' . (string) $detail->assessmentAttemptsUsed . ' / ' . (string) $detail->assessment->maxAttempts) ?>
            </p>
            <?php if ($detail->inProgressAttempt !== null): ?>
                <a class="btn btn-primary"
                   href="/learning/attempts/<?= $e->attr((string) $detail->inProgressAttempt->attemptId) ?>">
                    <?= $e->html('Continue attempt') ?>
                </a>
            <?php elseif ($detail->assessmentAttemptsUsed < $detail->assessment->maxAttempts): ?>
                <form method="post"
                      action="<?= $e->attr($base . '/assessments/' . (string) $detail->assessment->assessmentId . '/attempts') ?>">
                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                    <button class="btn btn-primary" type="submit"><?= $e->html('Start attempt') ?></button>
                </form>
            <?php else: ?>
                <p class="text-muted"><?= $e->html('No attempts remaining.') ?></p>
            <?php endif; ?>
        <?php endif; ?>
    <?php elseif ($type === ContentItemType::RICH_TEXT): ?>
        <?php if ($detail->richTextHtml !== null && $detail->richTextHtml !== ''): ?>
            <div class="acad-lesson-body"><?= $detail->richTextHtml ?></div>
        <?php else: ?>
            <p class="text-muted mb-0"><?= $e->html('This lesson has no text yet.') ?></p>
        <?php endif; ?>
    <?php elseif ($type === ContentItemType::TEXT_LESSON): ?>
        <?php if ($detail->item->bodyText !== null && $detail->item->bodyText !== ''): ?>
            <div class="acad-lesson-body"><?= nl2br($e->html($detail->item->bodyText)) ?></div>
        <?php else: ?>
            <p class="text-muted mb-0"><?= $e->html('This lesson has no text yet.') ?></p>
        <?php endif; ?>
    <?php elseif ($type === ContentItemType::VIDEO): ?>
        <?php if ($detail->mediaPath !== null): ?>
            <video class="acad-lesson-stage__media" controls preload="metadata"
                   src="<?= $e->attr($detail->mediaPath) ?>">
                <?= $e->html('Your browser cannot play this video.') ?>
            </video>
        <?php elseif ($detail->videoEmbedUrl !== null): ?>
            <div class="ratio ratio-16x9">
                <iframe
                    src="<?= $e->attr($detail->videoEmbedUrl) ?>"
                    title="<?= $e->attr($detail->item->title) ?>"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                    allowfullscreen
                    referrerpolicy="strict-origin-when-cross-origin"
                    loading="lazy"></iframe>
            </div>
        <?php elseif ($detail->videoWatchUrl !== null): ?>
            <a class="btn btn-primary"
               href="<?= $e->attr($detail->videoWatchUrl) ?>"
               target="_blank"
               rel="noopener noreferrer">
                <?= $e->html('Watch Video') ?>
            </a>
        <?php else: ?>
            <div class="alert alert-warning mb-0">
                <?= $e->html('This video lesson is not available to play right now.') ?>
            </div>
        <?php endif; ?>
    <?php elseif ($type === ContentItemType::AUDIO): ?>
        <?php if ($detail->mediaPath !== null): ?>
            <audio class="w-100" controls preload="metadata" src="<?= $e->attr($detail->mediaPath) ?>">
                <?= $e->html('Your browser cannot play this audio.') ?>
            </audio>
        <?php else: ?>
            <div class="alert alert-warning mb-0"><?= $e->html('This audio lesson is not available to play right now.') ?></div>
        <?php endif; ?>
    <?php elseif ($type === ContentItemType::PODCAST): ?>
        <?php if ($delivery->podcastUrl !== null && $detail->podcastDirect): ?>
            <audio class="w-100 mb-3" controls preload="none" src="<?= $e->attr($delivery->podcastUrl) ?>">
                <?= $e->html('Your browser cannot play this audio.') ?>
            </audio>
            <a href="<?= $e->attr($delivery->podcastUrl) ?>" target="_blank" rel="noopener noreferrer">
                <?= $e->html('Listen') ?>
            </a>
        <?php elseif ($delivery->podcastUrl !== null): ?>
            <a class="btn btn-primary" href="<?= $e->attr($delivery->podcastUrl) ?>" target="_blank" rel="noopener noreferrer">
                <?= $e->html('Listen') ?>
            </a>
        <?php else: ?>
            <div class="alert alert-warning mb-0"><?= $e->html('This podcast is not available right now.') ?></div>
        <?php endif; ?>
    <?php elseif ($type === ContentItemType::PDF): ?>
        <?php if ($detail->mediaPath !== null): ?>
            <?php $pdfFilePath = $detail->mediaPath . '/file'; ?>
            <div class="acad-pdf" data-acad-pdf-viewer data-acad-pdf-src="<?= $e->attr($pdfFilePath) ?>">
                <div class="acad-pdf__toolbar">
                    <span class="acad-pdf__name"><?= $e->html($delivery->originalFilename ?? 'Lesson PDF') ?></span>
                    <button class="btn btn-outline-secondary btn-sm" type="button" data-acad-pdf-prev disabled><?= $e->html('Previous') ?></button>
                    <span class="acad-pdf__status" data-acad-pdf-status><?= $e->html('Loading PDF…') ?></span>
                    <button class="btn btn-outline-secondary btn-sm" type="button" data-acad-pdf-next disabled><?= $e->html('Next') ?></button>
                    <a class="btn btn-outline-primary btn-sm" href="<?= $e->attr($detail->mediaPath) ?>" target="_blank" rel="noopener noreferrer">
                        <?= $e->html('Download') ?>
                    </a>
                </div>
                <div class="acad-pdf__stage">
                    <canvas data-acad-pdf-canvas></canvas>
                </div>
                <p class="acad-pdf__error" data-acad-pdf-error hidden><?= $e->html('This PDF could not be opened in the lesson. Use Download.') ?></p>
            </div>
            <script type="module" src="/assets/js/acad/pdf-viewer.js"></script>
        <?php else: ?>
            <div class="alert alert-warning mb-0"><?= $e->html('This PDF is not available right now.') ?></div>
        <?php endif; ?>
    <?php elseif ($type === ContentItemType::LIVE_SESSION): ?>
        <div class="acad-live-card">
            <p class="acad-eyebrow mb-2"><?= $e->html($detail->liveProviderLabel ?? 'Live class') ?></p>
            <?php if ($delivery->liveStartsAt !== null): ?>
                <p class="mb-1"><strong><?= $e->html('Starts') ?></strong> <?= $formatWhen($delivery->liveStartsAt) ?></p>
            <?php endif; ?>
            <?php if ($delivery->liveEndsAt !== null): ?>
                <p class="mb-3"><strong><?= $e->html('Ends') ?></strong> <?= $formatWhen($delivery->liveEndsAt) ?></p>
            <?php endif; ?>
            <?php if ($delivery->liveJoinUrl !== null): ?>
                <a class="btn btn-primary" href="<?= $e->attr($delivery->liveJoinUrl) ?>" target="_blank" rel="noopener noreferrer">
                    <?= $e->html('Join') ?>
                </a>
            <?php endif; ?>
            <?php if ($delivery->liveRecordingUrl !== null): ?>
                <a class="btn btn-outline-secondary ms-2" href="<?= $e->attr($delivery->liveRecordingUrl) ?>" target="_blank" rel="noopener noreferrer">
                    <?= $e->html('Recording') ?>
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <p class="text-muted mb-0"><?= $e->html('This lesson is not available right now.') ?></p>
    <?php endif; ?>
    </div>

    <?php if ($detail->canMarkComplete): ?>
        <form method="post" action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/complete') ?>" class="mb-4">
            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
            <button type="submit" class="btn btn-primary">
                <?= $e->html($type === ContentItemType::LIVE_SESSION ? 'I attended' : 'Mark complete') ?>
            </button>
        </form>
    <?php elseif ($detail->markCompleteBlockedReason !== null && !$detail->progress->isCompleted()): ?>
        <p class="text-muted"><?= $e->html($detail->markCompleteBlockedReason) ?></p>
    <?php endif; ?>

    <?php
    /** @var list<\Academy\Application\Learning\LearningQuestionThreadItemView> $questions */
    $questions = $questions ?? [];
    /** @var bool $canAsk */
    $canAsk = $canAsk ?? false;
    $indiaQa = new \DateTimeZone('Asia/Kolkata');
    ?>

    <section class="acad-panel mt-4" aria-labelledby="notes-heading">
        <h2 id="notes-heading" class="h5"><?= $e->html('Private notes') ?></h2>
        <p class="small text-muted mb-3"><?= $e->html('Only you can see these notes. They are not shared with faculty and do not affect completion.') ?></p>
        <form method="post" action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/notes') ?>">
            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
            <label class="form-label" for="note-body"><?= $e->html('Your notes for this lesson') ?></label>
            <textarea class="form-control mb-2" id="note-body" name="body" rows="4" maxlength="5000"><?= $e->html($noteBody) ?></textarea>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-outline-primary"><?= $e->html('Save note') ?></button>
            </div>
        </form>
        <?php if ($noteBody !== ''): ?>
            <form method="post" class="mt-2" action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/notes/delete') ?>">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $e->html('Delete note') ?></button>
            </form>
        <?php endif; ?>
    </section>

    <?php if ($canAsk || $questions !== []): ?>
        <section class="acad-panel mt-4" aria-labelledby="qa-heading">
            <h2 id="qa-heading" class="h5"><?= $e->html('Ask a question') ?></h2>
            <p class="small text-muted mb-3"><?= $e->html('Choose who should see your question. Review existing questions on this lesson before posting a duplicate.') ?></p>
            <?php if ($questions === []): ?>
                <p class="text-muted"><?= $e->html('No questions on this lesson yet.') ?></p>
            <?php else: ?>
                <ul class="list-unstyled mb-3">
                    <?php foreach ($questions as $thread): ?>
                        <li class="border rounded p-3 mb-3">
                            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                <div class="d-flex flex-wrap gap-2">
                                    <span class="badge text-bg-light border"><?= $e->html($thread->statusLabel) ?></span>
                                    <span class="badge text-bg-light border"><?= $e->html($thread->audienceLabel) ?></span>
                                </div>
                                <span class="small text-muted">
                                    <?= $e->html($thread->askedAt->setTimezone($indiaQa)->format('j M Y, g:i a') . ' IST') ?>
                                </span>
                            </div>
                            <p class="small text-muted mb-2">
                                <?= $e->html(($thread->isOwn ? 'You' : $thread->askerName) . ' · ' . $thread->visibilityCopy) ?>
                                <?php if ($thread->categoryLabel !== null): ?>
                                    · <?= $e->html($thread->categoryLabel) ?>
                                <?php endif; ?>
                            </p>
                            <p class="mb-3"><?= nl2br($e->html($thread->body), false) ?></p>
                            <?php foreach ($thread->responses as $response): ?>
                                <div class="border-start border-3 ps-3 mb-3">
                                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                                        <div class="small text-muted">
                                            <?= $e->html('Response · ' . $response->authorRoleLabel . ' · ' . $response->responderName) ?>
                                            · <?= $e->html($response->respondedAt->setTimezone($indiaQa)->format('j M Y, g:i a') . ' IST') ?>
                                            <?php if ($response->isHelpful): ?>
                                                · <span class="badge text-bg-success"><?= $e->html('Helpful') ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($response->canMarkHelpful): ?>
                                            <form method="post"
                                                  action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/questions/' . (string) $thread->questionId . '/responses/' . (string) $response->responseId . '/helpful') ?>">
                                                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success"><?= $e->html('Mark helpful') ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                    <p class="mb-0"><?= nl2br($e->html($response->body), false) ?></p>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($thread->canReply): ?>
                                <form method="post" class="mb-3"
                                      action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/questions/' . (string) $thread->questionId . '/peer-responses') ?>">
                                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                    <label class="form-label" for="qa-peer-<?= $e->attr((string) $thread->questionId) ?>"><?= $e->html('Reply as a classmate') ?></label>
                                    <textarea class="form-control mb-2" id="qa-peer-<?= $e->attr((string) $thread->questionId) ?>" name="body" rows="3" maxlength="2000" required></textarea>
                                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= $e->html('Post reply') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($thread->canClose): ?>
                                <form method="post"
                                      action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/questions/' . (string) $thread->questionId . '/close') ?>">
                                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $e->html('Close question') ?></button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($canAsk): ?>
                <form method="post" action="<?= $e->attr($base . '/items/' . (string) $detail->item->contentId . '/questions') ?>" class="acad-qa-ask">
                    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                    <fieldset class="mb-3">
                        <legend class="form-label mb-2"><?= $e->html('Who should see this?') ?></legend>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="audience" id="qa-audience-instructor" value="instructor" checked
                                   data-visibility="<?= $e->attr(\Academy\Domain\Learning\LearningQuestionAudience::visibilityCopy('instructor')) ?>">
                            <label class="form-check-label" for="qa-audience-instructor">
                                <?= $e->html(\Academy\Domain\Learning\LearningQuestionAudience::label('instructor')) ?>
                            </label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="audience" id="qa-audience-classmates" value="classmates"
                                   data-visibility="<?= $e->attr(\Academy\Domain\Learning\LearningQuestionAudience::visibilityCopy('classmates')) ?>">
                            <label class="form-check-label" for="qa-audience-classmates">
                                <?= $e->html(\Academy\Domain\Learning\LearningQuestionAudience::label('classmates')) ?>
                            </label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="audience" id="qa-audience-academy" value="academy"
                                   data-visibility="<?= $e->attr(\Academy\Domain\Learning\LearningQuestionAudience::visibilityCopy('academy')) ?>">
                            <label class="form-check-label" for="qa-audience-academy">
                                <?= $e->html(\Academy\Domain\Learning\LearningQuestionAudience::label('academy')) ?>
                            </label>
                        </div>
                        <p class="small text-muted mb-0" id="qa-audience-hint" aria-live="polite">
                            <?= $e->html(\Academy\Domain\Learning\LearningQuestionAudience::visibilityCopy('instructor')) ?>
                        </p>
                    </fieldset>
                    <div class="mb-3 d-none" id="qa-category-wrap">
                        <label class="form-label" for="qa-category"><?= $e->html('Topic') ?></label>
                        <select class="form-select" id="qa-category" name="category">
                            <option value=""><?= $e->html('Choose a topic') ?></option>
                            <?php foreach (\Academy\Domain\Learning\LearningQuestionCategory::ALL as $categoryKey): ?>
                                <option value="<?= $e->attr($categoryKey) ?>"><?= $e->html(\Academy\Domain\Learning\LearningQuestionCategory::label($categoryKey)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="small text-muted mb-0 mt-1"><?= $e->html('Topics help academy staff sort your question. This is not a support ticket.') ?></p>
                    </div>
                    <label class="form-label" for="qa-body"><?= $e->html('Your question') ?></label>
                    <textarea class="form-control mb-2" id="qa-body" name="body" rows="4" maxlength="2000" required></textarea>
                    <button type="submit" class="btn btn-outline-primary"><?= $e->html('Send question') ?></button>
                </form>
                <script>
                    (function () {
                        var form = document.currentScript && document.currentScript.previousElementSibling;
                        if (!form || !form.classList.contains('acad-qa-ask')) {
                            form = document.querySelector('.acad-qa-ask');
                        }
                        if (!form) return;
                        var hint = form.querySelector('#qa-audience-hint');
                        var categoryWrap = form.querySelector('#qa-category-wrap');
                        var categorySelect = form.querySelector('#qa-category');
                        if (!hint) return;
                        function syncAudience() {
                            var selected = form.querySelector('input[name="audience"]:checked');
                            if (!selected) return;
                            hint.textContent = selected.getAttribute('data-visibility') || '';
                            var isAcademy = selected.value === 'academy';
                            if (categoryWrap) {
                                categoryWrap.classList.toggle('d-none', !isAcademy);
                            }
                            if (categorySelect) {
                                categorySelect.required = isAcademy;
                                if (!isAcademy) {
                                    categorySelect.value = '';
                                }
                            }
                        }
                        form.querySelectorAll('input[name="audience"]').forEach(function (radio) {
                            radio.addEventListener('change', syncAudience);
                        });
                        syncAudience();
                    })();
                </script>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="d-flex gap-2 mt-3">
        <?php if ($detail->previousContentId !== null): ?>
            <a class="btn btn-outline-secondary btn-sm"
               href="<?= $e->attr($base . '/items/' . (string) $detail->previousContentId) ?>">
                <?= $e->html('Previous') ?>
            </a>
        <?php endif; ?>
        <?php if ($detail->nextContentId !== null): ?>
            <a class="btn btn-outline-primary btn-sm"
               href="<?= $e->attr($base . '/items/' . (string) $detail->nextContentId) ?>">
                <?= $e->html('Next') ?>
            </a>
        <?php endif; ?>
    </div>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
