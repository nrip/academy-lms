<?php

declare(strict_types=1);

use Academy\Domain\Courses\BatchAvailability;
use Academy\Domain\Courses\CatalogueCopyHtml;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $title */
/** @var \Academy\Domain\Courses\Course $course */
/** @var \Academy\Domain\Courses\CourseVersion $version */
/** @var list<\Academy\Domain\Courses\EligibilityRule> $eligibilityRules */
/** @var list<\Academy\Domain\Courses\CourseDocumentRequirement> $documentRequirements */
/** @var list<array{batch: \Academy\Domain\Courses\Batch, availability: BatchAvailability}> $batches */
/** @var \Academy\Domain\Security\AuthContext|null $auth */
/** @var string $csrf */

$copyHtml = new CatalogueCopyHtml();
$layout = $version->cataloguePage();
$cataloguePreview = false;

ob_start();
?>
<?php
$crumbs = [
    ['label' => 'Courses', 'href' => '/courses'],
    ['label' => $version->title],
];
require dirname(__DIR__, 2) . '/partials/page_nav.php';
require __DIR__ . '/_detail_body.php';
$content = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layouts/base.php';
