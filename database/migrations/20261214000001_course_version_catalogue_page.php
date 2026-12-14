<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Per-edition catalogue page layout and faculty (CAT-PAGE-1).
 * Both columns belong to CourseVersion and are covered by the lock trigger.
 */
final class CourseVersionCataloguePage extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
ALTER TABLE course_versions
    ADD COLUMN faculty_json JSON NULL AFTER faq_json,
    ADD COLUMN catalogue_layout_json JSON NULL AFTER faculty_json
SQL);

        $this->execute('DROP TRIGGER IF EXISTS trg_course_versions_forbid_update_when_locked');
        $this->execute(<<<'SQL'
CREATE TRIGGER trg_course_versions_forbid_update_when_locked
BEFORE UPDATE ON course_versions
FOR EACH ROW
BEGIN
    IF OLD.locked_at IS NOT NULL THEN
        IF NEW.course_id <> OLD.course_id
            OR NEW.version_number <> OLD.version_number
            OR NEW.title <> OLD.title
            OR NEW.description <> OLD.description
            OR NEW.learning_objectives <> OLD.learning_objectives
            OR NEW.intended_audience <> OLD.intended_audience
            OR NEW.syllabus_summary <> OLD.syllabus_summary
            OR NEW.admission_mode <> OLD.admission_mode
            OR NEW.delivery_type <> OLD.delivery_type
            OR NEW.duration_text <> OLD.duration_text
            OR NOT (NEW.validity_period_days <=> OLD.validity_period_days)
            OR NEW.standard_fee <> OLD.standard_fee
            OR NEW.gst_rate <> OLD.gst_rate
            OR NEW.currency <> OLD.currency
            OR NEW.certificate_type <> OLD.certificate_type
            OR NOT (NEW.faq_json <=> OLD.faq_json)
            OR NOT (NEW.faculty_json <=> OLD.faculty_json)
            OR NOT (NEW.catalogue_layout_json <=> OLD.catalogue_layout_json)
            OR (NEW.status <> OLD.status AND NEW.status NOT IN ('enrolment_closed', 'unpublished', 'archived', 'cancelled'))
        THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Locked CourseVersion configuration is immutable';
        END IF;
    END IF;
END
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TRIGGER IF EXISTS trg_course_versions_forbid_update_when_locked');
        $this->execute(<<<'SQL'
ALTER TABLE course_versions
    DROP COLUMN catalogue_layout_json,
    DROP COLUMN faculty_json
SQL);
        $this->execute(<<<'SQL'
CREATE TRIGGER trg_course_versions_forbid_update_when_locked
BEFORE UPDATE ON course_versions
FOR EACH ROW
BEGIN
    IF OLD.locked_at IS NOT NULL THEN
        IF NEW.course_id <> OLD.course_id
            OR NEW.version_number <> OLD.version_number
            OR NEW.title <> OLD.title
            OR NEW.description <> OLD.description
            OR NEW.learning_objectives <> OLD.learning_objectives
            OR NEW.intended_audience <> OLD.intended_audience
            OR NEW.syllabus_summary <> OLD.syllabus_summary
            OR NEW.admission_mode <> OLD.admission_mode
            OR NEW.delivery_type <> OLD.delivery_type
            OR NEW.duration_text <> OLD.duration_text
            OR NOT (NEW.validity_period_days <=> OLD.validity_period_days)
            OR NEW.standard_fee <> OLD.standard_fee
            OR NEW.gst_rate <> OLD.gst_rate
            OR NEW.currency <> OLD.currency
            OR NEW.certificate_type <> OLD.certificate_type
            OR NOT (NEW.faq_json <=> OLD.faq_json)
            OR (NEW.status <> OLD.status AND NEW.status NOT IN ('enrolment_closed', 'unpublished', 'archived', 'cancelled'))
        THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Locked CourseVersion configuration is immutable';
        END IF;
    END IF;
END
SQL);
    }
}
