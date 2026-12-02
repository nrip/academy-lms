<?php

declare(strict_types=1);

namespace Academy\Infrastructure\Notifications;

use Academy\Domain\Notifications\ProviderReceipt;
use Academy\Domain\Notifications\WhatsappDeliveryMessage;
use Academy\Domain\Notifications\WhatsappDeliveryPort;

/** In-memory adapter for tests and local development. Never allowed in staging/production. */
final class RecordingWhatsappAdapter implements WhatsappDeliveryPort
{
    /** @var list<WhatsappDeliveryMessage> */
    private array $messages = [];

    public function send(WhatsappDeliveryMessage $message): ProviderReceipt
    {
        $this->messages[] = $message;

        return new ProviderReceipt('rec-wa-' . count($this->messages));
    }

    /**
     * @return list<WhatsappDeliveryMessage>
     */
    public function recorded(): array
    {
        return $this->messages;
    }
}
