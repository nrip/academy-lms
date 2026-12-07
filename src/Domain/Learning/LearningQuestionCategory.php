<?php

declare(strict_types=1);

namespace Academy\Domain\Learning;

use Academy\Domain\Exception\ValidationException;

/**
 * Display tags for Ask the academy questions (LX-QA-7). Not SupportTicket taxonomy.
 */
final class LearningQuestionCategory
{
    public const ENROLMENT = 'enrolment';
    public const SCHEDULE = 'schedule';
    public const CERTIFICATE = 'certificate';
    public const PAYMENT = 'payment';

    /** @var list<string> */
    public const ALL = [
        self::ENROLMENT,
        self::SCHEDULE,
        self::CERTIFICATE,
        self::PAYMENT,
    ];

    public static function normalizeForAudience(string $audience, ?string $category): ?string
    {
        $value = $category === null ? '' : strtolower(trim($category));
        if ($audience !== LearningQuestionAudience::ACADEMY) {
            return null;
        }
        if ($value === '' || !in_array($value, self::ALL, true)) {
            throw new ValidationException('Choose a topic for your academy question.');
        }

        return $value;
    }

    public static function label(string $category): string
    {
        return match ($category) {
            self::ENROLMENT => 'Enrolment',
            self::SCHEDULE => 'Schedule',
            self::CERTIFICATE => 'Certificate',
            self::PAYMENT => 'Payment',
            default => $category,
        };
    }
}
