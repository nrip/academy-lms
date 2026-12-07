<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Domain\Learning;

use Academy\Domain\Exception\ValidationException;
use Academy\Domain\Learning\LearningQuestionAudience;
use PHPUnit\Framework\TestCase;

final class LearningQuestionAudienceTest extends TestCase
{
    public function testNormalizeDefaultsBlankToInstructor(): void
    {
        self::assertSame(LearningQuestionAudience::INSTRUCTOR, LearningQuestionAudience::normalize(null));
        self::assertSame(LearningQuestionAudience::INSTRUCTOR, LearningQuestionAudience::normalize(''));
        self::assertSame(LearningQuestionAudience::CLASSMATES, LearningQuestionAudience::normalize('Classmates'));
    }

    public function testInvalidAudienceRejected(): void
    {
        $this->expectException(ValidationException::class);
        LearningQuestionAudience::normalize('public');
    }

    public function testVisibilityCopyForClassmates(): void
    {
        self::assertSame(
            'Visible to students and instructors in this course.',
            LearningQuestionAudience::visibilityCopy(LearningQuestionAudience::CLASSMATES),
        );
    }
}
