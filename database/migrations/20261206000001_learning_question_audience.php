<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * LX-QA-5 — audience on learning questions (instructor | classmates | academy).
 */
final class LearningQuestionAudience extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
ALTER TABLE learning_questions
    ADD COLUMN audience VARCHAR(16) NOT NULL DEFAULT 'instructor' AFTER body,
    ADD CONSTRAINT chk_learning_questions_audience
        CHECK (audience IN ('instructor', 'classmates', 'academy'))
SQL);

        $this->execute(
            'CREATE INDEX idx_learning_questions_content_audience_asked
             ON learning_questions (content_id, audience, asked_at)',
        );
    }

    public function down(): void
    {
        $this->execute('ALTER TABLE learning_questions DROP INDEX idx_learning_questions_content_audience_asked');
        $this->execute('ALTER TABLE learning_questions DROP CHECK chk_learning_questions_audience');
        $this->execute('ALTER TABLE learning_questions DROP COLUMN audience');
    }
}
