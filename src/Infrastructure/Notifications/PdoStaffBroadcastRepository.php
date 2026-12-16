<?php

declare(strict_types=1);

namespace Academy\Infrastructure\Notifications;

use Academy\Domain\Notifications\StaffBroadcast;
use Academy\Domain\Notifications\StaffBroadcastRepository;
use Academy\Domain\Notifications\TransactionalNotificationEventTypes;
use Academy\Infrastructure\Database\ConnectionFactory;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class PdoStaffBroadcastRepository implements StaffBroadcastRepository
{
    public function __construct(
        private readonly ConnectionFactory $connections,
    ) {
    }

    public function insertWithRecipients(
        int $actorUserId,
        string $audienceType,
        ?int $courseId,
        string $subject,
        string $bodyText,
        array $recipientUserIds,
        DateTimeImmutable $now,
    ): StaffBroadcast {
        $pdo = $this->connections->connection();
        $nowStr = $now->format('Y-m-d H:i:s.u');
        $recipientCount = count($recipientUserIds);

        $stmt = $pdo->prepare(
            'INSERT INTO staff_broadcasts (
                actor_user_id, audience_type, course_id, subject, body_text, recipient_count, created_at
             ) VALUES (
                :actor_user_id, :audience_type, :course_id, :subject, :body_text, :recipient_count, :created_at
             )',
        );
        $stmt->execute([
            'actor_user_id' => $actorUserId,
            'audience_type' => $audienceType,
            'course_id' => $courseId,
            'subject' => $subject,
            'body_text' => $bodyText,
            'recipient_count' => $recipientCount,
            'created_at' => $nowStr,
        ]);
        $broadcastId = (int) $pdo->lastInsertId();

        if ($recipientUserIds !== []) {
            $recipientStmt = $pdo->prepare(
                'INSERT INTO staff_broadcast_recipients (
                    staff_broadcast_id, user_id, idempotency_key, created_at
                 ) VALUES (
                    :staff_broadcast_id, :user_id, :idempotency_key, :created_at
                 )',
            );
            foreach ($recipientUserIds as $userId) {
                $idempotencyKey = TransactionalNotificationEventTypes::STAFF_BROADCAST_SENT
                    . ':' . $broadcastId . ':' . $userId;
                $recipientStmt->execute([
                    'staff_broadcast_id' => $broadcastId,
                    'user_id' => $userId,
                    'idempotency_key' => $idempotencyKey,
                    'created_at' => $nowStr,
                ]);
            }
        }

        return new StaffBroadcast(
            staffBroadcastId: $broadcastId,
            actorUserId: $actorUserId,
            audienceType: $audienceType,
            courseId: $courseId,
            subject: $subject,
            bodyText: $bodyText,
            recipientCount: $recipientCount,
            createdAt: $now,
        );
    }

    public function findById(int $staffBroadcastId): ?StaffBroadcast
    {
        $pdo = $this->connections->connection();
        $stmt = $pdo->prepare(
            'SELECT staff_broadcast_id, actor_user_id, audience_type, course_id, subject, body_text,
                    recipient_count, created_at
             FROM staff_broadcasts
             WHERE staff_broadcast_id = :id
             LIMIT 1',
        );
        $stmt->execute(['id' => $staffBroadcastId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->mapRow($row);
    }

    public function listRecentForActor(int $actorUserId, int $limit = 20): array
    {
        $pdo = $this->connections->connection();
        $stmt = $pdo->prepare(
            'SELECT staff_broadcast_id, actor_user_id, audience_type, course_id, subject, body_text,
                    recipient_count, created_at
             FROM staff_broadcasts
             WHERE actor_user_id = :actor_user_id
             ORDER BY staff_broadcast_id DESC
             LIMIT :limit',
        );
        $stmt->bindValue('actor_user_id', $actorUserId, PDO::PARAM_INT);
        $stmt->bindValue('limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $rows[] = $this->mapRow($row);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapRow(array $row): StaffBroadcast
    {
        return new StaffBroadcast(
            staffBroadcastId: (int) $row['staff_broadcast_id'],
            actorUserId: (int) $row['actor_user_id'],
            audienceType: (string) $row['audience_type'],
            courseId: $row['course_id'] !== null ? (int) $row['course_id'] : null,
            subject: (string) $row['subject'],
            bodyText: (string) $row['body_text'],
            recipientCount: (int) $row['recipient_count'],
            createdAt: new DateTimeImmutable((string) $row['created_at'], new DateTimeZone('UTC')),
        );
    }
}
