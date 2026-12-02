<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Application\Notifications;

use Academy\Application\Notifications\ShortMessageTemplateRegistry;
use Academy\Application\Notifications\TransactionalNotificationTemplateRegistry;
use Academy\Domain\Notifications\TransactionalNotificationEventTypes;
use PHPUnit\Framework\TestCase;

final class ShortMessageTemplateRegistryTest extends TestCase
{
    public function testEveryShortTemplateMatchesAnEmailTemplateAndUsesOnlyItsVariables(): void
    {
        $short = new ShortMessageTemplateRegistry();
        $email = new TransactionalNotificationTemplateRegistry();

        self::assertNotSame([], $short->all());
        foreach ($short->all() as $eventType => $template) {
            $emailTemplate = $email->forEventType($eventType);
            self::assertSame($emailTemplate->key, $template->key, $eventType . ' must share the email template key.');

            preg_match_all('/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/', $template->smsBody, $matches);
            $smsVariables = array_values(array_unique($matches[1]));
            sort($smsVariables);
            $whatsappVariables = $template->whatsappParameters;
            sort($whatsappVariables);

            self::assertSame($smsVariables, $whatsappVariables, $eventType . ': SMS text and WhatsApp parameters must use the same variables.');
            foreach ($template->whatsappParameters as $variable) {
                self::assertContains($variable, $emailTemplate->allowedVariables, $eventType . ' uses unknown variable ' . $variable);
            }
            self::assertMatchesRegularExpression('/^academy_[a-z0-9_]+$/', $template->whatsappTemplateName);
        }
    }

    public function testSensitiveOrNonLearnerEventsAreNotSentOffEmail(): void
    {
        $short = new ShortMessageTemplateRegistry();

        self::assertNull($short->forEventType(TransactionalNotificationEventTypes::APPLICATION_REJECTED));
        self::assertNull($short->forEventType(TransactionalNotificationEventTypes::QUESTION_ASKED));
        self::assertNotNull($short->forEventType(TransactionalNotificationEventTypes::APPLICATION_ADMITTED));
    }
}
