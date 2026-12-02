<?php

declare(strict_types=1);

namespace Academy\Tests\Integration\Notifications;

use Academy\Application\Audit\AuditService;
use Academy\Application\Notifications\AdditionalChannelDeliveryService;
use Academy\Application\Notifications\NotificationContextResolver;
use Academy\Application\Notifications\NotificationRecipientResolver;
use Academy\Application\Notifications\NotificationTemplateRenderer;
use Academy\Application\Notifications\ShortMessageTemplateRegistry;
use Academy\Application\Notifications\TransactionalNotificationDeliveryWorker;
use Academy\Application\Notifications\TransactionalNotificationTemplateRegistry;
use Academy\Domain\Exception\ExternalServiceException;
use Academy\Domain\Notifications\InAppNotificationRepository;
use Academy\Domain\Notifications\NotificationDeliveryRepository;
use Academy\Domain\Notifications\NotificationRetryPolicy;
use Academy\Domain\Notifications\ProviderReceipt;
use Academy\Domain\Notifications\SmsOtpDeliveryPort;
use Academy\Domain\Notifications\WhatsappDeliveryMessage;
use Academy\Domain\Notifications\WhatsappDeliveryPort;
use Academy\Domain\Outbox\OutboxRepository;
use Academy\Infrastructure\Database\TransactionManager;
use Academy\Infrastructure\Notifications\RecordingEmailAdapter;
use Academy\Infrastructure\Notifications\RecordingSmsAdapter;
use Academy\Infrastructure\Notifications\RecordingWhatsappAdapter;
use Academy\Tests\Support\ApplicationFactory;
use Academy\Tests\Support\DatabaseTestCase;
use Academy\Tests\Support\PaymentTestFixture;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class MultiChannelNotificationDeliveryTest extends TestCase
{
    private const ENV = [
        'NOTIFICATION_EMAIL_ADAPTER' => 'recording',
        'NOTIFICATION_SMS_ADAPTER' => 'recording',
        'NOTIFICATION_WHATSAPP_ADAPTER' => 'recording',
        'NOTIFICATION_TRANSACTIONAL_CHANNELS' => 'sms,whatsapp',
    ];

    protected function setUp(): void
    {
        if (!DatabaseTestCase::available()) {
            self::markTestSkipped('MySQL is not available.');
        }
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';
        putenv('MAIL_DRIVER');
        unset($_ENV['MAIL_DRIVER'], $_SERVER['MAIL_DRIVER']);
        $this->setChannelEnv(self::ENV);
        DatabaseTestCase::migrate();
        DatabaseTestCase::truncateAllTestTables();
    }

    protected function tearDown(): void
    {
        $this->setChannelEnv(array_fill_keys(array_keys(self::ENV), null));
        parent::tearDown();
    }

    public function testApprovedNoticeIsSentOnEmailSmsAndWhatsappOnce(): void
    {
        PaymentTestFixture::seedPaymentPendingApplication();
        $container = ApplicationFactory::container('testing');
        $worker = $container->get(TransactionalNotificationDeliveryWorker::class);

        $worker->run('multi-1', 20);
        $worker->run('multi-2', 20);

        $rows = $this->deliveriesByChannel('application.approved');
        self::assertSame(['email' => 'delivered', 'sms' => 'delivered', 'whatsapp' => 'delivered'], $rows);

        /** @var RecordingWhatsappAdapter $whatsapp */
        $whatsapp = $container->get(RecordingWhatsappAdapter::class);
        /** @var RecordingSmsAdapter $sms */
        $sms = $container->get(RecordingSmsAdapter::class);
        self::assertCount(1, $whatsapp->recorded(), 'A second worker pass must not resend.');
        self::assertCount(1, $sms->recorded());

        $wa = $whatsapp->recorded()[0];
        self::assertSame('academy_application_approved_payment_pending', $wa->providerTemplateName);
        self::assertCount(4, $wa->bodyParameters);
        foreach ($wa->bodyParameters as $parameter) {
            self::assertStringNotContainsString("\n", $parameter);
            self::assertNotSame('', $parameter);
        }
        self::assertMatchesRegularExpression('/^\+\d{8,15}$/', $wa->toE164);
        self::assertStringContainsString('/dashboard', $sms->recorded()[0]->bodyText);
        self::assertStringNotContainsString('{{', $sms->recorded()[0]->bodyText);

        $pdo = DatabaseTestCase::pdo();
        $masked = (string) $pdo->query(
            "SELECT recipient_masked FROM notification_deliveries WHERE channel = 'whatsapp' LIMIT 1",
        )->fetchColumn();
        self::assertStringContainsString('*', $masked);
        self::assertStringNotContainsString($wa->toE164, $masked, 'Full number must not be stored on the delivery row.');

        $audited = (int) $pdo->query(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'notification.delivered'",
        )->fetchColumn();
        self::assertGreaterThanOrEqual(3, $audited);
    }

    public function testChannelsStayOffUnlessExplicitlyEnabled(): void
    {
        $this->setChannelEnv(['NOTIFICATION_TRANSACTIONAL_CHANNELS' => null]);
        PaymentTestFixture::seedPaymentPendingApplication();
        $container = ApplicationFactory::container('testing');

        $container->get(TransactionalNotificationDeliveryWorker::class)->run('multi-off', 20);

        self::assertSame(['email' => 'delivered'], $this->deliveriesByChannel('application.approved'));
        self::assertCount(0, $container->get(RecordingWhatsappAdapter::class)->recorded());
    }

    public function testNoExtraRowsForUserWithoutVerifiedMobileOrForEmailOnlyEvents(): void
    {
        PaymentTestFixture::seedPaymentPendingApplication();
        DatabaseTestCase::pdo()->exec('UPDATE users SET mobile_verified_at = NULL');
        $container = ApplicationFactory::container('testing');

        $container->get(TransactionalNotificationDeliveryWorker::class)->run('multi-nomobile', 20);

        self::assertSame(['email' => 'delivered'], $this->deliveriesByChannel('application.approved'));
        self::assertCount(0, $container->get(RecordingWhatsappAdapter::class)->recorded());
    }

    public function testWhatsappFailureNeverBlocksEmailAndIsRetriedIndependently(): void
    {
        PaymentTestFixture::seedPaymentPendingApplication();
        $failing = new class () implements WhatsappDeliveryPort {
            public function send(WhatsappDeliveryMessage $message): ProviderReceipt
            {
                throw new ExternalServiceException('WhatsApp network connection failed.');
            }
        };

        $this->buildWorker($failing)->run('multi-fail-1', 20);

        $rows = $this->deliveriesByChannel('application.approved');
        self::assertSame('delivered', $rows['email'], 'Email must succeed even when WhatsApp is down.');
        self::assertSame('failed', $rows['whatsapp']);
        self::assertSame('delivered', $rows['sms']);
        $pdo = DatabaseTestCase::pdo();
        self::assertSame(
            'network',
            $pdo->query("SELECT failure_category FROM notification_deliveries WHERE channel = 'whatsapp'")->fetchColumn(),
        );
        $outboxStatus = (string) $pdo->query(
            "SELECT status FROM outbox_messages WHERE event_type = 'application.approved' LIMIT 1",
        )->fetchColumn();
        self::assertSame('published', $outboxStatus, 'A WhatsApp failure must not hold back the outbox message.');

        // Provider recovers; the retry sweep picks the WhatsApp row up on its own.
        $pdo->exec("UPDATE notification_deliveries SET next_attempt_at = NULL WHERE status = 'failed'");
        $recovered = new RecordingWhatsappAdapter();
        $this->buildWorker($recovered)->run('multi-fail-2', 20);

        $rows = $this->deliveriesByChannel('application.approved');
        self::assertSame('delivered', $rows['whatsapp']);
        self::assertCount(1, $recovered->recorded());
        self::assertSame(
            2,
            (int) $pdo->query("SELECT attempt_count FROM notification_deliveries WHERE channel = 'whatsapp'")->fetchColumn(),
        );
        self::assertSame(
            1,
            (int) $pdo->query("SELECT COUNT(*) FROM notification_deliveries WHERE channel = 'whatsapp'")->fetchColumn(),
        );
    }

    public function testDatabaseAcceptsOnlyKnownChannels(): void
    {
        PaymentTestFixture::seedPaymentPendingApplication();
        ApplicationFactory::container('testing')->get(TransactionalNotificationDeliveryWorker::class)->run('multi-chk', 20);
        $pdo = DatabaseTestCase::pdo();

        $this->expectException(\PDOException::class);
        $pdo->exec("UPDATE notification_deliveries SET channel = 'telegram' WHERE channel = 'email'");
    }

    /**
     * @return array<string, string> channel => status
     */
    private function deliveriesByChannel(string $eventType): array
    {
        $stmt = DatabaseTestCase::pdo()->prepare(
            'SELECT channel, status FROM notification_deliveries WHERE source_event_type = :e ORDER BY channel',
        );
        $stmt->execute(['e' => $eventType]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(string) $row['channel']] = (string) $row['status'];
        }
        ksort($out);

        return $out;
    }

    private function buildWorker(WhatsappDeliveryPort $whatsapp): TransactionalNotificationDeliveryWorker
    {
        $container = ApplicationFactory::container('testing');
        $policy = new NotificationRetryPolicy(5, 1, 1);

        $additional = new AdditionalChannelDeliveryService(
            ['sms', 'whatsapp'],
            $container->get(ShortMessageTemplateRegistry::class),
            $container->get(NotificationRecipientResolver::class),
            $container->get(NotificationTemplateRenderer::class),
            $container->get(NotificationDeliveryRepository::class),
            $container->get(SmsOtpDeliveryPort::class),
            $whatsapp,
            $policy,
            $container->get(TransactionManager::class),
            $container->get(AuditService::class),
            $container->get(LoggerInterface::class),
            60,
        );

        return new TransactionalNotificationDeliveryWorker(
            $container->get(OutboxRepository::class),
            $container->get(NotificationDeliveryRepository::class),
            $container->get(NotificationContextResolver::class),
            $container->get(TransactionalNotificationTemplateRegistry::class),
            $container->get(NotificationTemplateRenderer::class),
            $container->get(\Academy\Application\Notifications\AcademyEmailLayout::class),
            new RecordingEmailAdapter(),
            $policy,
            $container->get(TransactionManager::class),
            $container->get(AuditService::class),
            $container->get(LoggerInterface::class),
            $container->get(InAppNotificationRepository::class),
            60,
            $additional,
        );
    }

    /**
     * @param array<string, ?string> $values null unsets
     */
    private function setChannelEnv(array $values): void
    {
        foreach ($values as $key => $value) {
            if ($value === null) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv($key . '=' . $value);
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}
