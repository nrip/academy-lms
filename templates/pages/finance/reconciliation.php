<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var array{
 *   payments: list<\Academy\Domain\Payments\Payment>,
 *   payment_total: int,
 *   webhook_events: list<\Academy\Domain\Payments\Webhook\PaymentWebhookEvent>,
 *   webhook_total: int
 * } $overview */

ob_start();
?>
<div class="acad-finance-reconciliation">
    <?php
    $crumbs = [
        ['label' => 'Payments', 'href' => '/finance/payments'],
        ['label' => 'Reconciliation'],
    ];
    require dirname(__DIR__, 2) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('Finance') ?></p>
        <h1 class="acad-page-header__title"><?= $e->html('Payment reconciliation') ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('Review payments waiting for reconciliation and webhook receipts that failed processing.') ?>
        </p>
    </header>

    <div class="row g-3 g-lg-4">
        <div class="col-lg-6">
            <section class="acad-ops-panel h-100" aria-labelledby="recon-payments-heading">
                <div class="d-flex justify-content-between align-items-baseline gap-2 mb-3">
                    <h2 id="recon-payments-heading" class="h5 mb-0"><?= $e->html('Pending payments') ?></h2>
                    <span class="badge text-bg-light border"><?= $e->html((string) $overview['payment_total']) ?></span>
                </div>
                <?php if ($overview['payments'] === []): ?>
                    <p class="text-muted mb-0"><?= $e->html('No payments are waiting for reconciliation.') ?></p>
                <?php else: ?>
                    <ul class="acad-ops-list mb-0">
                        <?php foreach ($overview['payments'] as $payment): ?>
                            <li class="acad-ops-list__item">
                                <div>
                                    <a class="fw-semibold" href="/finance/payments/<?= $e->attr($payment->paymentId) ?>">
                                        <?= $e->html($payment->publicReference) ?>
                                    </a>
                                    <div class="small text-muted text-uppercase"><?= $e->html($payment->status) ?></div>
                                </div>
                                <a class="btn btn-sm btn-outline-primary" href="/finance/payments/<?= $e->attr($payment->paymentId) ?>">
                                    <?= $e->html('Open') ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="acad-ops-panel h-100" aria-labelledby="recon-webhooks-heading">
                <div class="d-flex justify-content-between align-items-baseline gap-2 mb-3">
                    <h2 id="recon-webhooks-heading" class="h5 mb-0"><?= $e->html('Failed webhook receipts') ?></h2>
                    <span class="badge text-bg-light border"><?= $e->html((string) $overview['webhook_total']) ?></span>
                </div>
                <?php if ($overview['webhook_events'] === []): ?>
                    <p class="text-muted mb-0"><?= $e->html('No failed or dead webhook receipts right now.') ?></p>
                <?php else: ?>
                    <ul class="acad-ops-list mb-0">
                        <?php foreach ($overview['webhook_events'] as $event): ?>
                            <li class="acad-ops-list__item">
                                <div>
                                    <div class="fw-semibold"><?= $e->html($event->providerEventId) ?></div>
                                    <div class="small text-muted">
                                        <?= $e->html($event->eventType) ?>
                                        · <?= $e->html($event->processingStatus) ?>
                                        <?php if ($event->failureCategoryProcessing !== null): ?>
                                            · <?= $e->html($event->failureCategoryProcessing) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
