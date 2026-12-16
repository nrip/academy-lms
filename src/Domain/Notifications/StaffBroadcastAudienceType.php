<?php

declare(strict_types=1);

namespace Academy\Domain\Notifications;

use Academy\Domain\Exception\ValidationException;

final class StaffBroadcastAudienceType
{
    public const ALL_LEARNERS = 'all_learners';
    public const COURSE = 'course';

    /** @var list<string> */
    public const ALL = [
        self::ALL_LEARNERS,
        self::COURSE,
    ];

    public static function assertValid(string $audienceType): void
    {
        if (!in_array($audienceType, self::ALL, true)) {
            throw new ValidationException('Invalid broadcast audience.', [
                'audience_type' => ['Choose all learners or a course.'],
            ]);
        }
    }
}
