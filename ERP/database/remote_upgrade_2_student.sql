-- ============================================================================
-- Kalavanta Edutech Student ERP - Remote Student DB Upgrade Script (phpMyAdmin)
-- Import / Run Step 2 of 2 inside database: `groott_o1_student`
-- Run AFTER `remote_upgrade_1_content.sql` has been executed on `groott_o1_content`.
-- Compatible with MySQL 8.0+ and MariaDB 10.6+ (idempotent, no ALTER DATABASE)
-- ============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Drop legacy FK constraints pointing to removed tables (if present) & drop deprecated tables
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_applications' AND CONSTRAINT_NAME='fk_ja_opening' AND CONSTRAINT_TYPE='FOREIGN KEY') > 0,
  'ALTER TABLE `job_applications` DROP FOREIGN KEY `fk_ja_opening`',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_applications' AND CONSTRAINT_NAME='fk_pa_project' AND CONSTRAINT_TYPE='FOREIGN KEY') > 0,
  'ALTER TABLE `project_applications` DROP FOREIGN KEY `fk_pa_project`',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

DROP TABLE IF EXISTS `job_openings`;
DROP TABLE IF EXISTS `student_projects`;
DROP TABLE IF EXISTS `student_attendance`;

-- 2. Standardize collation to utf8mb4_unicode_ci across ALL retained tables before adding new FK tables
ALTER TABLE `academic_years` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `announcements` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `assessment_submissions` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `attendance` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `audit_logs` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `classes` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `departments` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `exams` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `fee_payments` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `fees` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `job_applications` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `live_classes` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `login_attempts` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `marks` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `password_resets` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `project_applications` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `sessions` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `student_enrollments` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `student_lesson_progress` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `students` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `subjects` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `users` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 3. Create missing Student tables (`schema_migrations`, `certificates`, `online_exam_attempts`)
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `migration` VARCHAR(191) NOT NULL UNIQUE,
  `batch` INT UNSIGNED NOT NULL,
  `checksum` CHAR(64) NOT NULL,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `certificates` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NULL,
  `title` VARCHAR(180) NOT NULL,
  `description` TEXT NULL,
  `category` ENUM('course', 'event', 'others') NOT NULL DEFAULT 'course',
  `cert_code` VARCHAR(64) NOT NULL UNIQUE,
  `issued_on` DATE NOT NULL,
  `issued_by` VARCHAR(120) NOT NULL DEFAULT 'Academic Dean',
  `status` ENUM('active', 'revoked') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE SET NULL,
  INDEX `idx_cert_student_status_issued` (`student_id`, `status`, `issued_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `online_exam_attempts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `exam_id` INT UNSIGNED NOT NULL,
  `content_uid` CHAR(36) NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `exam_code_snapshot` VARCHAR(40) NULL,
  `exam_title_snapshot` VARCHAR(200) NULL,
  `course_code_snapshot` VARCHAR(64) NULL,
  `passing_marks_snapshot` DECIMAL(6,2) NULL,
  `duration_minutes_snapshot` SMALLINT UNSIGNED NULL,
  `questions_snapshot_json` LONGTEXT NULL,
  `status` ENUM('in_progress', 'submitted', 'timed_out') NOT NULL DEFAULT 'in_progress',
  `answers_json` LONGTEXT NULL,
  `score` DECIMAL(6,2) NULL,
  `total_marks` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `correct_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `wrong_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `started_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `submitted_at` DATETIME NULL,
  `tab_switches` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  INDEX `idx_oea_exam` (`exam_id`),
  INDEX `idx_oea_student` (`student_id`),
  INDEX `idx_oea_student_exam_status` (`student_id`, `exam_id`, `status`),
  INDEX `idx_oea_content_uid` (`content_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Reconcile column types to match code & Content DB
ALTER TABLE `subjects` MODIFY COLUMN `code` VARCHAR(64) NOT NULL;
ALTER TABLE `student_lesson_progress` MODIFY COLUMN `subject_code` VARCHAR(64) NOT NULL;
ALTER TABLE `job_applications` MODIFY COLUMN `job_opening_id` BIGINT UNSIGNED NOT NULL;
ALTER TABLE `project_applications` MODIFY COLUMN `project_id` BIGINT UNSIGNED NOT NULL;

-- 5. Add missing drift columns on `users`, `students`, and `fee_payments`
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='failed_attempts')=0, 'ALTER TABLE `users` ADD COLUMN `failed_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `must_change_password`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='locked_until')=0, 'ALTER TABLE `users` ADD COLUMN `locked_until` DATETIME NULL AFTER `failed_attempts`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='last_login_at')=0, 'ALTER TABLE `users` ADD COLUMN `last_login_at` DATETIME NULL AFTER `locked_until`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='students' AND COLUMN_NAME='track_enrolled')=0, "ALTER TABLE `students` ADD COLUMN `track_enrolled` VARCHAR(100) NULL DEFAULT 'Cyber Security' AFTER `guardian_phone`", 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='students' AND COLUMN_NAME='bio')=0, 'ALTER TABLE `students` ADD COLUMN `bio` TEXT NULL AFTER `track_enrolled`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='students' AND COLUMN_NAME='github_url')=0, 'ALTER TABLE `students` ADD COLUMN `github_url` VARCHAR(255) NULL AFTER `bio`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='students' AND COLUMN_NAME='linkedin_url')=0, 'ALTER TABLE `students` ADD COLUMN `linkedin_url` VARCHAR(255) NULL AFTER `github_url`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payments' AND COLUMN_NAME='status')=0, "ALTER TABLE `fee_payments` ADD COLUMN `status` ENUM('pending_verification','verified','rejected') NOT NULL DEFAULT 'verified' AFTER `txn_ref`", 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payments' AND COLUMN_NAME='verified_by')=0, 'ALTER TABLE `fee_payments` ADD COLUMN `verified_by` VARCHAR(120) NULL AFTER `status`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payments' AND COLUMN_NAME='verified_at')=0, 'ALTER TABLE `fee_payments` ADD COLUMN `verified_at` DATETIME NULL AFTER `verified_by`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payments' AND COLUMN_NAME='notes')=0, 'ALTER TABLE `fee_payments` ADD COLUMN `notes` VARCHAR(255) NULL AFTER `verified_at`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. Tighten assessment_submissions.student_id -> INT UNSIGNED + FK + unique pair
DELETE FROM `assessment_submissions`
WHERE `student_id` NOT REGEXP '^[0-9]+$'
   OR CAST(`student_id` AS UNSIGNED) NOT IN (SELECT `id` FROM `students`);

