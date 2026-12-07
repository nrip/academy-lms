<?php

declare(strict_types=1);

namespace Academy\Domain\Learning;

use Academy\Domain\Exception\ValidationException;

final class LearningQuestionResponseAuthorRole
{
    public const INSTRUCTOR = 'instructor';
    public const CLASSMATE = 'classmate';

    /** @var list<string> */
    public const ALL = [
        self::INSTRUCTOR,
        self::CLASSMATE,
    ];

    public static function assertValid(string $role): void
    {
        if (!in_array($role, self::ALL, true)) {
            throw new ValidationException('Invalid response author role.');
        }
    }

    public static function label(string $role): string
    {
        return match ($role) {
            self::INSTRUCTOR => 'Instructor',
            self::CLASSMATE => 'Classmate',
            default => $role,
        };
    }
}
