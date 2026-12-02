<?php

declare(strict_types=1);

namespace Academy\Domain\Notifications;

/**
 * One WhatsApp Business template message. WhatsApp only allows business-initiated
 * messages through Meta-approved templates, so there is no free-form body.
 */
final class WhatsappDeliveryMessage
{
    /**
     * @param list<string> $bodyParameters values for {{1}}, {{2}}… of the approved template body, in order
     */
    public function __construct(
        public readonly string $toE164,
        public readonly string $templateKey,
        public readonly string $providerTemplateName,
        public readonly string $languageCode,
        public readonly array $bodyParameters,
        public readonly string $idempotencyKey,
    ) {
    }
}
