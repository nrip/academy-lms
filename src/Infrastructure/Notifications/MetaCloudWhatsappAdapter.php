<?php

declare(strict_types=1);

namespace Academy\Infrastructure\Notifications;

use Academy\Domain\Exception\ExternalServiceException;
use Academy\Domain\Notifications\ProviderReceipt;
use Academy\Domain\Notifications\WhatsappDeliveryMessage;
use Academy\Domain\Notifications\WhatsappDeliveryPort;
use Closure;
use InvalidArgumentException;

/**
 * Sends approved template messages through the official WhatsApp Business Platform
 * (Meta Cloud API). No browser automation, no unofficial gateways.
 *
 * Error wording is deliberate: NotificationFailureCategory::fromProviderException() maps it to
 * retry vs dead-letter. The access token and message content are never placed in exceptions.
 */
final class MetaCloudWhatsappAdapter implements WhatsappDeliveryPort
{
    /** Meta error codes that mean "slow down" rather than "this message can never succeed". */
    private const RATE_LIMIT_CODES = [4, 80007, 130429, 131048, 131056];

    /** @var Closure(string, list<string>, string, int): array{status: int, body: string, errno: int} */
    private readonly Closure $transport;

    /**
     * @param ?Closure(string, list<string>, string, int): array{status: int, body: string, errno: int} $transport
     *        test seam; defaults to cURL
     */
    public function __construct(
        private readonly string $accessToken,
        private readonly string $phoneNumberId,
        private readonly string $apiVersion = 'v21.0',
        private readonly string $baseUrl = 'https://graph.facebook.com',
        private readonly int $timeoutSeconds = 10,
        ?Closure $transport = null,
    ) {
        if ($accessToken === '' || $phoneNumberId === '') {
            throw new InvalidArgumentException('WhatsApp access token and phone number id are required.');
        }
        if (!str_starts_with($baseUrl, 'https://')) {
            throw new InvalidArgumentException('WhatsApp API base URL must use HTTPS.');
        }
        if (preg_match('/^v\d+\.\d+$/', $apiVersion) !== 1) {
            throw new InvalidArgumentException('WhatsApp API version must look like v21.0.');
        }
        if (preg_match('/^\d+$/', $phoneNumberId) !== 1) {
            throw new InvalidArgumentException('WhatsApp phone number id must be numeric.');
        }
        $this->transport = $transport ?? Closure::fromCallable([$this, 'curlTransport']);
    }

    public function send(WhatsappDeliveryMessage $message): ProviderReceipt
    {
        $parameters = [];
        foreach ($message->bodyParameters as $value) {
            $parameters[] = ['type' => 'text', 'text' => $value];
        }
        $template = [
            'name' => $message->providerTemplateName,
            'language' => ['code' => $message->languageCode],
        ];
        if ($parameters !== []) {
            $template['components'] = [['type' => 'body', 'parameters' => $parameters]];
        }

        $payload = json_encode([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim($message->toE164, '+'),
            'type' => 'template',
            'template' => $template,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $url = rtrim($this->baseUrl, '/') . '/' . $this->apiVersion . '/' . $this->phoneNumberId . '/messages';
        $headers = [
            'Authorization: Bearer ' . $this->accessToken,
            'Content-Type: application/json',
        ];

        $response = ($this->transport)($url, $headers, $payload, $this->timeoutSeconds);

        if ($response['errno'] !== 0) {
            // cURL 28 = operation timed out.
            throw new ExternalServiceException(
                $response['errno'] === 28 ? 'WhatsApp request timeout.' : 'WhatsApp network connection failed.',
            );
        }

        $decoded = json_decode($response['body'], true);
        $data = is_array($decoded) ? $decoded : [];

        if ($response['status'] >= 200 && $response['status'] < 300) {
            $id = $data['messages'][0]['id'] ?? null;
            if (!is_string($id) || $id === '') {
                throw new ExternalServiceException('WhatsApp provider returned no message id.');
            }

            return new ProviderReceipt(substr($id, 0, 128));
        }

        $this->throwForError($response['status'], $data);
    }

    /**
     * @param array<mixed> $data
     */
    private function throwForError(int $status, array $data): never
    {
        $error = is_array($data['error'] ?? null) ? $data['error'] : [];
        $code = isset($error['code']) && is_int($error['code']) ? $error['code'] : 0;
        $suffix = ' (http ' . (string) $status . ($code !== 0 ? ', code ' . (string) $code : '') . ').';

        if ($status === 429 || in_array($code, self::RATE_LIMIT_CODES, true)) {
            throw new ExternalServiceException('WhatsApp rate limit reached' . $suffix);
        }
        if ($status >= 500) {
            throw new ExternalServiceException('WhatsApp provider unavailable' . $suffix);
        }
        if ($status === 401 || $status === 403 || $code === 190) {
            // Credentials problem: retryable so operators can fix the token and re-run, not a message defect.
            throw new ExternalServiceException('WhatsApp provider authorisation failed' . $suffix);
        }

        // Remaining 4xx: bad number, number not on WhatsApp, template not approved or parameters mismatch.
        throw new ExternalServiceException('WhatsApp permanent failure: message rejected' . $suffix);
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string, errno: int}
     */
    private function curlTransport(string $url, array $headers, string $body, int $timeoutSeconds): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'body' => '', 'errno' => 7];
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeoutSeconds),
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);

        return [
            'status' => $status,
            'body' => is_string($response) ? $response : '',
            'errno' => $errno,
        ];
    }
}
