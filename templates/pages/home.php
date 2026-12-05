<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var list<array{course: \Academy\Domain\Courses\Course, version: \Academy\Domain\Courses\CourseVersion, nextBatchName: ?string}> $courses */
/** @var \Academy\Application\Branding\AcademyBranding $branding */

ob_start();
?>
<div class="acad-home">
    <section class="acad-home-hero mb-5">
        <div class="acad-home-hero__copy">
            <p class="acad-eyebrow mb-3"><?= $e->html('Continuing medical education') ?></p>
            <h1 class="acad-home-hero__title"><?= $e->html($branding->name) ?></h1>
            <p class="acad-home-hero__lead mb-2">
                <?= $e->html('Certificate programmes in obesity and metabolic health for doctors, nurses, and allied professionals.') ?>
            </p>
            <p class="acad-home-hero__support mb-4">
                <?= $e->html('Clear admission, structured learning, and verifiable certificates — in one portal.') ?>
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-primary btn-lg" href="/courses"><?= $e->html('Browse courses') ?></a>
                <?php
                $homeAuthenticated = false;
                foreach (($navItems ?? []) as $navItem) {
                    if (($navItem['method'] ?? 'get') === 'post' || ($navItem['label'] ?? '') === 'Logout') {
                        $homeAuthenticated = true;
                        break;
                    }
                }
                ?>
                <?php if (!$homeAuthenticated): ?>
                    <a class="btn btn-outline-primary btn-lg" href="/login"><?= $e->html('Sign in') ?></a>
                <?php endif; ?>
                <?php if ($branding->supportEmail !== ''): ?>
                    <a class="btn btn-outline-secondary btn-lg" href="mailto:<?= $e->attr($branding->supportEmail) ?>">
                        <?= $e->html('Contact support') ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <div class="acad-home-hero__media">
            <div
                id="acad-home-hero-carousel"
                class="carousel slide acad-home-hero__carousel"
                data-bs-ride="carousel"
                data-bs-interval="6500"
                aria-roledescription="carousel"
                aria-label="<?= $e->attr('Academy highlights') ?>"
            >
                <div class="carousel-indicators">
                    <button type="button" data-bs-target="#acad-home-hero-carousel" data-bs-slide-to="0" class="active" aria-current="true" aria-label="<?= $e->attr('Slide 1') ?>"></button>
                    <button type="button" data-bs-target="#acad-home-hero-carousel" data-bs-slide-to="1" aria-label="<?= $e->attr('Slide 2') ?>"></button>
                </div>
                <div class="carousel-inner">
                    <div class="carousel-item active">
                        <img
                            class="acad-home-hero__img d-block w-100"
                            src="/assets/brand/home-hero-1.jpg"
                            alt=""
                            width="1024"
                            height="537"
                            decoding="async"
                            fetchpriority="high"
                        >
                    </div>
                    <div class="carousel-item">
                        <img
                            class="acad-home-hero__img d-block w-100"
                            src="/assets/brand/home-hero-2.jpg"
                            alt=""
                            width="1280"
                            height="720"
                            decoding="async"
                        >
                    </div>
                </div>
                <button class="carousel-control-prev" type="button" data-bs-target="#acad-home-hero-carousel" data-bs-slide="prev">
                    <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                    <span class="visually-hidden"><?= $e->html('Previous') ?></span>
                </button>
                <button class="carousel-control-next" type="button" data-bs-target="#acad-home-hero-carousel" data-bs-slide="next">
                    <span class="carousel-control-next-icon" aria-hidden="true"></span>
                    <span class="visually-hidden"><?= $e->html('Next') ?></span>
                </button>
            </div>
        </div>
    </section>

    <section class="mb-5" aria-labelledby="featured-heading">
        <div class="d-flex justify-content-between align-items-end mb-3 flex-wrap gap-2">
            <h2 id="featured-heading" class="h4 mb-0"><?= $e->html('Featured courses') ?></h2>
            <?php if (count($courses) > 1): ?>
                <a class="btn btn-outline-primary btn-sm" href="/courses"><?= $e->html('Browse all courses') ?></a>
            <?php endif; ?>
        </div>
        <?php if ($courses === []): ?>
            <p class="text-muted"><?= $e->html('Courses will appear here once they are published.') ?></p>
        <?php else: ?>
            <div class="row g-3 g-lg-4">
                <?php foreach ($courses as $entry): ?>
                    <div class="col-md-6">
                        <?php
                        $course = $entry['course'];
                        $version = $entry['version'];
                        $nextBatchName = $entry['nextBatchName'];
                        require __DIR__ . '/courses/_card.php';
                        ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="mb-5" aria-labelledby="why-heading">
        <h2 id="why-heading" class="h4 mb-3"><?= $e->html('Why ' . $branding->name) ?></h2>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="acad-panel h-100 mb-0">
                    <h3 class="h6"><?= $e->html('Certificate programmes') ?></h3>
                    <p class="mb-0 text-muted"><?= $e->html('Structured courses with a clear path from application to completion.') ?></p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="acad-panel h-100 mb-0">
                    <h3 class="h6"><?= $e->html('Verifiable certificates') ?></h3>
                    <p class="mb-0 text-muted"><?= $e->html('A third party can confirm a certificate with its number. Contact details are not shown.') ?></p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="acad-panel h-100 mb-0">
                    <h3 class="h6"><?= $e->html('For clinicians') ?></h3>
                    <p class="mb-0 text-muted"><?= $e->html('Built for doctors, nurses, and allied professionals.') ?></p>
                </div>
            </div>
        </div>
    </section>

    <section class="acad-panel" aria-labelledby="certificates-heading">
        <h2 id="certificates-heading" class="h4"><?= $e->html('Certificates') ?></h2>
        <p class="mb-0">
            <?= $e->html('Programmes can award a certificate of participation or a certificate of completion. Each certificate has a number that can be verified.') ?>
        </p>
    </section>
</div>
<?php
$content = (string) ob_get_clean();
require dirname(__DIR__) . '/layouts/base.php';
