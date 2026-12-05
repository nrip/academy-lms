<?php

declare(strict_types=1);

use Academy\Domain\Payments\PaymentAmountSnapshot;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var array{items: list<\Academy\Domain\Payments\Payment>, total: int, limit: int, offset: int} $page */
/** @var array{status: ?string, public_reference: ?string, provider_order_id: ?string, application_id: ?int} $filters */

ob_start();
?>
<div class="acad-finance-payments">
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('Finance') ?></p>
        <h1 class="acad-page-header__title"><?= $e->html('Payments') ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('Search captured attempts, open a payment for detail, or jump to reconciliation when amounts need checking.') ?>
        </p>
        <div class="acad-page-header__actions mt-3">
            <a class="btn btn-outline-primary btn-sm" href="/finance/reconciliation"><?= $e->html('Open reconciliation') ?></a>
        </div>
    </header>

    <form method="get" action="/finance/payments" class="acad-ops-panel mb-4">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label" for="status"><?= $e->html('Status') ?></label>
                <input class="form-control" id="status" name="status" value="<?= $e->attr((string) ($filters['status'] ?? '')) ?>" placeholder="<?= $e->attr('e.g. successful') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="public_reference"><?= $e->html('Public reference') ?></label>
                <input class="form-control" id="public_reference" name="public_reference" value="<?= $e->attr((string) ($filters['public_reference'] ?? '')) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="provider_order_id"><?= $e->html('Provider order') ?></label>
                <input class="form-control" id="provider_order_id" name="provider_order_id" value="<?= $e->attr((string) ($filters['provider_order_id'] ?? '')) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="application_id"><?= $e->html('Application ID') ?></label>
                <input class="form-control" id="application_id" name="application_id" value="<?= $e->attr($filters['application_id'] !== null ? (string) $filters['application_id'] : '') ?>">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100"><?= $e->html('Filter') ?></button>
            </div>
        </div>
    </form>

    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <p class="text-muted small mb-0"><?= $e->html('Showing ' . count($page['items']) . ' of ' . $page['total']) ?></p>
    </div>

    <?php if ($page['items'] === []): ?>
        <section class="acad-empty-state" aria-labelledby="payments-empty-heading">
            <h2 id="payments-empty-heading" class="h5 mb-2"><?= $e->html('No payments match') ?></h2>
            <p class="mb-0"><?= $e->html('Adjust the filters or wait for new gateway attempts. Successful captures and pending reconciliation items appear here.') ?></p>
        </section>
    <?php else: ?>
        <div class="acad-table-panel">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?= $e->html('Reference') ?></th>
                            <th><?= $e->html('Application') ?></th>
                            <th><?= $e->html('Status') ?></th>
                            <th><?= $e->html('Amount') ?></th>
                            <th><?= $e->html('Provider order') ?></th>
                            <th><?= $e->html('Attempt') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($page['items'] as $payment): ?>
                        <tr>
                            <td>
                                <a class="fw-semibold" href="/finance/payments/<?= $e->attr($payment->paymentId) ?>">
                                    <?= $e->html($payment->publicReference) ?>
                                </a>
                            </td>
                            <td><?= $e->html((string) $payment->applicationId) ?></td>
                            <td><span class="badge text-bg-light border text-uppercase"><?= $e->html($payment->status) ?></span></td>
                            <td><?= $e->html($payment->currency . ' ' . PaymentAmountSnapshot::minorToDecimal($payment->amountMinor)) ?></td>
                            <td><?= $e->html($payment->providerOrderId ?? '—') ?></td>
                            <td><?= $e->html((string) $payment->attemptNumber) ?></td>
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
require dirname(__DIR__, 2) . '/layouts/base.php';
