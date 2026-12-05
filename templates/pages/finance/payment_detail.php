<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Domain\Payments\Payment $payment */
/** @var list<array<string, mixed>> $history */
/** @var string $amountDisplay */
/** @var string $baseDisplay */
/** @var string $gstDisplay */

ob_start();
?>
<div class="acad-finance-payment-detail">
    <?php
    $crumbs = [
        ['label' => 'Payments', 'href' => '/finance/payments'],
        ['label' => 'Payment detail'],
    ];
    require dirname(__DIR__, 2) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('Finance') ?></p>
        <h1 class="acad-page-header__title mb-0"><?= $e->html($payment->publicReference) ?></h1>
    </header>

    <dl class="row">
        <dt class="col-sm-3"><?= $e->html('Status') ?></dt>
        <dd class="col-sm-9 text-uppercase"><?= $e->html($payment->status) ?></dd>
        <dt class="col-sm-3"><?= $e->html('Application') ?></dt>
        <dd class="col-sm-9"><?= $e->html((string) $payment->applicationId) ?></dd>
        <dt class="col-sm-3"><?= $e->html('Provider') ?></dt>
        <dd class="col-sm-9"><?= $e->html($payment->provider) ?></dd>
        <dt class="col-sm-3"><?= $e->html('Provider order') ?></dt>
        <dd class="col-sm-9"><?= $e->html($payment->providerOrderId ?? '—') ?></dd>
        <dt class="col-sm-3"><?= $e->html('Base / GST / Total') ?></dt>
        <dd class="col-sm-9">
            <?= $e->html($payment->currency . ' ' . $baseDisplay . ' + ' . $gstDisplay . ' = ' . $amountDisplay) ?>
        </dd>
        <dt class="col-sm-3"><?= $e->html('Attempt') ?></dt>
        <dd class="col-sm-9"><?= $e->html((string) $payment->attemptNumber) ?></dd>
        <dt class="col-sm-3"><?= $e->html('Failure category') ?></dt>
        <dd class="col-sm-9"><?= $e->html($payment->failureCategory ?? '—') ?></dd>
    </dl>

    <h2 class="h5 mt-4"><?= $e->html('Status history') ?></h2>
    <ul>
        <?php foreach ($history as $row): ?>
            <li>
                <?= $e->html((string) $row['created_at']) ?>:
                <?= $e->html((string) $row['status_before']) ?>
                → <?= $e->html((string) $row['status_after']) ?>
                (<?= $e->html((string) $row['source']) ?>)
            </li>
        <?php endforeach; ?>
        <?php if ($history === []): ?>
            <li><?= $e->html('No history.') ?></li>
        <?php endif; ?>
    </ul>

    <?php if ($payment->status === \Academy\Domain\Payments\PaymentStatus::RECONCILIATION_PENDING
        || $payment->status === \Academy\Domain\Payments\PaymentStatus::PENDING): ?>
        <h2 class="h5 mt-4"><?= $e->html('Retry reconciliation') ?></h2>
        <form method="post" action="/finance/payments/<?= $e->attr($payment->paymentId) ?>/reconcile">
            <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
            <div class="mb-3">
                <label class="form-label" for="reason"><?= $e->html('Reason') ?></label>
                <input class="form-control" type="text" id="reason" name="reason" required maxlength="255">
            </div>
            <button type="submit" class="btn btn-primary"><?= $e->html('Retry reconciliation') ?></button>
        </form>
    <?php endif; ?>

    <p class="mt-4 mb-0">
        <a href="/finance/payments" class="acad-page-nav__link"><?= $e->html('Back to payments') ?></a>
        · <a href="/finance/reconciliation"><?= $e->html('Reconciliation queue') ?></a>
    </p>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
