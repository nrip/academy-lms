<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var bool $canSendAll */
/** @var list<\Academy\Domain\Courses\Course> $courses */
/** @var list<\Academy\Domain\Notifications\StaffBroadcast> $recent */
/** @var array{audience_type: string, course_id: string, subject: string, body: string} $values */
/** @var array<string, list<string>> $errors */
/** @var bool $sent */
/** @var ?int $sentRecipientCount */

use Academy\Domain\Notifications\StaffBroadcastAudienceType;

$india = new DateTimeZone('Asia/Kolkata');
$fieldError = static function (array $errors, string $field) use ($e): void {
    if (!isset($errors[$field]) || $errors[$field] === []) {
        return;
    }
    echo '<div class="invalid-feedback d-block">';
    foreach ($errors[$field] as $message) {
        echo '<div>' . $e->html($message) . '</div>';
    }
    echo '</div>';
};

ob_start();
?>
<header class="acad-page-header mb-4">
    <p class="acad-eyebrow mb-2"><?= $e->html('Course Admin') ?></p>
    <h1 class="acad-page-header__title"><?= $e->html('Message learners') ?></h1>
    <p class="acad-page-header__lead mb-0">
        <?= $e->html('Send an email and in-app update to all active learners, or to learners enrolled on a course.') ?>
    </p>
</header>

<?php if ($sent): ?>
    <div class="alert alert-success" role="status">
        <?= $e->html(
            $sentRecipientCount !== null
                ? 'Message queued for ' . $sentRecipientCount . ' learner(s). Delivery runs in the background.'
                : 'Message queued. Delivery runs in the background.',
        ) ?>
    </div>
<?php endif; ?>

<section class="acad-panel mb-4" aria-labelledby="compose-heading">
    <h2 id="compose-heading" class="h5"><?= $e->html('Compose') ?></h2>
    <form method="post" action="/admin/messages" class="acad-stack">
        <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">

        <div class="mb-3">
            <label class="form-label" for="audience_type"><?= $e->html('Audience') ?></label>
            <select
                class="form-select<?= isset($errors['audience_type']) ? ' is-invalid' : '' ?>"
                id="audience_type"
                name="audience_type"
                required
            >
                <?php if ($canSendAll): ?>
                    <option
                        value="<?= $e->attr(StaffBroadcastAudienceType::ALL_LEARNERS) ?>"
                        <?= $values['audience_type'] === StaffBroadcastAudienceType::ALL_LEARNERS ? 'selected' : '' ?>
                    >
                        <?= $e->html('All active learners') ?>
                    </option>
                <?php endif; ?>
                <option
                    value="<?= $e->attr(StaffBroadcastAudienceType::COURSE) ?>"
                    <?= $values['audience_type'] === StaffBroadcastAudienceType::COURSE || !$canSendAll ? 'selected' : '' ?>
                >
                    <?= $e->html('Learners on a course') ?>
                </option>
            </select>
            <?php $fieldError($errors, 'audience_type'); ?>
        </div>

        <div class="mb-3">
            <label class="form-label" for="course_id"><?= $e->html('Course') ?></label>
            <select
                class="form-select<?= isset($errors['course_id']) ? ' is-invalid' : '' ?>"
                id="course_id"
                name="course_id"
            >
                <option value=""><?= $e->html('Select a course') ?></option>
                <?php foreach ($courses as $course): ?>
                    <option
                        value="<?= $e->attr((string) $course->courseId) ?>"
                        <?= $values['course_id'] === (string) $course->courseId ? 'selected' : '' ?>
                    >
                        <?= $e->html($course->masterTitle) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="form-text"><?= $e->html('Required when the audience is a course. Includes scheduled and active enrolments.') ?></div>
            <?php $fieldError($errors, 'course_id'); ?>
        </div>

        <div class="mb-3">
            <label class="form-label" for="subject"><?= $e->html('Subject') ?></label>
            <input
                type="text"
                class="form-control<?= isset($errors['subject']) ? ' is-invalid' : '' ?>"
                id="subject"
                name="subject"
                maxlength="200"
                required
                value="<?= $e->attr($values['subject']) ?>"
            >
            <?php $fieldError($errors, 'subject'); ?>
        </div>

        <div class="mb-3">
            <label class="form-label" for="body"><?= $e->html('Message') ?></label>
            <textarea
                class="form-control<?= isset($errors['body']) ? ' is-invalid' : '' ?>"
                id="body"
                name="body"
                rows="8"
                maxlength="5000"
                required
            ><?= $e->html($values['body']) ?></textarea>
            <div class="form-text"><?= $e->html('Plain text only. No attachments. Maximum 5,000 characters.') ?></div>
            <?php $fieldError($errors, 'body'); ?>
        </div>

        <button type="submit" class="btn btn-primary"><?= $e->html('Send message') ?></button>
    </form>
</section>

<section class="acad-panel" aria-labelledby="history-heading">
    <h2 id="history-heading" class="h5"><?= $e->html('Your recent sends') ?></h2>
    <?php if ($recent === []): ?>
        <p class="text-muted mb-0"><?= $e->html('No broadcasts sent yet.') ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col"><?= $e->html('When') ?></th>
                        <th scope="col"><?= $e->html('Audience') ?></th>
                        <th scope="col"><?= $e->html('Subject') ?></th>
                        <th scope="col" class="text-end"><?= $e->html('Recipients') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent as $item): ?>
                        <tr>
                            <td class="text-nowrap">
                                <?= $e->html($item->createdAt->setTimezone($india)->format('j M Y, g:i a') . ' IST') ?>
                            </td>
                            <td>
                                <?= $e->html(
                                    $item->audienceType === StaffBroadcastAudienceType::ALL_LEARNERS
                                        ? 'All learners'
                                        : ('Course #' . (string) $item->courseId),
                                ) ?>
                            </td>
                            <td><?= $e->html($item->subject) ?></td>
                            <td class="text-end"><?= $e->html((string) $item->recipientCount) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
