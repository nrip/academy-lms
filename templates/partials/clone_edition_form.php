<?php

declare(strict_types=1);

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $action */
/** @var string $csrf */
/** @var string $buttonClass */
/** @var string $label */

$buttonClass = $buttonClass ?? 'btn btn-primary';
$label = $label ?? 'Create the next edition';
?>
<form method="post" action="<?= $e->attr($action) ?>" class="d-inline">
    <input type="hidden" name="_csrf" value="<?= $e->attr($csrf) ?>">
    <button class="<?= $e->attr($buttonClass) ?>" type="submit"><?= $e->html($label) ?></button>
</form>
