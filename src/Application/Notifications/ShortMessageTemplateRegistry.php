<?php

declare(strict_types=1);

namespace Academy\Application\Notifications;

use Academy\Domain\Notifications\TransactionalNotificationEventTypes;

/**
 * Code-owned SMS / WhatsApp templates. Only events listed here are sent outside email;
 * widening the list is a product decision (see DECISION_LOG DEC-NOTIF-MULTI-1).
 *
 * WhatsApp template names and bodies must be created and approved in Meta Business Manager
 * exactly as documented in docs/technical/NOTIFICATION_CHANNELS.md. SMS wording must be
 * registered with the chosen provider (India DLT) before production use.
 */
final class ShortMessageTemplateRegistry
{
    /** @var array<string, ShortMessageTemplate> */
    private array $byEventType;

    public function __construct()
    {
        $this->byEventType = [
            TransactionalNotificationEventTypes::APPLICATION_APPROVED => new ShortMessageTemplate(
                'application_approved_payment_pending',
                1,
                'Hello {{learner_display_name}}, your application {{application_number}} for {{course_title}} is approved. Please complete payment: {{dashboard_link}}',
                'academy_application_approved_payment_pending',
                ['learner_display_name', 'course_title', 'application_number', 'dashboard_link'],
            ),
            TransactionalNotificationEventTypes::PAYMENT_SUCCESSFUL => new ShortMessageTemplate(
                'payment_successful',
                1,
                'Hello {{learner_display_name}}, we received your payment for {{course_title}} (application {{application_number}}).',
                'academy_payment_successful',
                ['learner_display_name', 'course_title', 'application_number'],
            ),
            TransactionalNotificationEventTypes::PAYMENT_FAILED => new ShortMessageTemplate(
                'payment_failed',
                1,
                'Hello {{learner_display_name}}, a payment for application {{application_number}} did not complete. You can retry here: {{dashboard_link}}',
                'academy_payment_failed',
                ['learner_display_name', 'application_number', 'dashboard_link'],
            ),
            TransactionalNotificationEventTypes::APPLICATION_ADMITTED => new ShortMessageTemplate(
                'application_admitted',
                1,
                'Hello {{learner_display_name}}, you are admitted to {{course_title}}. Start learning: {{learning_link}}',
                'academy_application_admitted',
                ['learner_display_name', 'course_title', 'learning_link'],
            ),
            TransactionalNotificationEventTypes::CERTIFICATE_ISSUED => new ShortMessageTemplate(
                'certificate_issued',
                1,
                'Hello {{learner_display_name}}, your certificate for {{course_title}} is ready: {{certificate_link}}',
                'academy_certificate_issued',
                ['learner_display_name', 'course_title', 'certificate_link'],
            ),
            TransactionalNotificationEventTypes::APPLICATION_CORRECTION_REQUESTED => new ShortMessageTemplate(
                'application_correction_requested',
                1,
                'Hello {{learner_display_name}}, corrections are needed on application {{application_number}}. Please update: {{dashboard_link}}',
                'academy_application_correction_requested',
                ['learner_display_name', 'application_number', 'dashboard_link'],
            ),
        ];
    }

    public function forEventType(string $eventType): ?ShortMessageTemplate
    {
        return $this->byEventType[$eventType] ?? null;
    }

    /** @return array<string, ShortMessageTemplate> */
    public function all(): array
    {
        return $this->byEventType;
    }
}
