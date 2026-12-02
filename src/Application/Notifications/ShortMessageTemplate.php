<?php

declare(strict_types=1);

namespace Academy\Application\Notifications;

/**
 * Short-form (SMS / WhatsApp) version of a transactional email template.
 *
 * The key matches the email template key, so one event produces one delivery row per channel
 * under the existing (outbox_message_id, channel, template_key) idempotency constraint.
 */
final class ShortMessageTemplate
{
    /**
     * @param list<string> $whatsappParameters context variable names, in the order of the approved
     *                                          WhatsApp body placeholders {{1}}, {{2}}…
     */
    public function __construct(
        public readonly string $key,
        public readonly int $version,
        public readonly string $smsBody,
        public readonly string $whatsappTemplateName,
        public readonly array $whatsappParameters,
    ) {
    }
}
