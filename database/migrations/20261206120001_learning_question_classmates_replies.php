<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * LX-QA-6 — classmates peer replies + helpful mark.
 */
final class LearningQuestionClassmatesReplies extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
ALTER TABLE learning_question_responses
    ADD COLUMN author_role VARCHAR(16) NOT NULL DEFAULT 'instructor' AFTER responded_by_user_id,
    ADD CONSTRAINT chk_learning_question_responses_author_role
        CHECK (author_role IN ('instructor', 'classmate'))
SQL);

        $this->execute(<<<'SQL'
ALTER TABLE learning_questions
    ADD COLUMN helpful_response_id BIGINT UNSIGNED NULL AFTER first_responded_at,
    ADD CONSTRAINT fk_learning_questions_helpful_response
        FOREIGN KEY (helpful_response_id) REFERENCES learning_question_responses (response_id)
        ON DELETE SET NULL ON UPDATE RESTRICT
SQL);

        $now = gmdate('Y-m-d H:i:s.u');
        $permissions = [
            'learning.question.reply_course' => 'Reply to classmates-audience lesson questions on a shared course',
            'learning.question.mark_helpful_own' => 'Mark one helpful response on an own classmates question',
        ];
        foreach ($permissions as $key => $description) {
            $this->execute(sprintf(
                "INSERT INTO permissions (permission_key, description, is_sensitive, created_at)
                 VALUES (%s, %s, 0, %s)
                 ON DUPLICATE KEY UPDATE description = VALUES(description), is_sensitive = VALUES(is_sensitive)",
                $this->quote($key),
                $this->quote($description),
                $this->quote($now),
            ));
        }

        foreach (array_keys($permissions) as $key) {
            foreach (['applicant', 'super_admin'] as $roleKey) {
                $this->grant($key, $roleKey, $now);
            }
        }
    }

    public function down(): void
    {
        foreach ([
            'learning.question.reply_course',
            'learning.question.mark_helpful_own',
        ] as $key) {
            $this->execute(sprintf(
                "DELETE rp FROM role_permissions rp
                 INNER JOIN permissions p ON p.permission_id = rp.permission_id
                 WHERE p.permission_key = %s",
                $this->quote($key),
            ));
            $this->execute(sprintf(
                'DELETE FROM permissions WHERE permission_key = %s',
                $this->quote($key),
            ));
        }

        $this->execute('ALTER TABLE learning_questions DROP FOREIGN KEY fk_learning_questions_helpful_response');
        $this->execute('ALTER TABLE learning_questions DROP COLUMN helpful_response_id');
        $this->execute('ALTER TABLE learning_question_responses DROP CHECK chk_learning_question_responses_author_role');
        $this->execute('ALTER TABLE learning_question_responses DROP COLUMN author_role');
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
