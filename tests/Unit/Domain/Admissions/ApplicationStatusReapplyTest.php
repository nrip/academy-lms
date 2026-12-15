<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Domain\Admissions;

use Academy\Domain\Admissions\ApplicationStatus;
use PHPUnit\Framework\TestCase;

final class ApplicationStatusReapplyTest extends TestCase
{
    public function testTerminalNonAdmitStatusesFreeTheBatchSlot(): void
    {
        self::assertTrue(ApplicationStatus::freesBatchSlotForReapply(ApplicationStatus::REJECTED));
        self::assertTrue(ApplicationStatus::freesBatchSlotForReapply(ApplicationStatus::WITHDRAWN));
        self::assertTrue(ApplicationStatus::freesBatchSlotForReapply(ApplicationStatus::EXPIRED));
    }

    public function testInFlightAndAdmittedStatusesDoNotFreeTheBatchSlot(): void
    {
        self::assertFalse(ApplicationStatus::freesBatchSlotForReapply(ApplicationStatus::DRAFT));
        self::assertFalse(ApplicationStatus::freesBatchSlotForReapply(ApplicationStatus::UNDER_REVIEW));
        self::assertFalse(ApplicationStatus::freesBatchSlotForReapply(ApplicationStatus::PAYMENT_PENDING));
        self::assertFalse(ApplicationStatus::freesBatchSlotForReapply(ApplicationStatus::ADMITTED));
    }
}
