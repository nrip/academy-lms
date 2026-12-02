<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Time-based chapter release (SRS REQ-MOD-3 "N days after enrolment activation").
 *
 * Adds modules.release_day and the 'days_after_start' release rule. The existing
 * lock triggers on modules are untouched, so a locked CourseVersion stays immutable.
 */
final class TimedModuleRelease extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('ALTER TABLE modules ADD COLUMN release_day SMALLINT UNSIGNED NULL AFTER release_rule');
        $this->execute('ALTER TABLE modules DROP CHECK chk_modules_release_rule');
        $this->execute(<<<'SQL'
ALTER TABLE modules
    ADD CONSTRAINT chk_modules_release_rule
        CHECK (release_rule IN ('immediate', 'sequential', 'days_after_start')),
    ADD CONSTRAINT chk_modules_release_day
        CHECK (
            (release_rule = 'days_after_start' AND release_day IS NOT NULL AND release_day BETWEEN 1 AND 3650)
            OR (release_rule <> 'days_after_start' AND release_day IS NULL)
        )
SQL);
    }

    public function down(): void
    {
        $row = $this->fetchRow("SELECT COUNT(*) AS c FROM modules WHERE release_rule = 'days_after_start'");
        if (is_array($row) && (int) ($row['c'] ?? 0) > 0) {
            // Rewriting published chapters is blocked by design (immutability triggers); refuse rather than lose data.
            throw new RuntimeException(
                'Cannot roll back: chapters use the days_after_start release rule. Move them to Version N+1 with another rule first.',
            );
        }

        $this->execute('ALTER TABLE modules DROP CHECK chk_modules_release_day');
        $this->execute('ALTER TABLE modules DROP CHECK chk_modules_release_rule');
        $this->execute("ALTER TABLE modules ADD CONSTRAINT chk_modules_release_rule CHECK (release_rule IN ('immediate', 'sequential'))");
        $this->execute('ALTER TABLE modules DROP COLUMN release_day');
    }
}
