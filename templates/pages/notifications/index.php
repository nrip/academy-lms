<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var list<\Academy\Domain\Notifications\InAppNotification> $items */
/** @var int $unread */

$india = new DateTimeZone('Asia/Kolkata');

ob_start();
?>
<div class="acad-inbox">
    <?php
    $crumbs = [
        ['label' => 'My learning', 'href' => '/dashboard'],
        ['label' => 'Updates'],
    ];
    require dirname(__DIR__, 2) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('Learner') ?></p>
        <h1 class="acad-page-header__title"><?= $e->html('Updates') ?></h1>
        <?php if ($items !== []): ?>
            <p class="acad-page-header__lead mb-0">
                <?= $e->html($unread === 0
                    ? 'You are up to date — no unread messages.'
                    : ($unread === 1 ? '1 unread message.' : $unread . ' unread messages.')) ?>
            </p>
        <?php endif; ?>
    </header>

    <?php if ($items === []): ?>
        <section class="acad-empty-state" aria-labelledby="inbox-empty-heading">
            <h2 id="inbox-empty-heading" class="h5 mb-2"><?= $e->html('Your inbox is clear') ?></h2>
            <p class="mb-3">
                <?= $e->html('Admission decisions, payment confirmations, and learning reminders will appear here when the academy sends them.') ?>
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-primary" href="/dashboard"><?= $e->html('Back to my learning') ?></a>
                <a class="btn btn-outline-primary" href="/courses"><?= $e->html('Browse courses') ?></a>
            </div>
        </section>
    <?php else: ?>
        <ul class="list-unstyled mb-0">
            <?php foreach ($items as $item): ?>
                <li class="acad-inbox__item<?= $item->isRead() ? '' : ' acad-inbox__item--unread' ?>">
                    <div class="d-flex justify-content-between gap-3 flex-wrap">
                        <h2 class="h6 mb-1"><?= $e->html($item->title) ?></h2>
                        <time class="small text-muted" datetime="<?= $e->attr($item->createdAt->format(DateTimeInterface::ATOM)) ?>">
                            <?= $e->html($item->createdAt->setTimezone($india)->format('j M Y, g:i a') . ' IST') ?>
                        </time>
                    </div>
                    <p class="acad-inbox__body mb-3"><?= $e->html($item->body) ?></p>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-sm btn-outline-primary" href="<?= $e->attr($item->href) ?>"><?= $e->html('Open') ?></a>
                        <?php if (!$item->isRead()): ?>
                            <form method="post" action="/notifications/<?= $e->attr((string) $item->id) ?>/read" class="d-inline">
                                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                                <button type="submit" class="btn btn-sm btn-link"><?= $e->html('Mark read') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
