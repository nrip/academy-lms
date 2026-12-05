<?php

declare(strict_types=1);

use Academy\Domain\Review\ReviewerQueueFilter;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Application\Review\ReviewerQueuePage $page */
/** @var list<string> $filters */
/** @var int|null $authUserId */

/** @var array<string, string> $filterLabels */
$filterLabels = [
    ReviewerQueueFilter::UNASSIGNED => 'Unassigned',
    ReviewerQueueFilter::ASSIGNED_TO_ME => 'Assigned to me',
    ReviewerQueueFilter::UNDER_REVIEW => 'Under review',
    ReviewerQueueFilter::RESUBMISSION_REQUESTED => 'Resubmission requested',
    ReviewerQueueFilter::READY_FOR_DECISION => 'Ready for decision',
    ReviewerQueueFilter::RECENTLY_DECIDED => 'Recently decided',
];

ob_start();
?>
<div class="acad-reviewer-queue">
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('Credential review') ?></p>
        <h1 class="acad-page-header__title"><?= $e->html('Application queue') ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('Claim applications, verify documents, and record admission decisions.') ?>
        </p>
    </header>

    <div class="acad-ops-toolbar mb-4" role="group" aria-label="<?= $e->attr('Queue filters') ?>">
        <?php foreach ($filters as $filterKey): ?>
            <a
                class="acad-ops-chip<?= $page->filter === $filterKey ? ' acad-ops-chip--active' : '' ?>"
                href="/reviewer/applications?filter=<?= $e->attr($filterKey) ?>"
            ><?= $e->html($filterLabels[$filterKey] ?? $filterKey) ?></a>
        <?php endforeach; ?>
    </div>

    <?php if ($page->items === []): ?>
        <section class="acad-empty-state" aria-labelledby="reviewer-empty-heading">
            <h2 id="reviewer-empty-heading" class="h5 mb-2"><?= $e->html('Nothing in this view') ?></h2>
            <p class="mb-0"><?= $e->html('No applications match this filter right now. Try another filter or check again after new submissions arrive.') ?></p>
        </section>
    <?php else: ?>
        <div class="acad-table-panel">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?= $e->html('Application') ?></th>
                            <th><?= $e->html('Learner') ?></th>
                            <th><?= $e->html('Course') ?></th>
                            <th><?= $e->html('Batch') ?></th>
                            <th><?= $e->html('Submitted') ?></th>
                            <th><?= $e->html('Status') ?></th>
                            <th><?= $e->html('Assignment') ?></th>
                            <th><?= $e->html('SLA') ?></th>
                            <th><?= $e->html('Documents') ?></th>
                            <th class="text-end"><?= $e->html('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($page->items as $item): ?>
                            <tr>
                                <td>
                                    <a class="fw-semibold" href="/reviewer/applications/<?= $e->attr($item->applicationId) ?>">
                                        <?= $e->html($item->applicationNumber) ?>
                                    </a>
                                </td>
                                <td><?= $e->html($item->learnerDisplayName !== '' ? $item->learnerDisplayName : '—') ?></td>
                                <td><?= $e->html($item->courseTitle) ?></td>
                                <td><?= $e->html($item->batchLabel) ?></td>
                                <td>
                                    <?= $item->submittedAt !== null
                                        ? $e->html($item->submittedAt->format('d M Y H:i'))
                                        : $e->html('—') ?>
                                </td>
                                <td><span class="badge text-bg-secondary"><?= $e->html(match ($item->status) {
                                    'under_review' => 'Under review',
                                    'resubmission_requested' => 'Correction required',
                                    'payment_pending' => 'Payment pending',
                                    'awaiting_verification' => 'Awaiting verification',
                                    'admitted' => 'Admitted',
                                    'rejected' => 'Rejected',
                                    'draft' => 'Draft',
                                    'submitted' => 'Submitted',
                                    default => $item->status,
                                }) ?></span></td>
                                <td>
                                    <?php if ($item->assignedReviewerUserId === null): ?>
                                        <?= $e->html('Unassigned') ?>
                                    <?php elseif ($authUserId !== null && $item->assignedReviewerUserId === $authUserId): ?>
                                        <?= $e->html('Assigned to you') ?>
                                    <?php else: ?>
                                        <?= $e->html('Assigned (#') ?><?= $e->html((string) $item->assignedReviewerUserId) ?><?= $e->html(')') ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($item->slaAgeBand !== null): ?>
                                        <span class="badge text-bg-light border"><?= $e->html($item->slaAgeBand) ?></span>
                                    <?php else: ?>
                                        <?= $e->html('—') ?>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= $e->html($item->documentCompletenessSummary) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($item->assignedReviewerUserId === null): ?>
                                        <form method="post" action="/reviewer/applications/<?= $e->attr($item->applicationId) ?>/claim" class="d-inline">
                                            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-primary"><?= $e->html('Claim') ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <a class="btn btn-sm btn-primary" href="/reviewer/applications/<?= $e->attr($item->applicationId) ?>"><?= $e->html('Open') ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <nav class="acad-pagination mt-3" aria-label="<?= $e->attr('Queue pagination') ?>">
            <?php if ($page->page > 1): ?>
                <a class="btn btn-outline-secondary btn-sm" href="/reviewer/applications?filter=<?= $e->attr($page->filter) ?>&amp;page=<?= $e->attr((string) ($page->page - 1)) ?>"><?= $e->html('Previous') ?></a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
            <span class="text-muted small"><?= $e->html('Page ' . $page->page) ?></span>
            <?php if (count($page->items) >= $page->perPage): ?>
                <a class="btn btn-outline-secondary btn-sm" href="/reviewer/applications?filter=<?= $e->attr($page->filter) ?>&amp;page=<?= $e->attr((string) ($page->page + 1)) ?>"><?= $e->html('Next') ?></a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
<?php
$content = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
