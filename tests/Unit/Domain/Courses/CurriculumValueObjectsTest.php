<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Domain\Courses;

use Academy\Domain\Courses\ContentItemType;
use Academy\Domain\Courses\ModuleReleaseRule;
use Academy\Domain\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class CurriculumValueObjectsTest extends TestCase
{
    public function testMcqAssessmentIsCreatable(): void
    {
        self::assertSame(
            ContentItemType::MCQ_ASSESSMENT,
            ContentItemType::assertCreatable(ContentItemType::MCQ_ASSESSMENT),
        );
    }

    public function testReleaseRuleRejectsUnknown(): void
    {
        $this->expectException(ValidationException::class);
        ModuleReleaseRule::assertValid('date_based');
    }

    public function testDaysAfterStartIsAnAllowedRule(): void
    {
        self::assertSame(
            ModuleReleaseRule::DAYS_AFTER_START,
            ModuleReleaseRule::assertValid(ModuleReleaseRule::DAYS_AFTER_START),
        );
    }

    public function testReleaseDayIsRequiredForTimedRule(): void
    {
        $this->expectException(ValidationException::class);
        ModuleReleaseRule::normalizeReleaseDay(ModuleReleaseRule::DAYS_AFTER_START, '');
    }

    /** @return array<string, array{mixed}> */
    public static function invalidReleaseDays(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-5'],
            'decimal' => ['1.5'],
            'text' => ['abc'],
            'too large' => ['3651'],
            'null' => [null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidReleaseDays')]
    public function testInvalidReleaseDaysAreRejected(mixed $raw): void
    {
        $this->expectException(ValidationException::class);
        ModuleReleaseRule::normalizeReleaseDay(ModuleReleaseRule::DAYS_AFTER_START, $raw);
    }

    public function testReleaseDayIsAcceptedAndIgnoredForOtherRules(): void
    {
        self::assertSame(31, ModuleReleaseRule::normalizeReleaseDay(ModuleReleaseRule::DAYS_AFTER_START, '31'));
        self::assertSame(3650, ModuleReleaseRule::normalizeReleaseDay(ModuleReleaseRule::DAYS_AFTER_START, '3650'));
        self::assertNull(ModuleReleaseRule::normalizeReleaseDay(ModuleReleaseRule::IMMEDIATE, '31'));
        self::assertNull(ModuleReleaseRule::normalizeReleaseDay(ModuleReleaseRule::SEQUENTIAL, 'junk'));
    }

    public function testVideoIsCreatable(): void
    {
        self::assertSame(
            ContentItemType::VIDEO,
            ContentItemType::assertCreatable(ContentItemType::VIDEO),
        );
    }

    public function testTextLessonIsCreatable(): void
    {
        self::assertSame(
            ContentItemType::TEXT_LESSON,
            ContentItemType::assertCreatable(ContentItemType::TEXT_LESSON),
        );
    }
}
