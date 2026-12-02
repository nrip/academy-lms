<?php

declare(strict_types=1);

namespace Academy\Application\Notifications;

use Academy\Application\Audit\AuditService;
use Academy\Domain\Audit\NotificationAuditPayload;
use Academy\Domain\Exception\DomainRuleException;
use Academy\Domain\Notifications\NotificationChannel;
use Academy\Domain\Notifications\NotificationDelivery;
use Academy\Domain\Notifications\NotificationDeliveryRepository;
use Academy\Domain\Notifications\NotificationDeliveryStatus;
use Academy\Domain\Notifications\NotificationFailureCategory;
use Academy\Domain\Notifications\NotificationRetryPolicy;
use Academy\Domain\Notifications\NotificationTemplateDefinition;
use Academy\Domain\Notifications\SmsDeliveryMessage;
use Academy\Domain\Notifications\SmsOtpDeliveryPort;
use Academy\Domain\Notifications\WhatsappDeliveryMessage;
use Academy\Domain\Notifications\WhatsappDeliveryPort;
use Academy\Domain\Outbox\OutboxMessage;
use Academy\Infrastructure\Database\TransactionManager;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends the SMS / WhatsApp copy of a transactional notice (same outbox event as the email).
 *
 * Rules shared with the email path: one delivery row per (outbox message, channel, template),
 * lease-fenced sends outside DB transactions, retry/dead-letter via NotificationRetryPolicy,
 * and an audit record for every outcome. A failure here never affects the email delivery or
 * the outbox message; the delivery row is retried independently by the worker's retry sweep.
 *
 * A user with no verified mobile number simply gets no row for these channels.
 */
final class AdditionalChannelDeliveryService
{
    /**
     * @param list<string> $enabledChannels subset of NotificationChannel::additional()
     */
    public function __construct(
        private readonly array $enabledChannels,
        private readonly ShortMessageTemplateRegistry $templates,
        private readonly NotificationRecipientResolver $recipients,
        private readonly NotificationTemplateRenderer $renderer,
        private readonly NotificationDeliveryRepository $deliveries,
        private readonly SmsOtpDeliveryPort $sms,
        private readonly WhatsappDeliveryPort $whatsapp,
        private readonly NotificationRetryPolicy $retryPolicy,
        private readonly TransactionManager $transactions,
        private readonly AuditService $audit,
        private readonly LoggerInterface $logger,
        private readonly int $leaseSeconds,
        private readonly string $whatsappLanguage = 'en',
    ) {
        foreach ($enabledChannels as $channel) {
            if (!in_array($channel, NotificationChannel::additional(), true)) {
                throw new \InvalidArgumentException('Unsupported additional notification channel.');
            }
        }
    }

