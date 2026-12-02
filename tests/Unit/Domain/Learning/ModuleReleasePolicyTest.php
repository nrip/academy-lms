<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Domain\Learning;

use Academy\Domain\Courses\ContentCompletionRule;
use Academy\Domain\Courses\ContentItem;
use Academy\Domain\Courses\ContentItemType;
use Academy\Domain\Courses\Module;
use Academy\Domain\Courses\ModuleReleaseRule;
use Academy\Domain\Learning\ContentProgress;
use Academy\Domain\Learning\ContentProgressCompletionStatus;
use Academy\Domain\Learning\ModuleReleasePolicy;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class ModuleReleasePolicyTest extends TestCase
{
    public function testImmediateModuleItemsRequirePriorMandatoryCompletion(): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $module = new Module(1, 10, 1, 'M1', 'd', true, ModuleReleaseRule::IMMEDIATE, null, $now, $now);
        $item1 = new ContentItem(1, 1, 1, ContentItemType::TEXT_LESSON, 'A', 'body', null, null, null, null, true, ContentCompletionRule::MARK_COMPLETE, $now, $now);
        $item2 = new ContentItem(2, 1, 2, ContentItemType::TEXT_LESSON, 'B', 'body', null, null, null, null, true, ContentCompletionRule::MARK_COMPLETE, $now, $now);
        $policy = new ModuleReleasePolicy();

        self::assertTrue($policy->isContentAccessible($item1, [$module], [$item1, $item2], []));
        self::assertFalse($policy->isContentAccessible($item2, [$module], [$item1, $item2], []));

        $progress = new ContentProgress(
            1,
            5,
            1,
            ContentProgressCompletionStatus::COMPLETED,
            null,
            null,
            $now,
            $now,
            $now,
            false,
            'learner',
            1,
            $now,
            $now,
        );
        self::assertTrue($policy->isContentAccessible($item2, [$module], [$item1, $item2], [1 => $progress]));
    }

    public function testSequentialModuleLockedUntilPriorModuleComplete(): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $m1 = new Module(1, 10, 1, 'M1', 'd', true, ModuleReleaseRule::IMMEDIATE, null, $now, $now);
        $m2 = new Module(2, 10, 2, 'M2', 'd', true, ModuleReleaseRule::SEQUENTIAL, 1, $now, $now);
        $i1 = new ContentItem(1, 1, 1, ContentItemType::TEXT_LESSON, 'A', 'body', null, null, null, null, true, ContentCompletionRule::MARK_COMPLETE, $now, $now);
        $i2 = new ContentItem(2, 2, 1, ContentItemType::TEXT_LESSON, 'B', 'body', null, null, null, null, true, ContentCompletionRule::MARK_COMPLETE, $now, $now);
        $policy = new ModuleReleasePolicy();

        self::assertFalse($policy->isModuleUnlocked($m2, [$m1, $m2], [$i1, $i2], []));
        $progress = new ContentProgress(
            1,
            5,
            1,
            ContentProgressCompletionStatus::COMPLETED,
            null,
            null,
            $now,
            $now,
            $now,
            false,
            'learner',
            1,
            $now,
            $now,
        );
        self::assertTrue($policy->isModuleUnlocked($m2, [$m1, $m2], [$i1, $i2], [1 => $progress]));
        self::assertTrue($policy->isContentAccessible($i2, [$m1, $m2], [$i1, $i2], [1 => $progress]));
    }

    public function testTimedModuleOpensOnConfiguredCourseDayRegardlessOfProgress(): void
    {
        $utc = new DateTimeZone('UTC');
        $created = new DateTimeImmutable('2026-01-01', $utc);
        $m1 = new Module(1, 10, 1, 'M1', 'd', true, ModuleReleaseRule::IMMEDIATE, null, $created, $created);
        $m2 = new Module(2, 10, 2, 'M2', 'd', true, ModuleReleaseRule::DAYS_AFTER_START, null, $created, $created, 31);
        $i1 = $this->item(1, 1);
        $i2 = $this->item(2, 2);
        $policy = new ModuleReleasePolicy();
        $started = new DateTimeImmutable('2026-03-01 15:30:00', $utc);

        // Day 31 begins 30 calendar days after the start day (2026-03-31 00:00 in the release zone).
        $dayBefore = new DateTimeImmutable('2026-03-30 23:59:59', $utc);
        $dayOf = new DateTimeImmutable('2026-03-31 00:00:00', $utc);

        // Chapter 1 never completed: a timed chapter does not wait on progress.
        self::assertFalse($policy->isModuleUnlocked($m2, [$m1, $m2], [$i1, $i2], [], $started, $dayBefore));
        self::assertFalse($policy->isContentAccessible($i2, [$m1, $m2], [$i1, $i2], [], $started, $dayBefore));
        self::assertTrue($policy->isModuleUnlocked($m2, [$m1, $m2], [$i1, $i2], [], $started, $dayOf));
        self::assertTrue($policy->isContentAccessible($i2, [$m1, $m2], [$i1, $i2], [], $started, $dayOf));
    }

    public function testDayOneIsOpenImmediatelyOnTheStartDay(): void
    {
        $utc = new DateTimeZone('UTC');
        $created = new DateTimeImmutable('2026-01-01', $utc);
        $m1 = new Module(1, 10, 1, 'M1', 'd', true, ModuleReleaseRule::DAYS_AFTER_START, null, $created, $created, 1);
        $policy = new ModuleReleasePolicy();
        $started = new DateTimeImmutable('2026-03-01 15:30:00', $utc);

        self::assertTrue($policy->isModuleUnlocked($m1, [$m1], [], [], $started, $started));
    }

    public function testTimedModuleFailsClosedWithoutAccessStart(): void
    {
        $utc = new DateTimeZone('UTC');
        $created = new DateTimeImmutable('2026-01-01', $utc);
        $m1 = new Module(1, 10, 1, 'M1', 'd', true, ModuleReleaseRule::DAYS_AFTER_START, null, $created, $created, 1);
        $policy = new ModuleReleasePolicy();

        self::assertFalse($policy->isModuleUnlocked($m1, [$m1], [], [], null, new DateTimeImmutable('2030-01-01', $utc)));
        self::assertNull($policy->unlockAt($m1, null));
    }

    public function testCourseDayBoundaryFollowsConfiguredTimezone(): void
    {
        $utc = new DateTimeZone('UTC');
        $created = new DateTimeImmutable('2026-01-01', $utc);
        $m2 = new Module(2, 10, 2, 'M2', 'd', true, ModuleReleaseRule::DAYS_AFTER_START, null, $created, $created, 2);
        $policy = new ModuleReleasePolicy(new DateTimeZone('Asia/Kolkata'));

        // 2026-03-01 20:00 UTC is already 2026-03-02 01:30 in IST, so day 1 is 2 March and day 2 opens 3 March 00:00 IST.
        $started = new DateTimeImmutable('2026-03-01 20:00:00', $utc);
        $opensAt = $policy->unlockAt($m2, $started);

        self::assertNotNull($opensAt);
        self::assertSame('2026-03-03 00:00:00', $opensAt->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('Y-m-d H:i:s'));
        self::assertSame('2026-03-02 18:30:00', $opensAt->setTimezone($utc)->format('Y-m-d H:i:s'));
    }

    public function testUnlockAtIsNullForNonTimedRules(): void
    {
        $utc = new DateTimeZone('UTC');
        $created = new DateTimeImmutable('2026-01-01', $utc);
        $m = new Module(1, 10, 1, 'M1', 'd', true, ModuleReleaseRule::SEQUENTIAL, null, $created, $created);

        self::assertNull((new ModuleReleasePolicy())->unlockAt($m, $created));
    }

    private function item(int $contentId, int $moduleId): ContentItem
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return new ContentItem($contentId, $moduleId, 1, ContentItemType::TEXT_LESSON, 'T' . $contentId, 'body', null, null, null, null, true, ContentCompletionRule::MARK_COMPLETE, $now, $now);
    }
}
