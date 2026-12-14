<?php

declare(strict_types=1);

/**
 * Guided course-creation chrome over existing admin routes.
 *
 * @var \Academy\Infrastructure\View\Escaper $e
 * @var string $versionBase absolute path prefix /admin/courses/{id}/versions/{vid}
 * @var int $currentStep 1..5
 * @var array<int, bool>|null $stepDone optional completion ticks keyed by step number
 */

$stepDone = $stepDone ?? [];
$steps = [
    1 => ['label' => 'Details & fee', 'href' => $versionBase],
    2 => ['label' => 'Catalogue page', 'href' => $versionBase . '/catalogue'],
    3 => ['label' => 'Chapters & lessons', 'href' => $versionBase . '/curriculum'],
    4 => ['label' => 'Eligibility', 'href' => $versionBase . '/admission'],
    5 => ['label' => 'Review & publish', 'href' => $versionBase . '#publish'],
];
?>
<nav class="acad-author-steps mb-3" aria-label="Course setup">
    <?php foreach ($steps as $number => $step): ?>
        <?php
        $classes = 'acad-author-steps__item';
        if ($number === $currentStep) {
            $classes .= ' acad-author-steps__item--current';
        }
        if (($stepDone[$number] ?? false) === true) {
            $classes .= ' acad-author-steps__item--done';
        }
        ?>
        <?php if ($number === $currentStep): ?>
            <span class="<?= $e->attr($classes) ?>" aria-current="step">
                <?= $e->html((string) $number . '. ' . $step['label']) ?>
            </span>
        <?php else: ?>
            <a class="<?= $e->attr($classes) ?>" href="<?= $e->attr($step['href']) ?>">
                <?= $e->html((string) $number . '. ' . $step['label']) ?>
            </a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
