<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var array{items: list<\Academy\Domain\Notifications\NotificationDelivery>, total: int, status: ?string} $page */

ob_start();
?>
<div class="acad-admin-notifications">
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('Operations') ?></p>
        <h1 class="acad-page-header__title"><?= $e->html('Notification deliveries') ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('Inspect outbound email and channel deliveries, filter by status, and open a delivery for retry detail.') ?>
        </p>
    </header>

    <form method="get" class="acad-ops-panel mb-4">
        <div class="row g-3 align-items-end">
            <div class="col-sm-4 col-md-3">
                <label class="form-label" for="status"><?= $e->html('Status') ?></label>
                <select class="form-select" id="status" name="status">
                    <option value=""><?= $e->html('All statuses') ?></option>
                    <?php foreach (['pending', 'processing', 'delivered', 'failed', 'dead'] as $status): ?>
                        <option value="<?= $e->attr($status) ?>" <?= ($page['status'] ?? null) === $status ? 'selected' : '' ?>>
                            <?= $e->html(ucfirst($status)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary" type="submit"><?= $e->html('Filter') ?></button>
            </div>
        </div>
    </form>

    <p class="text-muted small mb-2"><?= $e->html('Total: ' . (string) $page['total']) ?></p>

    <?php if ($page['items'] === []): ?>
        <section class="acad-empty-state" aria-labelledby="notif-empty-heading">
            <h2 id="notif-empty-heading" class="h5 mb-2"><?= $e->html('No deliveries in this view') ?></h2>
            <p class="mb-0"><?= $e->html('When the academy sends transactional messages, each delivery attempt is listed here for audit and support.') ?></p>
        </section>
    <?php else: ?>
        <div class="acad-table-panel">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                    <tr>
                        <th><?= $e->html('ID') ?></th>
                        <th><?= $e->html('Event') ?></th>
                        <th><?= $e->html('Template') ?></th>
                        <th><?= $e->html('Recipient') ?></th>
                        <th><?= $e->html('Status') ?></th>
                        <th><?= $e->html('Attempts') ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($page['items'] as $item): ?>
                        <tr>
                            <td>
                                <a class="fw-semibold" href="/admin/notifications/<?= $e->attr($item->notificationDeliveryId) ?>">
                                    <?= $e->html((string) $item->notificationDeliveryId) ?>
                                </a>
                            </td>
                            <td><?= $e->html($item->sourceEventType) ?></td>
                            <td><?= $e->html($item->templateKey . ' v' . $item->templateVersion) ?></td>
                            <td><?= $e->html($item->recipientMasked) ?></td>
                            <td><span class="badge text-bg-light border text-uppercase"><?= $e->html($item->status) ?></span></td>
                            <td><?= $e->html((string) $item->attemptCount) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 3) . '/layouts/base.php';
