<?php

declare(strict_types=1);

namespace Academy\Domain\Notifications;

interface WhatsappDeliveryPort
{
    public function send(WhatsappDeliveryMessage $message): ProviderReceipt;
}
