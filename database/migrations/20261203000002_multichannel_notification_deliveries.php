<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Allow SMS and WhatsApp delivery rows next to email in notification_deliveries.
 * The existing UNIQUE (outbox_message_id, channel, template_key) already gives per-channel idempotency.
 */
final class MultichannelNotificationDeliveries extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('ALTER TABLE notification_deliveries DROP CHECK chk_notification_deliveries_channel');
        $this->execute(
            "ALTER TABLE notification_deliveries
                ADD CONSTRAINT chk_notification_deliveries_channel CHECK (channel IN ('email', 'sms', 'whatsapp'))",
        );
    }

    public function down(): void
    {
        $row = $this->fetchRow("SELECT COUNT(*) AS c FROM notification_deliveries WHERE channel <> 'email'");
        if (is_array($row) && (int) ($row['c'] ?? 0) > 0) {
            // Delivery rows are audit evidence; refuse rather than delete them.
            throw new RuntimeException('Cannot roll back: SMS or WhatsApp delivery rows exist. Archive them first.');
        }

        $this->execute('ALTER TABLE notification_deliveries DROP CHECK chk_notification_deliveries_channel');
        $this->execute(
            "ALTER TABLE notification_deliveries
                ADD CONSTRAINT chk_notification_deliveries_channel CHECK (channel IN ('email'))",
        );
    }
}
