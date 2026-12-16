<?php

declare(strict_types=1);

namespace Academy\Application\Notifications;

use Academy\Domain\Identity\AccountStatus;
use Academy\Domain\Learning\EnrolmentLifecycleStatus;
use Academy\Domain\Notifications\StaffBroadcastAudienceType;
use Academy\Infrastructure\Database\ConnectionFactory;
use PDO;

/**
 * Resolves distinct learner user ids for a staff broadcast audience.
 */
final class StaffBroadcastAudienceResolver
{
    public const MAX_RECIPIENTS = 5000;

    public function __construct(
        private readonly ConnectionFactory $connections,
    ) {
    }

    /**
     * @return list<int>
     */
    public function resolve(string $audienceType, ?int $courseId): array
    {
        StaffBroadcastAudienceType::assertValid($audienceType);
        $pdo = $this->connections->connection();

        if ($audienceType === StaffBroadcastAudienceType::ALL_LEARNERS) {
            $stmt = $pdo->prepare(
                'SELECT user_id
                 FROM users
                 WHERE account_status = :active
                   AND email_verified_at IS NOT NULL
                   AND email_suppressed_at IS NULL
                 ORDER BY user_id ASC
                 LIMIT :limit',
            );
            $stmt->bindValue('active', AccountStatus::ACTIVE);
            $stmt->bindValue('limit', self::MAX_RECIPIENTS + 1, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $stmt = $pdo->prepare(
                'SELECT DISTINCT u.user_id
                 FROM enrolments e
                 INNER JOIN batches b ON b.batch_id = e.batch_id
                 INNER JOIN course_versions cv ON cv.version_id = b.course_version_id
                 INNER JOIN users u ON u.user_id = e.user_id
                 WHERE cv.course_id = :course_id
                   AND e.lifecycle_status IN (:scheduled, :active)
                   AND u.account_status = :account_active
                   AND u.email_verified_at IS NOT NULL
                   AND u.email_suppressed_at IS NULL
                 ORDER BY u.user_id ASC
                 LIMIT :limit',
            );
            $stmt->bindValue('course_id', (int) $courseId, PDO::PARAM_INT);
            $stmt->bindValue('scheduled', EnrolmentLifecycleStatus::SCHEDULED);
            $stmt->bindValue('active', EnrolmentLifecycleStatus::ACTIVE);
            $stmt->bindValue('account_active', AccountStatus::ACTIVE);
            $stmt->bindValue('limit', self::MAX_RECIPIENTS + 1, PDO::PARAM_INT);
            $stmt->execute();
        }

        $ids = [];
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $ids[] = (int) $row['user_id'];
        }

        return $ids;
    }
}
