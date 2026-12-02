<?php

declare(strict_types=1);

namespace Academy\Infrastructure\Notifications;

use Academy\Domain\Exception\ExternalServiceException;
use Academy\Domain\Notifications\ProviderReceipt;
use Academy\Domain\Notifications\WhatsappDeliveryMessage;
use Academy\Domain\Notifications\WhatsappDeliveryPort;

final class UnavailableWhatsappAdapter implements WhatsappDeliveryPort
{
    public function send(WhatsappDeliveryMessage $message): ProviderReceipt
    {
        throw new ExternalServiceException('WhatsApp delivery is not configured.');
    }
}
