<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Domain\Notifications;

use Academy\Domain\Exception\ValidationException;
use Academy\Domain\Notifications\StaffBroadcastAudienceType;
use PHPUnit\Framework\TestCase;

final class StaffBroadcastAudienceTypeTest extends TestCase
{
    public function testAcceptsKnownAudiences(): void
    {
        StaffBroadcastAudienceType::assertValid(StaffBroadcastAudienceType::ALL_LEARNERS);
        StaffBroadcastAudienceType::assertValid(StaffBroadcastAudienceType::COURSE);
        $this->addToAssertionCount(1);
    }

    public function testRejectsUnknownAudience(): void
    {
        $this->expectException(ValidationException::class);
        StaffBroadcastAudienceType::assertValid('batch');
    }
}
