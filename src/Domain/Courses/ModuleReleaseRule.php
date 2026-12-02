<?php

declare(strict_types=1);

namespace Academy\Domain\Courses;

use Academy\Domain\Exception\ValidationException;

/**
 * SRS REQ-MOD-3 release rules supported by the player today.
 *
 * DAYS_AFTER_START opens the chapter on a fixed day of the learner's own course
 * (day 1 = the day their access starts), independent of progress.
 */
final class ModuleReleaseRule
{
    public const IMMEDIATE = 'immediate';
    public const SEQUENTIAL = 'sequential';
    public const DAYS_AFTER_START = 'days_after_start';

    /** Upper bound on the day number (about ten years); also enforced by a DB CHECK. */
    public const MAX_RELEASE_DAY = 3650;

    /** @return list<string> */
    public static function allowed(): array
    {
        return [self::IMMEDIATE, self::SEQUENTIAL, self::DAYS_AFTER_START];
    }

    public static function assertValid(string $rule): string
    {
        if (!in_array($rule, self::allowed(), true)) {
            throw new ValidationException('Release rule must be immediate, sequential or days after start.');
        }

        return $rule;
    }

    /** Plain-language description for admin screens. */
    public static function describe(string $rule, ?int $releaseDay): string
    {
        return match ($rule) {
            self::SEQUENTIAL => 'Opens after the previous chapter is finished',
            self::DAYS_AFTER_START => $releaseDay === null
                ? 'Opens on a scheduled course day'
                : 'Opens on day ' . (string) $releaseDay . ' of the learner\'s course',
            default => 'Open when the course opens',
        };
    }

    /**
     * Validates the "day N" value that accompanies a release rule.
     * Returns null for rules that do not use a day number.
     */
    public static function normalizeReleaseDay(string $rule, mixed $raw): ?int
    {
        if ($rule !== self::DAYS_AFTER_START) {
            return null;
        }
        $text = is_scalar($raw) ? trim((string) $raw) : '';
        if ($text === '' || !ctype_digit($text)) {
            throw new ValidationException('Enter the course day on which this chapter opens (a whole number, 1 or more).');
        }
        $day = (int) $text;
        if ($day < 1 || $day > self::MAX_RELEASE_DAY) {
            throw new ValidationException(
                'The release day must be between 1 and ' . (string) self::MAX_RELEASE_DAY . '.',
            );
        }

        return $day;
    }
}
