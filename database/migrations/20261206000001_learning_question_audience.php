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
        // The content_id foreign key leans on this index's leading column, so hand it back its own
        // index (the name MySQL generates implicitly) in the same statement that drops ours.
        $this->execute(
            'ALTER TABLE learning_questions
                DROP INDEX idx_learning_questions_content_audience_asked,
                ADD INDEX fk_learning_questions_content (content_id)',
        );
        $this->execute('ALTER TABLE learning_questions DROP CHECK chk_learning_questions_audience');
        $this->execute('ALTER TABLE learning_questions DROP COLUMN audience');
    }
}
