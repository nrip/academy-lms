<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Application\Notifications;

use Academy\Application\Ops\EnvironmentCapability;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Misconfiguration of the optional SMS / WhatsApp channels must fail at boot, not at send time.
 */
final class TransactionalChannelConfigTest extends TestCase
{
    public function testChannelsAreOffByDefault(): void
    {
        $testing = $this->buildSecurity('testing', []);
        self::assertSame([], $testing['notifications']['transactional_channels']);
        self::assertSame('recording', $testing['notifications']['whatsapp_adapter']);

        $uat = $this->buildSecurity('uat', ['NOTIFICATION_EMAIL_ADAPTER' => 'unavailable']);
        self::assertSame([], $uat['notifications']['transactional_channels']);
        self::assertSame('unavailable', $uat['notifications']['whatsapp_adapter']);
    }

    public function testSmsAndWhatsappCanBeEnabledTogether(): void
    {
        $config = $this->buildSecurity('testing', [
            'NOTIFICATION_TRANSACTIONAL_CHANNELS' => ' SMS, whatsapp ,sms',
            'NOTIFICATION_SMS_ADAPTER' => 'recording',
            'NOTIFICATION_WHATSAPP_ADAPTER' => 'recording',
        ]);

        self::assertSame(['sms', 'whatsapp'], $config['notifications']['transactional_channels']);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function rejectedConfigurations(): array
    {
        return [
            'unknown channel' => [['NOTIFICATION_TRANSACTIONAL_CHANNELS' => 'telegram'], 'may only list sms and whatsapp'],
            'email is not optional' => [['NOTIFICATION_TRANSACTIONAL_CHANNELS' => 'email'], 'may only list sms and whatsapp'],
            'sms without a real provider' => [
                ['NOTIFICATION_TRANSACTIONAL_CHANNELS' => 'sms', 'NOTIFICATION_SMS_ADAPTER' => 'unavailable'],
                'needs a real SMS provider',
            ],
            'whatsapp without adapter' => [
                ['NOTIFICATION_TRANSACTIONAL_CHANNELS' => 'whatsapp', 'NOTIFICATION_WHATSAPP_ADAPTER' => 'unavailable'],
                'requires NOTIFICATION_WHATSAPP_ADAPTER',
            ],
            'unknown whatsapp adapter' => [['NOTIFICATION_WHATSAPP_ADAPTER' => 'web_automation'], 'must be unavailable, recording or meta_cloud'],
            'meta without token' => [
                ['NOTIFICATION_WHATSAPP_ADAPTER' => 'meta_cloud', 'WHATSAPP_PHONE_NUMBER_ID' => '123'],
                'WHATSAPP_ACCESS_TOKEN and WHATSAPP_PHONE_NUMBER_ID are required',
            ],
            'meta without phone number id' => [
                ['NOTIFICATION_WHATSAPP_ADAPTER' => 'meta_cloud', 'WHATSAPP_ACCESS_TOKEN' => 'x'],
                'WHATSAPP_ACCESS_TOKEN and WHATSAPP_PHONE_NUMBER_ID are required',
            ],
        ];
    }

    /**
     * @param array<string, string> $env
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rejectedConfigurations')]
    public function testUnsafeConfigurationFailsAtBoot(array $env, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $this->buildSecurity('testing', $env);
    }

    public function testProductionRejectsRecordingWhatsappButAcceptsMetaCloud(): void
    {
        try {
            $this->buildSecurity('production', [
                'NOTIFICATION_EMAIL_ADAPTER' => 'unavailable',
                'NOTIFICATION_WHATSAPP_ADAPTER' => 'recording',
            ]);
            self::fail('Recording WhatsApp must be forbidden in production.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('Recording WhatsApp adapters are forbidden', $exception->getMessage());
        }

        $config = $this->buildSecurity('production', [
            'NOTIFICATION_EMAIL_ADAPTER' => 'unavailable',
            'NOTIFICATION_WHATSAPP_ADAPTER' => 'meta_cloud',
            'NOTIFICATION_TRANSACTIONAL_CHANNELS' => 'whatsapp',
            'WHATSAPP_ACCESS_TOKEN' => 'synthetic-token',
            'WHATSAPP_PHONE_NUMBER_ID' => '1234567890',
        ]);
        self::assertSame(['whatsapp'], $config['notifications']['transactional_channels']);
        self::assertSame('v21.0', $config['notifications']['whatsapp']['api_version']);
    }

    /**
     * @param array<string, string> $env
     * @return array<string, mixed>
     */
    private function buildSecurity(string $envName, array $env): array
    {
        $map = array_merge([
            'RATE_LIMIT_PEPPER' => 'rate-pepper-value',
            'TOKEN_PEPPER' => 'token-pepper-value',
            'OTP_PEPPER' => 'otp-pepper-value-x',
            'NOTIFICATION_DELIVERY_KEY' => base64_encode(str_repeat('a', 32)),
            'NOTIFICATION_DELIVERY_KEY_VERSION' => '1',
        ], $env);

        $string = static fn (string $key, string $default = ''): string => $map[$key] ?? $default;
        $bool = static fn (string $key, bool $default): bool => $default;
        $int = static function (string $key, int $default) use ($string): int {
            $value = $string($key, '');

            return $value === '' ? $default : (int) $value;
        };

        /** @var callable(string, callable, callable, callable, ?EnvironmentCapability): array $builder */
        $builder = require dirname(__DIR__, 4) . '/config/security.php';

        return $builder($envName, $bool, $string, $int, EnvironmentCapability::fromEnvName($envName));
    }
}
