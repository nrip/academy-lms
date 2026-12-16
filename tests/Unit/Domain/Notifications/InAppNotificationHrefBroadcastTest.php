<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Domain\Notifications;

use Academy\Domain\Notifications\InAppNotificationHref;
use Academy\Domain\Notifications\TransactionalNotificationEventTypes;
use PHPUnit\Framework\TestCase;

final class InAppNotificationHrefBroadcastTest extends TestCase
{
    public function testStaffBroadcastLinksToNotificationsInbox(): void
    {
        $href = InAppNotificationHref::fromVariables(
            TransactionalNotificationEventTypes::STAFF_BROADCAST_SENT,
            ['dashboard_link' => 'https://example.test/notifications'],
        );
        self::assertSame('/notifications', $href);
    }
}
