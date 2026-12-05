<?php

declare(strict_types=1);

use Academy\Domain\Admissions\ApplicationStatus;
use Academy\Domain\Payments\PaymentAmountSnapshot;
use Academy\Domain\Payments\PaymentStatus;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var string $csrf */
/** @var \Academy\Application\Payments\PaymentCheckoutView $view */
/** @var string|null $error */

$application = $view->application;
$snapshot = $view->snapshotPreview;

ob_start();
?>
<div class="acad-payment-checkout">
    <?php
    $crumbs = [
        ['label' => 'My learning', 'href' => '/dashboard'],
        ['label' => 'Application', 'href' => '/applications/' . $application->applicationId],
        ['label' => 'Payment'],
    ];
    require dirname(__DIR__, 2) . '/partials/page_nav.php';
    ?>
    <header class="acad-page-header mb-4">
        <p class="acad-eyebrow mb-2"><?= $e->html('Payment') ?></p>
        <h1 class="acad-page-header__title mb-2"><?= $e->html('Checkout') ?></h1>
        <p class="acad-page-header__lead mb-0">
            <?= $e->html('Application ' . $application->applicationNumber) ?>
            · <span class="acad-pill acad-pill--info text-uppercase"><?= $e->html(str_replace('_', ' ', $application->status)) ?></span>
        </p>
    </header>

    <?php if ($error !== null && $error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= $e->html($error) ?></div>
    <?php endif; ?>

    <?php if ($application->status !== ApplicationStatus::PAYMENT_PENDING): ?>
        <div class="alert alert-warning" role="status">
            <?= $e->html('Payment is only available when your application is payment pending.') ?>
        </div>
    <?php elseif ($snapshot === null): ?>
        <div class="alert alert-danger" role="alert">
            <?= $e->html('Payable amount could not be calculated for this application.') ?>
        </div>
    <?php else: ?>
        <section class="acad-ops-panel mb-4">
            <h2 class="h5 mb-3"><?= $e->html('Payable summary') ?></h2>
            <dl class="row mb-3">
                <dt class="col-sm-4"><?= $e->html('Course fee') ?></dt>
                <dd class="col-sm-8"><?= $e->html($snapshot->currency . ' ' . PaymentAmountSnapshot::minorToDecimal($snapshot->baseFeeMinor)) ?></dd>
                <dt class="col-sm-4"><?= $e->html('GST (' . $snapshot->gstRatePercent . '%)') ?></dt>
                <dd class="col-sm-8"><?= $e->html($snapshot->currency . ' ' . PaymentAmountSnapshot::minorToDecimal($snapshot->gstMinor)) ?></dd>
                <dt class="col-sm-4"><?= $e->html('Total payable') ?></dt>
                <dd class="col-sm-8 fw-semibold fs-5 text-teal"><?= $e->html($snapshot->currency . ' ' . PaymentAmountSnapshot::minorToDecimal($snapshot->totalPayableMinor)) ?></dd>
            </dl>
            <p class="small text-muted mb-0"><?= $e->html('Amounts are fixed from your approved application. Client-supplied amounts are never used.') ?></p>
        </section>

        <?php if ($view->canInitiate): ?>
            <form method="post" action="/applications/<?= $e->attr($application->applicationId) ?>/payments" class="mb-4">
                <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
                <button type="submit" class="btn btn-primary btn-lg"><?= $e->html('Pay now') ?></button>
            </form>
        <?php else: ?>
            <div class="alert alert-info" role="status">
                <?= $e->html('A payment attempt is already in progress, or a new attempt is not allowed yet.') ?>
                <a class="alert-link" href="/applications/<?= $e->attr($application->applicationId) ?>/payment-result"><?= $e->html('View payment status') ?></a>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($view->attempts !== []): ?>
        <section class="acad-ops-panel mt-4">
            <h2 class="h5 mb-3"><?= $e->html('Previous attempts') ?></h2>
            <ul class="list-unstyled mb-0">
                <?php foreach ($view->attempts as $attempt): ?>
                    <li class="acad-next-step__item mb-3">
                        <div>
                            <a href="/applications/<?= $e->attr($application->applicationId) ?>/payments/<?= $e->attr($attempt->paymentId) ?>">
                                <?= $e->html($attempt->publicReference) ?>
                            </a>
                            <?php if (PaymentStatus::isInFlight($attempt->status)): ?>
                                <div class="small text-muted"><?= $e->html('In progress — confirmation comes from the payment gateway, not this page alone.') ?></div>
                            <?php endif; ?>
                        </div>
                        <span class="acad-pill acad-pill--neutral text-uppercase"><?= $e->html(str_replace('_', ' ', $attempt->status)) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <p class="mt-4 mb-0">
        <a href="/applications/<?= $e->attr($application->applicationId) ?>" class="acad-page-nav__link"><?= $e->html('Back to application') ?></a>
    </p>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
