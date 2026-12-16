<?php

declare(strict_types=1);

namespace Academy\Domain\Notifications;

use DateTimeImmutable;

final class StaffBroadcast
{
    public function __construct(
        public readonly int $staffBroadcastId,
        public readonly int $actorUserId,
        public readonly string $audienceType,
        public readonly ?int $courseId,
        public readonly string $subject,
        public readonly string $bodyText,
        public readonly int $recipientCount,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}
