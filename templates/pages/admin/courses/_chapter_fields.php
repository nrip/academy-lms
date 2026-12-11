<?php

declare(strict_types=1);

use Academy\Domain\Courses\ModuleReleaseRule;

/** @var \Academy\Infrastructure\View\Escaper $e */
/** @var string $idSuffix */
/** @var ?\Academy\Domain\Courses\Module $chapter */

$chapter = $chapter ?? null;
$rule = $chapter?->releaseRule ?? ModuleReleaseRule::IMMEDIATE;
$day = $chapter?->releaseDay;
$mandatory = $chapter === null ? true : $chapter->mandatoryFlag;
?>
<div class="col-md-8">
    <label class="form-label" for="ch_title_<?= $e->attr($idSuffix) ?>"><?= $e->html('Chapter title') ?></label>
    <input class="form-control" id="ch_title_<?= $e->attr($idSuffix) ?>" name="title" required maxlength="255"
           placeholder="e.g. Introduction to Metabolic Health"
           value="<?= $e->attr($chapter?->title ?? '') ?>">
</div>
<div class="col-md-4 d-flex align-items-end">
    <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" value="1" id="ch_mand_<?= $e->attr($idSuffix) ?>"
               name="mandatory_flag"<?= $mandatory ? ' checked' : '' ?>>
        <label class="form-check-label" for="ch_mand_<?= $e->attr($idSuffix) ?>"><?= $e->html('Learners must complete this chapter') ?></label>
    </div>
</div>
<div class="col-12">
    <label class="form-label" for="ch_desc_<?= $e->attr($idSuffix) ?>"><?= $e->html('Short description (optional)') ?></label>
    <textarea class="form-control" id="ch_desc_<?= $e->attr($idSuffix) ?>" name="description" rows="2"><?= $e->html($chapter?->description ?? '') ?></textarea>
</div>
<div class="col-md-6">
    <label class="form-label" for="ch_rule_<?= $e->attr($idSuffix) ?>"><?= $e->html('When does it open?') ?></label>
    <select class="form-select" id="ch_rule_<?= $e->attr($idSuffix) ?>" name="release_rule" data-acad-release-rule>
        <option value="immediate"<?= $rule === 'immediate' ? ' selected' : '' ?>><?= $e->html('As soon as the course opens') ?></option>
        <option value="sequential"<?= $rule === 'sequential' ? ' selected' : '' ?>><?= $e->html('After the previous chapter is finished') ?></option>
        <option value="days_after_start"<?= $rule === 'days_after_start' ? ' selected' : '' ?>><?= $e->html('On a set day of the course') ?></option>
    </select>
</div>
<div class="col-md-6" data-acad-release-day<?= $rule === 'days_after_start' ? '' : ' hidden' ?>>
    <label class="form-label" for="ch_day_<?= $e->attr($idSuffix) ?>"><?= $e->html('Course day') ?></label>
    <input class="form-control" id="ch_day_<?= $e->attr($idSuffix) ?>" name="release_day" type="number"
           min="1" max="<?= $e->attr((string) ModuleReleaseRule::MAX_RELEASE_DAY) ?>" step="1"
           placeholder="e.g. 31" value="<?= $e->attr($day === null ? '' : (string) $day) ?>">
    <div class="form-text"><?= $e->html('Day 1 is the day the learner starts, so day 31 opens 30 days later.') ?></div>
</div>
