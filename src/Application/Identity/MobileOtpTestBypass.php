<?php

declare(strict_types=1);

namespace Academy\Application\Identity;

/**
 * Non-production mobile OTP bypass for demo/UAT when SMS is unavailable.
 *
 * Enabled only when APP_ENV allows fake/local adapters AND MOBILE_OTP_TEST_CODE
 * is a 6-digit value. Staging/production must never honour this.
 */
final class MobileOtpTestBypass
{
    public function __construct(
        private readonly ?string $code,
    ) {
    }

    public static function fromConfig(?string $rawCode, bool $environmentAllows): self
    {
        if (!$environmentAllows) {
            return new self(null);
        }

        $code = is_string($rawCode) ? trim($rawCode) : '';
        if ($code === '' || !preg_match('/^\d{6}$/', $code)) {
            return new self(null);
        }

        return new self($code);
    }

    public function isEnabled(): bool
    {
        return $this->code !== null;
    }

    public function code(): ?string
    {
        return $this->code;
    }

    public function matches(string $otp): bool
    {
        if ($this->code === null) {
            return false;
        }

        return hash_equals($this->code, $otp);
    }
}