ALTER TABLE `assessment_submissions` MODIFY COLUMN `student_id` INT UNSIGNED NOT NULL;

UPDATE `assessment_submissions`
SET `status` = CASE
    WHEN `status` IN ('submitted', 'graded', 'resubmit_requested') THEN `status`
    ELSE 'submitted'
END;
ALTER TABLE `assessment_submissions` MODIFY COLUMN `status` ENUM('submitted','graded','resubmit_requested') NOT NULL DEFAULT 'submitted';

SET @sql = IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='student_id' AND REFERENCED_TABLE_NAME='students')=0, 'ALTER TABLE `assessment_submissions` ADD CONSTRAINT `fk_as_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND INDEX_NAME='uniq_as_assign_student')=0, 'ALTER TABLE `assessment_submissions` ADD UNIQUE INDEX `uniq_as_assign_student` (`assignment_id`, `student_id`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 7. Add cross-DB UID, snapshot, and file validation columns
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_enrollments' AND COLUMN_NAME='content_uid')=0, 'ALTER TABLE `student_enrollments` ADD COLUMN `content_uid` CHAR(36) NULL AFTER `subject_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_enrollments' AND COLUMN_NAME='course_title_snapshot')=0, 'ALTER TABLE `student_enrollments` ADD COLUMN `course_title_snapshot` VARCHAR(180) NULL AFTER `content_uid`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_enrollments' AND COLUMN_NAME='last_accessed_at')=0, 'ALTER TABLE `student_enrollments` ADD COLUMN `last_accessed_at` DATETIME NULL AFTER `progress_pct`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_lesson_progress' AND COLUMN_NAME='content_uid')=0, 'ALTER TABLE `student_lesson_progress` ADD COLUMN `content_uid` CHAR(36) NULL AFTER `lesson_code`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='content_uid')=0, 'ALTER TABLE `assessment_submissions` ADD COLUMN `content_uid` CHAR(36) NULL AFTER `assignment_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='course_code')=0, 'ALTER TABLE `assessment_submissions` ADD COLUMN `course_code` VARCHAR(64) NULL AFTER `student_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='assignment_title_snapshot')=0, 'ALTER TABLE `assessment_submissions` ADD COLUMN `assignment_title_snapshot` VARCHAR(255) NULL AFTER `course_code`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='max_score_snapshot')=0, 'ALTER TABLE `assessment_submissions` ADD COLUMN `max_score_snapshot` INT NULL AFTER `assignment_title_snapshot`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='due_date_snapshot')=0, 'ALTER TABLE `assessment_submissions` ADD COLUMN `due_date_snapshot` DATE NULL AFTER `max_score_snapshot`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='file_mime')=0, 'ALTER TABLE `assessment_submissions` ADD COLUMN `file_mime` VARCHAR(120) NULL AFTER `file_name`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='file_size')=0, 'ALTER TABLE `assessment_submissions` ADD COLUMN `file_size` INT UNSIGNED NULL AFTER `file_mime`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND COLUMN_NAME='storage_path')=0, 'ALTER TABLE `assessment_submissions` ADD COLUMN `storage_path` VARCHAR(255) NULL AFTER `file_size`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_applications' AND COLUMN_NAME='content_uid')=0, 'ALTER TABLE `job_applications` ADD COLUMN `content_uid` CHAR(36) NULL AFTER `job_opening_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_applications' AND COLUMN_NAME='opening_title_snapshot')=0, 'ALTER TABLE `job_applications` ADD COLUMN `opening_title_snapshot` VARCHAR(255) NULL AFTER `student_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_applications' AND COLUMN_NAME='company_name_snapshot')=0, 'ALTER TABLE `job_applications` ADD COLUMN `company_name_snapshot` VARCHAR(255) NULL AFTER `opening_title_snapshot`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_applications' AND COLUMN_NAME='employment_type_snapshot')=0, 'ALTER TABLE `job_applications` ADD COLUMN `employment_type_snapshot` VARCHAR(128) NULL AFTER `company_name_snapshot`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_applications' AND COLUMN_NAME='location_snapshot')=0, 'ALTER TABLE `job_applications` ADD COLUMN `location_snapshot` VARCHAR(255) NULL AFTER `employment_type_snapshot`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_applications' AND COLUMN_NAME='content_uid')=0, 'ALTER TABLE `project_applications` ADD COLUMN `content_uid` CHAR(36) NULL AFTER `project_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_applications' AND COLUMN_NAME='project_title_snapshot')=0, 'ALTER TABLE `project_applications` ADD COLUMN `project_title_snapshot` VARCHAR(255) NULL AFTER `student_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_applications' AND COLUMN_NAME='company_name_snapshot')=0, 'ALTER TABLE `project_applications` ADD COLUMN `company_name_snapshot` VARCHAR(255) NULL AFTER `project_title_snapshot`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_applications' AND COLUMN_NAME='project_type_snapshot')=0, 'ALTER TABLE `project_applications` ADD COLUMN `project_type_snapshot` VARCHAR(128) NULL AFTER `company_name_snapshot`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_applications' AND COLUMN_NAME='engagement_snapshot')=0, 'ALTER TABLE `project_applications` ADD COLUMN `engagement_snapshot` VARCHAR(255) NULL AFTER `project_type_snapshot`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 8. Performance composite indexes across Student tables
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_enrollments' AND INDEX_NAME='idx_se_student_status')=0, 'ALTER TABLE `student_enrollments` ADD INDEX `idx_se_student_status` (`student_id`, `status`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_lesson_progress' AND INDEX_NAME='idx_slp_student_subject')=0, 'ALTER TABLE `student_lesson_progress` ADD INDEX `idx_slp_student_subject` (`student_id`, `subject_code`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attendance' AND INDEX_NAME='idx_attendance_student_subj_date')=0, 'ALTER TABLE `attendance` ADD INDEX `idx_attendance_student_subj_date` (`student_id`, `subject_id`, `date`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attendance' AND INDEX_NAME='idx_attendance_student_date')=0, 'ALTER TABLE `attendance` ADD INDEX `idx_attendance_student_date` (`student_id`, `date`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='exams' AND INDEX_NAME='idx_exams_class_date')=0, 'ALTER TABLE `exams` ADD INDEX `idx_exams_class_date` (`class_id`, `exam_date`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='marks' AND INDEX_NAME='idx_marks_student_subject')=0, 'ALTER TABLE `marks` ADD INDEX `idx_marks_student_subject` (`student_id`, `subject_id`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND INDEX_NAME='idx_as_student_submitted')=0, 'ALTER TABLE `assessment_submissions` ADD INDEX `idx_as_student_submitted` (`student_id`, `submitted_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assessment_submissions' AND INDEX_NAME='idx_as_content_uid')=0, 'ALTER TABLE `assessment_submissions` ADD INDEX `idx_as_content_uid` (`content_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fees' AND INDEX_NAME='idx_fees_student_status_due')=0, 'ALTER TABLE `fees` ADD INDEX `idx_fees_student_status_due` (`student_id`, `status`, `due_date`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payments' AND INDEX_NAME='idx_fp_fee_status')=0, 'ALTER TABLE `fee_payments` ADD INDEX `idx_fp_fee_status` (`fee_id`, `status`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fee_payments' AND INDEX_NAME='idx_fp_paid_at')=0, 'ALTER TABLE `fee_payments` ADD INDEX `idx_fp_paid_at` (`paid_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='announcements' AND INDEX_NAME='idx_ann_audience_created')=0, 'ALTER TABLE `announcements` ADD INDEX `idx_ann_audience_created` (`audience`, `created_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='live_classes' AND INDEX_NAME='idx_lc_status_sched')=0, 'ALTER TABLE `live_classes` ADD INDEX `idx_lc_status_sched` (`status`, `scheduled_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_applications' AND INDEX_NAME='idx_ja_student_applied')=0, 'ALTER TABLE `job_applications` ADD INDEX `idx_ja_student_applied` (`student_id`, `applied_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='job_applications' AND INDEX_NAME='idx_ja_content_uid')=0, 'ALTER TABLE `job_applications` ADD INDEX `idx_ja_content_uid` (`content_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_applications' AND INDEX_NAME='idx_pa_student_applied')=0, 'ALTER TABLE `project_applications` ADD INDEX `idx_pa_student_applied` (`student_id`, `applied_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='project_applications' AND INDEX_NAME='idx_pa_content_uid')=0, 'ALTER TABLE `project_applications` ADD INDEX `idx_pa_content_uid` (`content_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs' AND INDEX_NAME='idx_audit_action_created')=0, 'ALTER TABLE `audit_logs` ADD INDEX `idx_audit_action_created` (`action`, `created_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs' AND INDEX_NAME='idx_audit_created')=0, 'ALTER TABLE `audit_logs` ADD INDEX `idx_audit_created` (`created_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='password_resets' AND INDEX_NAME='idx_pw_reset_user_exp')=0, 'ALTER TABLE `password_resets` ADD INDEX `idx_pw_reset_user_exp` (`user_id`, `expires_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sessions' AND INDEX_NAME='idx_sessions_user')=0, 'ALTER TABLE `sessions` ADD INDEX `idx_sessions_user` (`user_id`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 9. Backfill local enrollment snapshots (`course_title_snapshot`, `last_accessed_at`)
UPDATE `student_enrollments` se
JOIN `subjects` s ON s.`id` = se.`subject_id`
SET se.`course_title_snapshot` = COALESCE(se.`course_title_snapshot`, LEFT(s.`name`, 180)),
    se.`last_accessed_at` = COALESCE(
      se.`last_accessed_at`,
      (SELECT MAX(lp.`updated_at`) FROM `student_lesson_progress` lp WHERE lp.`student_id` = se.`student_id` AND UPPER(lp.`subject_code`) = UPPER(s.`code`)),
      se.`enrolled_at`
    );

-- 10. Conditional cross-DB backfill from `groott_o1_content` (executed automatically when same DB session can read `groott_o1_content`)
SET @has_content = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = 'groott_o1_content' AND TABLE_NAME = 'curricula' AND COLUMN_NAME = 'external_uid'
);

SET @sql = IF(@has_content > 0,
  'UPDATE `student_enrollments` se JOIN `subjects` s ON s.`id` = se.`subject_id` JOIN `groott_o1_content`.`curricula` c ON UPPER(c.`code`) = UPPER(s.`code`) SET se.`content_uid` = COALESCE(se.`content_uid`, c.`external_uid`), se.`course_title_snapshot` = LEFT(c.`title`, 180)',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_content > 0,
  'UPDATE `student_lesson_progress` lp JOIN `groott_o1_content`.`curriculum_lessons` cl ON cl.`id` = lp.`lesson_code` SET lp.`content_uid` = COALESCE(lp.`content_uid`, cl.`external_uid`)',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_content > 0,
  'UPDATE `assessment_submissions` sub JOIN `groott_o1_content`.`assignments` a ON a.`id` = sub.`assignment_id` JOIN `groott_o1_content`.`curricula` c ON c.`id` = a.`course_id` SET sub.`content_uid` = COALESCE(sub.`content_uid`, a.`external_uid`), sub.`course_code` = COALESCE(sub.`course_code`, UPPER(c.`code`)), sub.`assignment_title_snapshot` = COALESCE(sub.`assignment_title_snapshot`, LEFT(a.`title`, 255)), sub.`max_score_snapshot` = COALESCE(sub.`max_score_snapshot`, a.`max_score`), sub.`due_date_snapshot` = COALESCE(sub.`due_date_snapshot`, a.`due_date`)',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 10b. Add fee-linked subject approval columns (`fees.subject_id`, `student_enrollments.verified_fee_id`)
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fees' AND COLUMN_NAME='subject_id')=0, 'ALTER TABLE `fees` ADD COLUMN `subject_id` INT UNSIGNED NULL AFTER `student_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fees' AND INDEX_NAME='idx_fees_student_subject')=0, 'ALTER TABLE `fees` ADD INDEX `idx_fees_student_subject` (`student_id`, `subject_id`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fees' AND COLUMN_NAME='subject_id' AND REFERENCED_TABLE_NAME='subjects')=0, 'ALTER TABLE `fees` ADD CONSTRAINT `fk_fees_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE SET NULL ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_enrollments' AND COLUMN_NAME='verified_fee_id')=0, 'ALTER TABLE `student_enrollments` ADD COLUMN `verified_fee_id` INT UNSIGNED NULL AFTER `subject_id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_enrollments' AND COLUMN_NAME='verified_fee_id' AND REFERENCED_TABLE_NAME='fees')=0, 'ALTER TABLE `student_enrollments` ADD CONSTRAINT `fk_se_verified_fee` FOREIGN KEY (`verified_fee_id`) REFERENCES `fees`(`id`) ON DELETE SET NULL ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 10c. Add real study-time tracking columns & explicit announcement categories
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_lesson_progress' AND COLUMN_NAME='time_spent_seconds')=0, 'ALTER TABLE `student_lesson_progress` ADD COLUMN `time_spent_seconds` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `status`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_lesson_progress' AND COLUMN_NAME='last_studied_at')=0, 'ALTER TABLE `student_lesson_progress` ADD COLUMN `last_studied_at` DATETIME NULL AFTER `time_spent_seconds`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_lesson_progress' AND INDEX_NAME='idx_slp_student_studied')=0, 'ALTER TABLE `student_lesson_progress` ADD INDEX `idx_slp_student_studied` (`student_id`, `last_studied_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='announcements' AND COLUMN_NAME='category')=0, "ALTER TABLE `announcements` ADD COLUMN `category` VARCHAR(64) NOT NULL DEFAULT 'Academic' AFTER `audience`", 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='announcements' AND COLUMN_NAME='is_urgent')=0, 'ALTER TABLE `announcements` ADD COLUMN `is_urgent` TINYINT(1) NOT NULL DEFAULT 0 AFTER `category`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `announcements` SET `category` = 'Event' WHERE `id` = 1 AND `category` = 'Academic' AND `title` LIKE '%Hackathon%';
UPDATE `announcements` SET `category` = 'System' WHERE `id` = 2 AND `category` = 'Academic' AND `title` LIKE '%Maintenance%';
UPDATE `announcements` SET `category` = 'Academic', `is_urgent` = 1 WHERE `id` = 3 AND `title` LIKE '%Guidelines%';

