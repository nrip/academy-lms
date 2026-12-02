<?php

declare(strict_types=1);

namespace Academy\Domain\Learning;

use Academy\Domain\Courses\ContentItem;
use Academy\Domain\Courses\Module;
use Academy\Domain\Courses\ModuleReleaseRule;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Module/content release for the player.
 *
 * - immediate: always open.
 * - sequential: open once every earlier chapter's mandatory lessons are complete.
 * - days_after_start: open on course day N, where day 1 is the calendar day the
 *   learner's access started (enrolment activation). Purely time-based; progress
 *   does not open it early and does not hold it back once the day arrives.
 *
 * Within an open chapter, mandatory lessons must still be completed in order.
 */
final class ModuleReleasePolicy
{
    private readonly DateTimeZone $releaseZone;

    /**
     * @param ?DateTimeZone $releaseZone calendar the "course day" is counted in (the academy's timezone);
     *                                   defaults to UTC
     */
    public function __construct(?DateTimeZone $releaseZone = null)
    {
        $this->releaseZone = $releaseZone ?? new DateTimeZone('UTC');
    }

    /**
     * Moment a days_after_start chapter opens, or null for any other rule.
     * Returns null as well when the access start is unknown (callers treat that as locked).
     */
    public function unlockAt(Module $module, ?DateTimeImmutable $accessStartedAt): ?DateTimeImmutable
    {
        if ($module->releaseRule !== ModuleReleaseRule::DAYS_AFTER_START
            || $module->releaseDay === null
            || $accessStartedAt === null
        ) {
            return null;
        }

        $startOfDayOne = $accessStartedAt->setTimezone($this->releaseZone)->setTime(0, 0, 0);

        return $startOfDayOne->modify('+' . (string) ($module->releaseDay - 1) . ' days');
    }

    /**
     * @param list<Module> $modulesOrdered
     * @param list<ContentItem> $itemsOrdered version order (module sequence, content sequence)
     * @param array<int, ContentProgress|null> $progressByContentId
     * @param ?DateTimeImmutable $accessStartedAt enrolment activation time; required for timed chapters
     * @param ?DateTimeImmutable $now defaults to the current time (injectable for tests)
     */
    public function isModuleUnlocked(
        Module $module,
        array $modulesOrdered,
        array $itemsOrdered,
        array $progressByContentId,
        ?DateTimeImmutable $accessStartedAt = null,
        ?DateTimeImmutable $now = null,
    ): bool {
        if ($module->releaseRule === ModuleReleaseRule::IMMEDIATE) {
            return true;
        }

        if ($module->releaseRule === ModuleReleaseRule::DAYS_AFTER_START) {
            $opensAt = $this->unlockAt($module, $accessStartedAt);
            if ($opensAt === null) {
                // Fail closed: no start date or day number means we cannot prove the chapter is open.
                return false;
            }
            $current = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));

            return $current >= $opensAt;
        }

        $priorModules = [];
        foreach ($modulesOrdered as $candidate) {
            if ($candidate->moduleId === $module->moduleId) {
                break;
            }
            $priorModules[] = $candidate;
        }

        foreach ($priorModules as $prior) {
            if (!$this->isModuleComplete($prior, $itemsOrdered, $progressByContentId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<Module> $modulesOrdered
     * @param list<ContentItem> $itemsOrdered
     * @param array<int, ContentProgress|null> $progressByContentId
     */
    public function isContentAccessible(
        ContentItem $target,
        array $modulesOrdered,
        array $itemsOrdered,
        array $progressByContentId,
        ?DateTimeImmutable $accessStartedAt = null,
        ?DateTimeImmutable $now = null,
    ): bool {
        $module = null;
        foreach ($modulesOrdered as $candidate) {
            if ($candidate->moduleId === $target->moduleId) {
                $module = $candidate;
                break;
            }
        }
        if ($module === null) {
            return false;
        }

        if (!$this->isModuleUnlocked($module, $modulesOrdered, $itemsOrdered, $progressByContentId, $accessStartedAt, $now)) {
            return false;
        }

        foreach ($itemsOrdered as $item) {
            if ($item->contentId === $target->contentId) {
                return true;
            }
            if ($item->moduleId !== $target->moduleId) {
                continue;
            }
            if ($item->mandatoryFlag && !$this->isCompleted($item->contentId, $progressByContentId)) {
                return false;
            }
        }

        return false;
    }

    /**
     * @param list<ContentItem> $itemsOrdered
     * @param array<int, ContentProgress|null> $progressByContentId
     */
    public function isModuleComplete(
        Module $module,
        array $itemsOrdered,
        array $progressByContentId,
    ): bool {
        $mandatory = array_values(array_filter(
            $itemsOrdered,
            static fn (ContentItem $item): bool => $item->moduleId === $module->moduleId && $item->mandatoryFlag,
        ));
        if ($mandatory === []) {
            return true;
        }

        foreach ($mandatory as $item) {
            if (!$this->isCompleted($item->contentId, $progressByContentId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, ContentProgress|null> $progressByContentId
     */
    private function isCompleted(int $contentId, array $progressByContentId): bool
    {
        $progress = $progressByContentId[$contentId] ?? null;

        return $progress !== null && $progress->isCompleted();
    }
}
