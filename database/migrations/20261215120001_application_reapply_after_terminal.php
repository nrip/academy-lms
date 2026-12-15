<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * APP-REAPPLY-1: allow a new Application for the same user+batch after
 * rejected / withdrawn / expired. Admitted and in-flight statuses still block.
 */
final class ApplicationReapplyAfterTerminal extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('ALTER TABLE applications DROP INDEX uq_applications_user_batch');

        $this->execute(<<<'SQL'
ALTER TABLE applications
    ADD COLUMN active_user_batch_key VARCHAR(64)
        GENERATED ALWAYS AS (
            CASE
                WHEN status IN ('rejected', 'withdrawn', 'expired') THEN NULL
                ELSE CONCAT(CAST(user_id AS CHAR), ':', CAST(batch_id AS CHAR))
            END
        ) STORED,
    ADD UNIQUE KEY uq_applications_active_user_batch (active_user_batch_key)
SQL);
    }

    public function down(): void
    {
        $this->execute('ALTER TABLE applications DROP INDEX uq_applications_active_user_batch');
        $this->execute('ALTER TABLE applications DROP COLUMN active_user_batch_key');

        // Restore the original unique key only when no conflicting history rows exist.
        $dupes = $this->fetchAll(
            'SELECT user_id, batch_id, COUNT(*) AS c
             FROM applications
             GROUP BY user_id, batch_id
             HAVING c > 1',
        );
        if ($dupes !== []) {
            throw new RuntimeException(
                'Cannot restore uq_applications_user_batch: multiple applications exist for at least one user+batch.',
            );
        }

        $this->execute(
            'ALTER TABLE applications ADD UNIQUE KEY uq_applications_user_batch (user_id, batch_id)',
        );
    }
}
