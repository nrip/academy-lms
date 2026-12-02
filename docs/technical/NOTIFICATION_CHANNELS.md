# Transactional notification channels

Status: implemented behind configuration. See Decision Log `NOTIF-MULTI-1` and `NOTIF-MULTI-2`.

## What it does

The existing outbox pipeline (`notification:deliver`) sends each transactional event by email. When
`NOTIFICATION_TRANSACTIONAL_CHANNELS` lists `sms` and/or `whatsapp`, the same worker also sends a short
copy on those channels for a small set of events (`ShortMessageTemplateRegistry`).

- One `notification_deliveries` row per `(outbox message, channel, template key)`. The existing unique key
  makes redelivery of the outbox event harmless.
- Sends happen outside DB transactions, with the same lease fencing, retry policy, dead-letter and
  `notification.*` audit records as email.
- A failure on SMS or WhatsApp never changes the email delivery or the outbox message. The failed row is
  retried by the worker's normal retry sweep, and ops can use the existing manual retry.
- A learner with no verified mobile number gets no SMS/WhatsApp row.
- Recipient numbers are stored only as an HMAC hash plus a masked form (`+91******21`).

## Events sent off email

| Event | Template key | WhatsApp template name | Body parameters ({{1}}, {{2}}, ...) |
| --- | --- | --- | --- |
| `application.approved` | `application_approved_payment_pending` | `academy_application_approved_payment_pending` | name, course, application no., dashboard link |
| `payment.successful` | `payment_successful` | `academy_payment_successful` | name, course, application no. |
| `payment.failed` | `payment_failed` | `academy_payment_failed` | name, application no., dashboard link |
| `application.admitted` | `application_admitted` | `academy_application_admitted` | name, course, learning link |
| `certificate.issued` | `certificate_issued` | `academy_certificate_issued` | name, course, certificate link |
| `application.correction_requested` | `application_correction_requested` | `academy_application_correction_requested` | name, application no., dashboard link |

## WhatsApp setup (Meta Cloud API)

1. Create a Meta Business account, verify the business, and add a WhatsApp Business phone number.
2. Create each template above in **Utility** category, language `en` (or set `WHATSAPP_TEMPLATE_LANGUAGE`),
   with the body text containing exactly as many `{{n}}` placeholders as listed. Suggested bodies are the
   `smsBody` strings in `ShortMessageTemplateRegistry`, with each `{{variable}}` replaced by `{{1}}`, `{{2}}`, ... in the order above.
3. Create a permanent system-user access token with `whatsapp_business_messaging` permission.
4. On the server `.env` only (never in the repository):

```
NOTIFICATION_WHATSAPP_ADAPTER=meta_cloud
WHATSAPP_ACCESS_TOKEN=...
WHATSAPP_PHONE_NUMBER_ID=...
NOTIFICATION_TRANSACTIONAL_CHANNELS=whatsapp
```

Configuration is validated at boot: unknown channels, `meta_cloud` without credentials, recording adapters
in staging/production, and SMS without a real provider all stop the application from starting.

## Failure handling

Meta errors are mapped to the shared retry categories: HTTP 429 and throttling codes retry with backoff;
5xx and token problems retry (a bad token is an operator fix, then a manual retry); other 4xx (number not on
WhatsApp, template not approved, parameter mismatch) are permanent and dead-letter immediately.

## Not done yet

- A production SMS provider adapter (provider and DLT registration undecided, `WP01-C`). Only `recording` exists.
- Learner opt-in capture and per-channel opt-out (`NOTIF-MULTI-2`).
- Inbound WhatsApp messages, delivery-status webhooks and read receipts.
