<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Application\Learning\FacultyQuestionDetailView $detail */
/** @var ?string $flash */
/** @var ?string $error */

$india = new DateTimeZone('Asia/Kolkata');

ob_start();
?>
<p class="mb-3"><a href="/admin/academy-questions"><?= $e->html('← Academy Q&A') ?></a></p>

<header class="acad-page-header mb-4">
    <p class="acad-eyebrow mb-2"><?= $e->html('Ask the academy') ?></p>
    <h1 class="acad-page-header__title"><?= $e->html($detail->lessonTitle) ?></h1>
    <p class="acad-page-header__lead mb-0">
        <?= $e->html($detail->courseTitle . ' · ' . $detail->chapterTitle . ' · ' . $detail->learnerName) ?>
        <?php if ($detail->categoryLabel !== null): ?>
            · <?= $e->html($detail->categoryLabel) ?>
        <?php endif; ?>
    </p>
</header>

<?php if ($flash !== null): ?>
    <div class="alert alert-success"><?= $e->html($flash) ?></div>
<?php endif; ?>
<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e->html($error) ?></div>
<?php endif; ?>

<section class="acad-panel mb-4">
    <div class="d-flex justify-content-between gap-2 mb-3">
        <span class="badge text-bg-light border"><?= $e->html($detail->statusLabel) ?></span>
        <span class="small text-muted"><?= $e->html($detail->askedAt->setTimezone($india)->format('j M Y, g:i a') . ' IST') ?></span>
    </div>
    <p class="mb-0"><?= nl2br($e->html($detail->body), false) ?></p>
</section>

<section class="acad-panel mb-4" aria-labelledby="responses-heading">
    <h2 id="responses-heading" class="h5"><?= $e->html('Responses') ?></h2>
    <?php if ($detail->responses === []): ?>
        <p class="text-muted mb-0"><?= $e->html('No responses yet.') ?></p>
    <?php else: ?>
        <?php foreach ($detail->responses as $response): ?>
            <div class="border-start border-3 ps-3 mb-3">
                <div class="small text-muted mb-1">
                    <?= $e->html(($response->authorRoleLabel ?? 'Staff') . ' · ' . $response->responderName) ?>
                    · <?= $e->html($response->respondedAt->setTimezone($india)->format('j M Y, g:i a') . ' IST') ?>
                </div>
                <p class="mb-0"><?= nl2br($e->html($response->body), false) ?></p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php if ($detail->canRespond): ?>
    <form method="post" action="/admin/academy-questions/<?= $e->attr((string) $detail->questionId) ?>/responses" class="mb-3">
        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
        <label class="form-label" for="academy-response-body"><?= $e->html('Response') ?></label>
        <textarea class="form-control mb-2" id="academy-response-body" name="body" rows="4" maxlength="2000" required></textarea>
        <button type="submit" class="btn btn-primary"><?= $e->html('Post response') ?></button>
    </form>
<?php endif; ?>

<?php if ($detail->canClose): ?>
    <form method="post" action="/admin/academy-questions/<?= $e->attr((string) $detail->questionId) ?>/close">
        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
        <button type="submit" class="btn btn-outline-secondary"><?= $e->html('Close question') ?></button>
    </form>
<?php endif; ?>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