-- 10d. Deduplicate existing attendance records and enforce unique constraint on (student_id, subject_id, date)
DELETE a1 FROM `attendance` a1
JOIN `attendance` a2
  ON a1.`student_id` = a2.`student_id`
 AND a1.`subject_id` = a2.`subject_id`
 AND a1.`date` = a2.`date`
 AND a1.`id` < a2.`id`;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attendance' AND INDEX_NAME='uniq_attendance_student_subj_date')=0, 'ALTER TABLE `attendance` ADD UNIQUE INDEX `uniq_attendance_student_subj_date` (`student_id`, `subject_id`, `date`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 11. Record applied migrations in schema_migrations
INSERT IGNORE INTO `schema_migrations` (`migration`, `batch`, `checksum`) VALUES
  ('2026_12_11_000001_baseline_student_schema.php', 1, '5646ec418572619228470c0f119c368301a0a4ffe93a922f2bcda28eae82d20c'),
  ('2026_12_11_000002_reconcile_student_drift_and_collations.php', 1, 'd1c0099ce57ea4b81cc5c0d373e85b28cccd1d5c769829931c059fdd364e697f'),
  ('2026_12_11_000003_cross_db_uids_snapshots_and_indexes.php', 1, '3e51e11ea35a03e0d5c9d565ec2efbc855c353755c415f1f293f685414067ff9'),
  ('2026_12_11_000004_backfill_cross_db_uids_and_snapshots.php', 1, '30ca308f4c57e445723a5cef55bf91a20ac2fa8562894267e1fe7a81d1918243'),
  ('2026_12_14_000001_add_fee_subject_link_and_enrollment_approval.php', 1, '8b383be065f15541f0b39d738ec190318030e9399ac47da55a4f08d4c9861998'),
  ('2026_12_14_000002_add_study_time_and_notice_category.php', 1, '200fb3fcdb30d7dbf39a24f9586b8a25ede63d26d6b6d4f0e38c80fedbbd3c8b'),
  ('2026_12_14_000003_add_unique_attendance_key.php', 1, '69f62e9df6d6669e60b264da66eb66a066512d00139309bbc4fa893753d6d230');

SET FOREIGN_KEY_CHECKS = 1;