    /**
     * First attempt for every enabled channel. Never throws.
     *
     * @param array{user_id: int, variables: array<string, string>} $context
     */
    public function dispatch(OutboxMessage $message, array $context, string $workerId): void
    {
        $template = $this->templates->forEventType($message->eventType);
        if ($template === null) {
            return;
        }

        foreach ($this->enabledChannels as $channel) {
            try {
                $this->firstAttempt($message, $context, $template, $channel, $workerId);
            } catch (Throwable $exception) {
                $this->logger->warning('Additional-channel notification failed.', [
                    'outbox_message_id' => $message->id,
                    'channel' => $channel,
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    /**
     * Retry an existing delivery row picked up by the retry sweep or a manual ops retry.
     *
     * @param array{user_id: int, variables: array<string, string>} $context
     */
    public function retry(NotificationDelivery $delivery, OutboxMessage $message, array $context, string $workerId): bool
    {
        if (!in_array($delivery->channel, $this->enabledChannels, true)) {
            // Channel switched off since the row was created; leave it for ops rather than sending.
            return false;
        }

        $template = $this->templates->forEventType($message->eventType);
        $now = $this->now();
        if ($template === null) {
            $this->deliveries->markDeadFromPrep($delivery->notificationDeliveryId, NotificationFailureCategory::CONTEXT_MISSING, $now);

            return true;
        }

        try {
            $mobile = $this->recipients->resolveVerifiedMobile($context['user_id']);
        } catch (DomainRuleException $exception) {
            $category = in_array($exception->getMessage(), NotificationFailureCategory::terminal(), true)
                ? $exception->getMessage()
                : NotificationFailureCategory::CONTEXT_MISSING;
            $this->deliveries->markDeadFromPrep($delivery->notificationDeliveryId, $category, $now);

            return true;
        }

        return $this->attemptSend($message, $context, $template, $delivery, $mobile['e164'], $workerId, true);
    }

    /**
     * @param array{user_id: int, variables: array<string, string>} $context
     */
    private function firstAttempt(
        OutboxMessage $message,
        array $context,
        ShortMessageTemplate $template,
        string $channel,
        string $workerId,
    ): void {
        try {
            $mobile = $this->recipients->resolveVerifiedMobile($context['user_id']);
        } catch (DomainRuleException) {
            return;
        }

        $delivery = $this->deliveries->ensurePending(
            $message->id,
            $message->eventType,
            $context['user_id'],
            $channel,
            $template->key,
            $template->version,
            $mobile['recipient_hash'],
            $mobile['recipient_masked'],
            $this->now(),
        );

        // Existing rows past their first attempt belong to the retry sweep, not to a redelivered outbox event.
        if ($delivery->status !== NotificationDeliveryStatus::PENDING || $delivery->attemptCount > 0) {
            return;
        }

        $this->attemptSend($message, $context, $template, $delivery, $mobile['e164'], $workerId, false);
    }

    /**
     * @param array{user_id: int, variables: array<string, string>} $context
     */
    private function attemptSend(
        OutboxMessage $message,
        array $context,
        ShortMessageTemplate $template,
        NotificationDelivery $delivery,
        string $toE164,
        string $workerId,
        bool $isRetry,
    ): bool {
        $leaseToken = bin2hex(random_bytes(16));
        $claimed = $this->deliveries->claimForSend(
            $delivery->notificationDeliveryId,
            $workerId,
            $leaseToken,
            $this->now(),
            $this->leaseSeconds,
        );
        if ($claimed === null) {
            return false;
        }

        $this->audit->record(
            new NotificationAuditPayload(
                'notification.delivery_attempted',
                'notification_delivery',
                (string) $claimed->notificationDeliveryId,
                previous: ['status' => $delivery->status],
                next: [
                    'delivery_id' => $claimed->notificationDeliveryId,
                    'outbox_message_id' => $message->id,
                    'user_id' => $claimed->userId,
                    'channel' => $claimed->channel,
                    'template_key' => $claimed->templateKey,
                    'template_version' => $claimed->templateVersion,
                    'attempt_count' => $claimed->attemptCount,
                    'status' => NotificationDeliveryStatus::PROCESSING,
                ],
            ),
            'system',
            null,
            'worker',
        );

        $idempotencyKey = $isRetry
            ? 'notif-retry:' . $claimed->notificationDeliveryId . ':' . $claimed->attemptCount
            : 'notif:' . $message->id . ':' . $claimed->channel . ':' . $template->key;

        try {
            $receiptId = $this->send($claimed->channel, $template, $context['variables'], $toE164, $idempotencyKey);
        } catch (DomainRuleException) {
            return $this->finalize($claimed, $workerId, $leaseToken, NotificationFailureCategory::TEMPLATE_VIOLATION, null);
        } catch (Throwable $exception) {
            return $this->finalize(
                $claimed,
                $workerId,
                $leaseToken,
                NotificationFailureCategory::fromProviderException($exception),
                null,
            );
        }

        return $this->finalize($claimed, $workerId, $leaseToken, null, $receiptId);
    }

    /**
     * @param array<string, string> $variables
     * @throws DomainRuleException when the template cannot be rendered from the context
     */
    private function send(
        string $channel,
        ShortMessageTemplate $template,
        array $variables,
        string $toE164,
        string $idempotencyKey,
    ): ?string {
        if ($channel === NotificationChannel::SMS) {
            $definition = new NotificationTemplateDefinition(
                key: $template->key,
                channel: NotificationChannel::SMS,
                version: $template->version,
                subject: 'sms',
                body: $template->smsBody,
                allowedVariables: array_keys($variables),
            );
            $text = $this->singleLine($this->renderer->render($definition, $variables)['body']);

            return $this->sms->send(new SmsDeliveryMessage($toE164, $template->key, $text, $idempotencyKey))->providerMessageId;
        }

        $parameters = [];
        foreach ($template->whatsappParameters as $name) {
            if (!array_key_exists($name, $variables)) {
                throw new DomainRuleException('Missing required template variable: ' . $name);
            }
            $parameters[] = $this->whatsappParameter($variables[$name]);
        }

        return $this->whatsapp->send(new WhatsappDeliveryMessage(
            $toE164,
            $template->key,
            $template->whatsappTemplateName,
            $this->whatsappLanguage,
            $parameters,
            $idempotencyKey,
        ))->providerMessageId;
    }

    private function finalize(
        NotificationDelivery $claimed,
        string $workerId,
        string $leaseToken,
        ?string $failureCategory,
        ?string $providerMessageId,
    ): bool {
        $deliveryId = $claimed->notificationDeliveryId;
        $attempt = $claimed->attemptCount;

        return $this->transactions->run(function () use (
            $claimed,
            $deliveryId,
            $attempt,
            $workerId,
            $leaseToken,
            $failureCategory,
            $providerMessageId,
        ): bool {
            $now = $this->now();

            if ($failureCategory === null) {
                if (!$this->deliveries->markDelivered($deliveryId, $workerId, $leaseToken, $providerMessageId, $now)) {
                    throw new DomainRuleException('Delivery finalisation is stale.');
                }
                $this->auditOutcome('notification.delivered', $claimed, NotificationDeliveryStatus::DELIVERED, null, $providerMessageId);

                return true;
            }

            if ($this->retryPolicy->shouldDeadLetter($attempt, $failureCategory)) {
                if (!$this->deliveries->markDead($deliveryId, $workerId, $leaseToken, $failureCategory, $attempt, $now)) {
                    throw new DomainRuleException('Delivery finalisation is stale.');
                }
                $this->auditOutcome('notification.dead', $claimed, NotificationDeliveryStatus::DEAD, $failureCategory, null);

                return true;
            }

            $next = $now->modify('+' . $this->retryPolicy->backoffSeconds($attempt) . ' seconds');
            if (!$this->deliveries->markFailedRetry($deliveryId, $workerId, $leaseToken, $failureCategory, $attempt, $next, $now)) {
                throw new DomainRuleException('Delivery finalisation is stale.');
            }
            $this->auditOutcome('notification.failed', $claimed, NotificationDeliveryStatus::FAILED, $failureCategory, null);

            return true;
        });
    }

    private function auditOutcome(
        string $action,
        NotificationDelivery $claimed,
        string $status,
        ?string $failureCategory,
        ?string $providerMessageId,
    ): void {
        $this->audit->record(
            new NotificationAuditPayload(
                $action,
                'notification_delivery',
                (string) $claimed->notificationDeliveryId,
                next: [
                    'delivery_id' => $claimed->notificationDeliveryId,
                    'outbox_message_id' => $claimed->outboxMessageId,
                    'channel' => $claimed->channel,
                    'provider_message_id' => $providerMessageId,
                    'failure_category' => $failureCategory,
                    'attempt_count' => $claimed->attemptCount,
                    'status' => $status,
                ],
            ),
            'system',
            null,
            'worker',
        );
    }

    /** SMS bodies are single-line plain text. */
    private function singleLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * WhatsApp rejects template parameters containing newlines, tabs or 4+ consecutive spaces,
     * and rejects empty values.
     */
    private function whatsappParameter(string $value): string
    {
        $clean = $this->singleLine(str_replace(['{', '}'], ['(', ')'], $value));
        if ($clean === '') {
            return '-';
        }

        return mb_substr($clean, 0, 1024);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
