<?php

declare(strict_types=1);

/**
 * Compact page navigation / breadcrumb trail.
 *
 * @var \Academy\Infrastructure\View\Escaper $e
 * @var list<array{label: string, href?: string}> $crumbs
 */
$crumbs = $crumbs ?? [];
?>
<?php if ($crumbs !== []): ?>
<nav class="acad-page-nav" aria-label="<?= $e->attr('Page') ?>">
    <ol class="acad-page-nav__list">
        <?php foreach ($crumbs as $index => $crumb): ?>
            <?php
            $label = (string) ($crumb['label'] ?? '');
            $href = isset($crumb['href']) ? trim((string) $crumb['href']) : '';
            $isLast = $index === array_key_last($crumbs);
            ?>
            <li class="acad-page-nav__item">
                <?php if ($href !== '' && !$isLast): ?>
                    <a class="acad-page-nav__link" href="<?= $e->attr($href) ?>"><?= $e->html($label) ?></a>
                <?php else: ?>
                    <span class="acad-page-nav__current"<?= $isLast ? ' aria-current="page"' : '' ?>>
                        <?= $e->html($label) ?>
                    </span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
<?php endif; ?>
