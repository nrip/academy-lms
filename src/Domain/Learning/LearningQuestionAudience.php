<?php

declare(strict_types=1);

namespace Academy\Domain\Learning;

use Academy\Domain\Exception\ValidationException;

/**
 * Who can see / is expected to answer a lesson question (LX-QA-5).
 */
final class LearningQuestionAudience
{
    public const INSTRUCTOR = 'instructor';
    public const CLASSMATES = 'classmates';
    public const ACADEMY = 'academy';

    /** @var list<string> */
    public const ALL = [
        self::INSTRUCTOR,
        self::CLASSMATES,
        self::ACADEMY,
    ];

    public static function assertValid(string $audience): void
    {
        if (!in_array($audience, self::ALL, true)) {
            throw new ValidationException('Choose who should see this question.');
        }
    }

    public static function normalize(?string $audience): string
    {
        $value = $audience === null ? self::INSTRUCTOR : strtolower(trim($audience));
        if ($value === '') {
            $value = self::INSTRUCTOR;
        }
        self::assertValid($value);

        return $value;
    }

    public static function visibilityCopy(string $audience): string
    {
        return match ($audience) {
            self::INSTRUCTOR => 'Visible to you and the assigned course instructor(s).',
            self::CLASSMATES => 'Visible to students and instructors in this course.',
            self::ACADEMY => 'Visible to you and designated academy staff.',
            default => 'Visible to the selected audience.',
        };
    }

    public static function label(string $audience): string
    {
        return match ($audience) {
            self::INSTRUCTOR => 'Ask the instructor',
            self::CLASSMATES => 'Ask classmates',
            self::ACADEMY => 'Ask the academy',
            default => $audience,
        };
    }
}
