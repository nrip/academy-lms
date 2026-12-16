<?php

declare(strict_types=1);

namespace Academy\Domain\Notifications;

use DateTimeImmutable;

interface StaffBroadcastRepository
{
    /**
     * @param list<int> $recipientUserIds
     */
    public function insertWithRecipients(
        int $actorUserId,
        string $audienceType,
        ?int $courseId,
        string $subject,
        string $bodyText,
        array $recipientUserIds,
        DateTimeImmutable $now,
    ): StaffBroadcast;

    public function findById(int $staffBroadcastId): ?StaffBroadcast;

    /**
     * @return list<StaffBroadcast>
     */
    public function listRecentForActor(int $actorUserId, int $limit = 20): array;
}
