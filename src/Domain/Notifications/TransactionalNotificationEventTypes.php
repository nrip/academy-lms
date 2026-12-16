<?php

declare(strict_types=1);

namespace Academy\Domain\Notifications;

/**
 * Domain outbox event types consumed by the transactional notification worker (WP-07).
 * These are existing business events — not new notification-specific outbox types.
 */
final class TransactionalNotificationEventTypes
{
    public const APPLICATION_SUBMITTED = 'application.submitted';
    public const APPLICATION_CORRECTION_REQUESTED = 'application.correction_requested';
    public const APPLICATION_CORRECTIONS_RESUBMITTED = 'application.corrections_resubmitted';
    public const APPLICATION_APPROVED = 'application.approved';
    public const APPLICATION_REJECTED = 'application.rejected';
    public const PAYMENT_FAILED = 'payment.failed';
    public const PAYMENT_RECONCILIATION_REQUIRED = 'payment.reconciliation_required';
    public const PAYMENT_SUCCESSFUL = 'payment.successful';
    public const APPLICATION_ADMITTED = 'application.admitted';
    public const ENROLMENT_CREATED = 'enrolment.created';
    public const CERTIFICATE_ISSUED = 'certificate.issued';
    public const QUESTION_ASKED = 'learning.question.asked';
    public const QUESTION_RESPONDED = 'learning.question.responded';
    public const QUESTION_PEER_REPLIED = 'learning.question.peer_replied';
    public const QUESTION_ACADEMY_REPLIED = 'learning.question.academy_replied';
    public const STAFF_BROADCAST_SENT = 'staff.broadcast.sent';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::APPLICATION_SUBMITTED,
            self::APPLICATION_CORRECTION_REQUESTED,
            self::APPLICATION_CORRECTIONS_RESUBMITTED,
            self::APPLICATION_APPROVED,
            self::APPLICATION_REJECTED,
            self::PAYMENT_FAILED,
            self::PAYMENT_RECONCILIATION_REQUIRED,
            self::PAYMENT_SUCCESSFUL,
            self::APPLICATION_ADMITTED,
            self::ENROLMENT_CREATED,
            self::CERTIFICATE_ISSUED,
            self::QUESTION_ASKED,
            self::QUESTION_RESPONDED,
            self::QUESTION_PEER_REPLIED,
            self::QUESTION_ACADEMY_REPLIED,
            self::STAFF_BROADCAST_SENT,
        ];
    }

    public static function isTransactional(string $eventType): bool
    {
        return in_array($eventType, self::all(), true);
    }

    public static function writesLearnerInbox(string $eventType): bool
    {
        return $eventType !== self::QUESTION_ASKED;
    }

    public static function isQuestionReplyToAsker(string $eventType): bool
    {
        return $eventType === self::QUESTION_RESPONDED
            || $eventType === self::QUESTION_PEER_REPLIED
            || $eventType === self::QUESTION_ACADEMY_REPLIED;
    }
}
