<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * LX-QA-7 — academy Q&A category tags + staff respond permission.
 */
final class LearningQuestionAcademyInbox extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
ALTER TABLE learning_questions
    ADD COLUMN category VARCHAR(32) NULL AFTER audience,
    ADD CONSTRAINT chk_learning_questions_category
        CHECK (category IS NULL OR category IN ('enrolment', 'schedule', 'certificate', 'payment'))
SQL);

        $this->execute(
            'CREATE INDEX idx_learning_questions_audience_status_asked
             ON learning_questions (audience, status, asked_at)',
        );

        $now = gmdate('Y-m-d H:i:s.u');
        $this->execute(sprintf(
            "INSERT INTO permissions (permission_key, description, is_sensitive, created_at)
             VALUES (%s, %s, 0, %s)
             ON DUPLICATE KEY UPDATE description = VALUES(description), is_sensitive = VALUES(is_sensitive)",
            $this->quote('learning.question.respond_academy'),
            $this->quote('View and respond to Ask the academy lesson questions'),
            $this->quote($now),
        ));
        $this->grant('learning.question.respond_academy', 'super_admin', $now);
    }

    public function down(): void
    {
        $this->execute(sprintf(
            "DELETE rp FROM role_permissions rp
             INNER JOIN permissions p ON p.permission_id = rp.permission_id
             WHERE p.permission_key = %s",
            $this->quote('learning.question.respond_academy'),
        ));
        $this->execute(sprintf(
            'DELETE FROM permissions WHERE permission_key = %s',
            $this->quote('learning.question.respond_academy'),
        ));

        $this->execute('ALTER TABLE learning_questions DROP INDEX idx_learning_questions_audience_status_asked');
        $this->execute('ALTER TABLE learning_questions DROP CHECK chk_learning_questions_category');
        $this->execute('ALTER TABLE learning_questions DROP COLUMN category');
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
