<?php

declare(strict_types=1);

namespace Academy\Domain\Notifications;

final class NotificationChannel
{
    public const EMAIL = 'email';
    public const SMS = 'sms';
    public const WHATSAPP = 'whatsapp';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::EMAIL, self::SMS, self::WHATSAPP];
    }

    /**
     * Channels that can be switched on in addition to email for transactional notices.
     *
     * @return list<string>
     */
    public static function additional(): array
    {
        return [self::SMS, self::WHATSAPP];
    }
}
