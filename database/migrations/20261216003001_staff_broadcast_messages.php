<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * ADMIN-MSG-1 — staff broadcast messages (email + learner inbox).
 */
final class StaffBroadcastMessages extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE staff_broadcasts (
    staff_broadcast_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    audience_type VARCHAR(32) NOT NULL,
    course_id BIGINT UNSIGNED NULL,
    subject VARCHAR(200) NOT NULL,
    body_text VARCHAR(5000) NOT NULL,
    recipient_count INT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (staff_broadcast_id),
    KEY idx_staff_broadcasts_actor_created (actor_user_id, created_at),
    KEY idx_staff_broadcasts_course (course_id),
    CONSTRAINT fk_staff_broadcasts_actor FOREIGN KEY (actor_user_id)
        REFERENCES users (user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_staff_broadcasts_course FOREIGN KEY (course_id)
        REFERENCES courses (course_id) ON DELETE RESTRICT,
    CONSTRAINT chk_staff_broadcasts_audience CHECK (
        audience_type IN ('all_learners', 'course')
    ),
    CONSTRAINT chk_staff_broadcasts_course_required CHECK (
        (audience_type = 'all_learners' AND course_id IS NULL)
        OR (audience_type = 'course' AND course_id IS NOT NULL)
    ),
    CONSTRAINT chk_staff_broadcasts_recipient_count CHECK (recipient_count >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->execute(<<<'SQL'
CREATE TABLE staff_broadcast_recipients (
    staff_broadcast_recipient_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_broadcast_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    idempotency_key VARCHAR(191) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (staff_broadcast_recipient_id),
    UNIQUE KEY uq_staff_broadcast_recipients_broadcast_user (staff_broadcast_id, user_id),
    UNIQUE KEY uq_staff_broadcast_recipients_idempotency (idempotency_key),
    KEY idx_staff_broadcast_recipients_user (user_id),
    CONSTRAINT fk_staff_broadcast_recipients_broadcast FOREIGN KEY (staff_broadcast_id)
        REFERENCES staff_broadcasts (staff_broadcast_id) ON DELETE RESTRICT,
    CONSTRAINT fk_staff_broadcast_recipients_user FOREIGN KEY (user_id)
        REFERENCES users (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $now = gmdate('Y-m-d H:i:s.u');
        $this->execute(sprintf(
            "INSERT INTO permissions (permission_key, description, is_sensitive, created_at)
             VALUES (%s, %s, 1, %s)
             ON DUPLICATE KEY UPDATE description = VALUES(description), is_sensitive = VALUES(is_sensitive)",
            $this->quote('notification.broadcast.send'),
            $this->quote('Compose and send staff broadcast messages to learners'),
            $this->quote($now),
        ));
        $this->execute(sprintf(
            "INSERT INTO permissions (permission_key, description, is_sensitive, created_at)
             VALUES (%s, %s, 1, %s)
             ON DUPLICATE KEY UPDATE description = VALUES(description), is_sensitive = VALUES(is_sensitive)",
            $this->quote('notification.broadcast.send_all'),
            $this->quote('Send staff broadcast messages to all active learners'),
            $this->quote($now),
        ));

        $this->grant('notification.broadcast.send', 'super_admin', $now);
        $this->grant('notification.broadcast.send', 'course_admin', $now);
        $this->grant('notification.broadcast.send_all', 'super_admin', $now);
    }

    public function down(): void
    {
        foreach (['notification.broadcast.send_all', 'notification.broadcast.send'] as $permissionKey) {
            $this->execute(sprintf(
                "DELETE rp FROM role_permissions rp
                 INNER JOIN permissions p ON p.permission_id = rp.permission_id
                 WHERE p.permission_key = %s",
                $this->quote($permissionKey),
            ));
            $this->execute(sprintf(
                'DELETE FROM permissions WHERE permission_key = %s',
                $this->quote($permissionKey),
            ));
        }

        $this->execute('DROP TABLE IF EXISTS staff_broadcast_recipients');
        $this->execute('DROP TABLE IF EXISTS staff_broadcasts');
    }

    private function grant(string $permissionKey, string $roleKey, string $now): void
    {
        $this->execute(sprintf(
            "INSERT IGNORE INTO role_permissions (role_id, permission_id, created_at)
             SELECT r.role_id, p.permission_id, %s
             FROM roles r
             INNER JOIN permissions p ON p.permission_key = %s
             WHERE r.role_key = %s",
            $this->quote($now),
            $this->quote($permissionKey),
            $this->quote($roleKey),
        ));
    }

    private function quote(string $value): string
    {
        return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], $value) . "'";
    }
}
