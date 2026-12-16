<?php

declare(strict_types=1);

namespace Academy\Application\Notifications;

use Academy\Application\Audit\AuditService;
use Academy\Application\RBAC\AuthorizationService;
use Academy\Application\Security\RateLimiter;
use Academy\Domain\Audit\StaffBroadcastAuditPayload;
use Academy\Domain\Courses\CourseAdminScopePolicy;
use Academy\Domain\Courses\CourseRepository;
use Academy\Domain\Exception\AuthorizationException;
use Academy\Domain\Exception\NotFoundException;
use Academy\Domain\Exception\ServiceUnavailableException;
use Academy\Domain\Exception\ValidationException;
use Academy\Domain\Notifications\StaffBroadcast;
use Academy\Domain\Notifications\StaffBroadcastAudienceType;
use Academy\Domain\Notifications\StaffBroadcastRepository;
use Academy\Domain\Notifications\TransactionalNotificationEventTypes;
use Academy\Domain\Outbox\OutboxWriter;
use Academy\Domain\Security\AuthContext;
use Academy\Infrastructure\Database\TransactionManager;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class StaffBroadcastSendService
{
    private const SUBJECT_MAX = 200;
    private const BODY_MAX = 5000;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly NotificationCapability $notifications,
        private readonly RateLimiter $rateLimiter,
        private readonly CourseAdminScopePolicy $scopePolicy,
        private readonly CourseRepository $courses,
        private readonly StaffBroadcastAudienceResolver $audience,
        private readonly StaffBroadcastRepository $broadcasts,
        private readonly OutboxWriter $outbox,
        private readonly AuditService $audit,
        private readonly TransactionManager $transactions,
    ) {
    }

    public function send(
        AuthContext $auth,
        string $audienceType,
        ?int $courseId,
        string $subject,
        string $bodyText,
        string $clientIp,
    ): StaffBroadcast {
        $this->authorization->require($auth, 'notification.broadcast.send');
        if (!$this->notifications->canSendEmail()) {
            throw new ServiceUnavailableException('Email delivery is temporarily unavailable.');
        }

        $actorUserId = (int) $auth->userId;
        $this->rateLimiter->hit('notification.broadcast.send', [
            ['type' => 'user_id', 'value' => (string) $actorUserId],
            ['type' => 'ip', 'value' => $clientIp],
        ]);

        $audienceType = trim($audienceType);
        StaffBroadcastAudienceType::assertValid($audienceType);
        $subject = trim($subject);
        $bodyText = trim(str_replace(["\r\n", "\r"], "\n", $bodyText));
        $this->assertCopy($subject, $bodyText);

        if ($audienceType === StaffBroadcastAudienceType::ALL_LEARNERS) {
            $this->authorization->require($auth, 'notification.broadcast.send_all');
            $courseId = null;
        } else {
            if ($courseId === null || $courseId <= 0) {
                throw new ValidationException('Course is required.', [
                    'course_id' => ['Select a course.'],
                ]);
            }
            $course = $this->courses->findById($courseId);
            if ($course === null) {
                throw new NotFoundException('Course not found.');
            }
            if (!$this->authorization->check($auth, 'notification.broadcast.send_all')) {
                $at = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                if (!$this->scopePolicy->isCourseInScope($actorUserId, $courseId, $at)) {
                    throw new AuthorizationException('Course is outside your assignment scope.');
                }
            }
        }

        $recipientIds = $this->audience->resolve($audienceType, $courseId);
        if ($recipientIds === []) {
            throw new ValidationException('No eligible learners for this audience.', [
                'audience_type' => ['No active verified learners match this audience.'],
            ]);
        }
        if (count($recipientIds) > StaffBroadcastAudienceResolver::MAX_RECIPIENTS) {
            throw new ValidationException('Audience is too large for one send.', [
                'audience_type' => ['Reduce the audience or split the message (max '
                    . StaffBroadcastAudienceResolver::MAX_RECIPIENTS . ' recipients).'],
            ]);
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return $this->transactions->run(function (PDO $pdo) use (
            $actorUserId,
            $audienceType,
            $courseId,
            $subject,
            $bodyText,
            $recipientIds,
            $now,
        ): StaffBroadcast {
            unset($pdo);
            $broadcast = $this->broadcasts->insertWithRecipients(
                $actorUserId,
                $audienceType,
                $courseId,
                $subject,
                $bodyText,
                $recipientIds,
                $now,
            );

            foreach ($recipientIds as $userId) {
                $idempotencyKey = TransactionalNotificationEventTypes::STAFF_BROADCAST_SENT
                    . ':' . $broadcast->staffBroadcastId . ':' . $userId;
                $this->outbox->enqueue(
                    TransactionalNotificationEventTypes::STAFF_BROADCAST_SENT,
                    'staff_broadcast',
                    (string) $broadcast->staffBroadcastId,
                    [
                        'staff_broadcast_id' => $broadcast->staffBroadcastId,
                        'recipient_user_id' => $userId,
                    ],
                    $idempotencyKey,
                );
            }

            $this->audit->record(
                new StaffBroadcastAuditPayload(
                    action: 'notification.staff_broadcast_sent',
                    entityType: 'staff_broadcast',
                    entityId: (string) $broadcast->staffBroadcastId,
                    next: [
                        'broadcast_id' => $broadcast->staffBroadcastId,
                        'actor_user_id' => $actorUserId,
                        'audience_type' => $audienceType,
                        'course_id' => $courseId,
                        'recipient_count' => $broadcast->recipientCount,
                        'subject_length' => mb_strlen($subject),
                        'body_length' => mb_strlen($bodyText),
                    ],
                ),
                actorType: 'user',
                actorUserId: $actorUserId,
                source: 'admin',
                occurredAt: $now,
            );

            return $broadcast;
        });
    }

    private function assertCopy(string $subject, string $bodyText): void
    {
        $errors = [];
        if ($subject === '') {
            $errors['subject'] = ['Subject is required.'];
        } elseif (mb_strlen($subject) > self::SUBJECT_MAX) {
            $errors['subject'] = ['Subject must be ' . self::SUBJECT_MAX . ' characters or fewer.'];
        }
        if ($bodyText === '') {
            $errors['body'] = ['Message body is required.'];
        } elseif (mb_strlen($bodyText) > self::BODY_MAX) {
            $errors['body'] = ['Message body must be ' . self::BODY_MAX . ' characters or fewer.'];
        }
        if ($errors !== []) {
            throw new ValidationException('Invalid broadcast message.', $errors);
        }
    }
}
