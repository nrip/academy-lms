<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Infrastructure\Notifications;

use Academy\Domain\Exception\ExternalServiceException;
use Academy\Domain\Notifications\NotificationFailureCategory;
use Academy\Domain\Notifications\WhatsappDeliveryMessage;
use Academy\Infrastructure\Notifications\MetaCloudWhatsappAdapter;
use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MetaCloudWhatsappAdapterTest extends TestCase
{
    private const TOKEN = 'EAAB-synthetic-token-not-real';

    /** @var list<array{url: string, headers: list<string>, body: string}> */
    private array $calls = [];

    public function testSendsTemplatePayloadAndReturnsMessageId(): void
    {
        $adapter = $this->adapter(200, '{"messages":[{"id":"wamid.HBgM123"}]}');

        $receipt = $adapter->send($this->message());

        self::assertSame('wamid.HBgM123', $receipt->providerMessageId);
        self::assertCount(1, $this->calls);
        self::assertSame('https://graph.facebook.com/v21.0/1234567890/messages', $this->calls[0]['url']);
        self::assertContains('Authorization: Bearer ' . self::TOKEN, $this->calls[0]['headers']);

        $payload = json_decode($this->calls[0]['body'], true);
        self::assertSame('whatsapp', $payload['messaging_product']);
        self::assertSame('919876543210', $payload['to'], 'Meta expects digits without the leading +.');
        self::assertSame('template', $payload['type']);
        self::assertSame('academy_payment_successful', $payload['template']['name']);
        self::assertSame('en', $payload['template']['language']['code']);
        self::assertSame(
            [['type' => 'text', 'text' => 'Asha'], ['type' => 'text', 'text' => 'Obesity Course']],
            $payload['template']['components'][0]['parameters'],
        );
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function errorCases(): array
    {
        return [
            'http 429' => [429, '{"error":{"code":4}}', NotificationFailureCategory::RATE_LIMITED],
            'pair rate limit code' => [400, '{"error":{"code":131056}}', NotificationFailureCategory::RATE_LIMITED],
            'server error' => [503, '', NotificationFailureCategory::PROVIDER_TRANSIENT],
            'expired token' => [401, '{"error":{"code":190}}', NotificationFailureCategory::PROVIDER_TRANSIENT],
            'number not on whatsapp' => [400, '{"error":{"code":131026}}', NotificationFailureCategory::PROVIDER_PERMANENT],
            'template mismatch' => [400, '{"error":{"code":132000}}', NotificationFailureCategory::PROVIDER_PERMANENT],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('errorCases')]
    public function testProviderErrorsMapToRetryOrDeadLetterCategories(int $status, string $body, string $expected): void
    {
        $adapter = $this->adapter($status, $body);

        try {
            $adapter->send($this->message());
            self::fail('Expected an ExternalServiceException.');
        } catch (ExternalServiceException $exception) {
            self::assertSame($expected, NotificationFailureCategory::fromProviderException($exception));
            self::assertStringNotContainsString(self::TOKEN, $exception->getMessage());
            self::assertStringNotContainsString('Asha', $exception->getMessage());
        }
    }

    public function testTransportFailuresAreClassifiedAsTimeoutOrNetwork(): void
    {
        foreach ([[28, NotificationFailureCategory::TIMEOUT], [6, NotificationFailureCategory::NETWORK]] as [$errno, $expected]) {
            $adapter = new MetaCloudWhatsappAdapter(
                self::TOKEN,
                '1234567890',
                transport: static fn (): array => ['status' => 0, 'body' => '', 'errno' => $errno],
            );
            try {
                $adapter->send($this->message());
                self::fail('Expected an ExternalServiceException.');
            } catch (ExternalServiceException $exception) {
                self::assertSame($expected, NotificationFailureCategory::fromProviderException($exception));
            }
        }
    }

    public function testSuccessWithoutMessageIdIsAFailureNotASilentSuccess(): void
    {
        $this->expectException(ExternalServiceException::class);
        $this->adapter(200, '{"messages":[]}')->send($this->message());
    }

    public function testRejectsInsecureOrIncompleteConfiguration(): void
    {
        foreach ([
            ['', '1234567890', 'v21.0', 'https://graph.facebook.com'],
            [self::TOKEN, '', 'v21.0', 'https://graph.facebook.com'],
            [self::TOKEN, 'abc', 'v21.0', 'https://graph.facebook.com'],
            [self::TOKEN, '1234567890', '21', 'https://graph.facebook.com'],
            [self::TOKEN, '1234567890', 'v21.0', 'http://graph.facebook.com'],
        ] as [$token, $phone, $version, $base]) {
            try {
                new MetaCloudWhatsappAdapter($token, $phone, $version, $base);
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    private function adapter(int $status, string $body): MetaCloudWhatsappAdapter
    {
        $this->calls = [];
        $transport = function (string $url, array $headers, string $payload, int $timeout) use ($status, $body): array {
            $this->calls[] = ['url' => $url, 'headers' => $headers, 'body' => $payload];

            return ['status' => $status, 'body' => $body, 'errno' => 0];
        };

        return new MetaCloudWhatsappAdapter(self::TOKEN, '1234567890', transport: Closure::fromCallable($transport));
    }

    private function message(): WhatsappDeliveryMessage
    {
        return new WhatsappDeliveryMessage(
            '+919876543210',
            'payment_successful',
            'academy_payment_successful',
            'en',
            ['Asha', 'Obesity Course'],
            'notif:1:whatsapp:payment_successful',
        );
    }
}
