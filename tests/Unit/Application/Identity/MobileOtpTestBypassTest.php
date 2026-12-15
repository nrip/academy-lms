<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Application\Identity;

use Academy\Application\Identity\MobileOtpTestBypass;
use PHPUnit\Framework\TestCase;

final class MobileOtpTestBypassTest extends TestCase
{
    public function testDisabledWhenEnvironmentDisallows(): void
    {
        $bypass = MobileOtpTestBypass::fromConfig('831979', false);
        self::assertFalse($bypass->isEnabled());
        self::assertFalse($bypass->matches('831979'));
    }

    public function testEnabledForSixDigitCodeWhenAllowed(): void
    {
        $bypass = MobileOtpTestBypass::fromConfig('831979', true);
        self::assertTrue($bypass->isEnabled());
        self::assertSame('831979', $bypass->code());
        self::assertTrue($bypass->matches('831979'));
        self::assertFalse($bypass->matches('000000'));
    }

    public function testRejectsNonSixDigitCodes(): void
    {
        self::assertFalse(MobileOtpTestBypass::fromConfig('83197', true)->isEnabled());
        self::assertFalse(MobileOtpTestBypass::fromConfig('abcdef', true)->isEnabled());
        self::assertFalse(MobileOtpTestBypass::fromConfig('', true)->isEnabled());
    }
}
