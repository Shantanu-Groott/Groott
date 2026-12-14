-- ============================================================================
-- Kalavanta Edutech Student ERP - Content Database Canonical Schema
-- Target database: groott_o1_content (MySQL 8.0+ / MariaDB 10.6+)
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- ============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `migration` VARCHAR(191) NOT NULL UNIQUE,
  `batch` INT UNSIGNED NOT NULL,
  `checksum` CHAR(64) NOT NULL,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `curricula` (
  `id` VARCHAR(64) PRIMARY KEY,
  `external_uid` CHAR(36) NULL UNIQUE,
  `code` VARCHAR(64) NOT NULL UNIQUE,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `thumbnail_url` VARCHAR(255) NULL,
  `level` VARCHAR(64) NOT NULL DEFAULT '',
  `duration_weeks` INT NOT NULL DEFAULT 0,
  `batch_timing` VARCHAR(128) NOT NULL DEFAULT '',
  `instructor_name` VARCHAR(128) NOT NULL DEFAULT '',
  `instructor_title` VARCHAR(128) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `deleted_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_cur_status_created` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `curriculum_modules` (
  `id` VARCHAR(64) PRIMARY KEY,
  `external_uid` CHAR(36) NULL UNIQUE,
  `curriculum_id` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `subtitle` VARCHAR(255) NOT NULL DEFAULT '',
  `description` TEXT NULL,
  `display_order` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `deleted_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_cm_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curricula`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  INDEX `idx_cm_cur_status_order` (`curriculum_id`, `status`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `curriculum_lessons` (
  `id` VARCHAR(64) PRIMARY KEY,
  `external_uid` CHAR(36) NULL UNIQUE,
  `module_id` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `duration` VARCHAR(64) NOT NULL DEFAULT '',
  `notes_file` VARCHAR(255) NOT NULL DEFAULT '',
  `display_order` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `deleted_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_cl_module` FOREIGN KEY (`module_id`) REFERENCES `curriculum_modules`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  INDEX `idx_cl_mod_status_order` (`module_id`, `status`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `assignments` (
  `id` VARCHAR(64) PRIMARY KEY,
  `external_uid` CHAR(36) NULL UNIQUE,
  `course_id` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `module_title` VARCHAR(255) NOT NULL DEFAULT '',
  `instructions` TEXT NULL,
  `due_date` DATE NULL,
  `max_score` INT NOT NULL DEFAULT 100,
  `submission_mode` ENUM('both', 'file', 'link') NOT NULL DEFAULT 'both',
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `deleted_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_assign_curriculum` FOREIGN KEY (`course_id`) REFERENCES `curricula`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  INDEX `idx_assign_course_status_due` (`course_id`, `status`, `due_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `online_exams` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `external_uid` CHAR(36) NULL UNIQUE,
  `curriculum_id` VARCHAR(64) NULL,
  `course_code` VARCHAR(64) NOT NULL,
  `code` VARCHAR(40) NOT NULL UNIQUE,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT NULL,
  `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `total_marks` DECIMAL(6,2) NOT NULL DEFAULT 50.00,
  `passing_marks` DECIMAL(6,2) NOT NULL DEFAULT 20.00,
  `negative_marking` DECIMAL(4,2) NOT NULL DEFAULT 0.00,
  `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `rules_json` TEXT NULL,
  `starts_at` DATETIME NULL,
  `ends_at` DATETIME NULL,
  `status` ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'published',
  `deleted_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_oe_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curricula`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  INDEX `idx_oe_status_code` (`status`, `course_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `online_exam_questions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `exam_id` INT UNSIGNED NOT NULL,
  `question_order` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `question_text` TEXT NOT NULL,
  `options_json` TEXT NOT NULL,
  `correct_option` VARCHAR(8) NOT NULL,
  `marks` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
  `explanation` TEXT NULL,
  CONSTRAINT `fk_oeq_exam` FOREIGN KEY (`exam_id`) REFERENCES `online_exams`(`id`) ON DELETE CASCADE,
  INDEX `idx_oeq_exam_order` (`exam_id`, `question_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `career_openings` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `external_uid` CHAR(36) NULL UNIQUE,
  `company_name` VARCHAR(255) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `course_codes` VARCHAR(255) NOT NULL DEFAULT '',
  `employment_type` VARCHAR(128) NOT NULL DEFAULT '',
  `location` VARCHAR(255) NOT NULL DEFAULT '',
  `description` TEXT NOT NULL,
  `skills` VARCHAR(500) NOT NULL DEFAULT '',
  `application_url` VARCHAR(500) NULL,
  `application_email` VARCHAR(255) NULL,
  `deadline` DATE NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `deleted_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_co_status_deadline` (`status`, `deadline`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `company_projects` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `external_uid` CHAR(36) NULL UNIQUE,
  `company_name` VARCHAR(255) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `course_codes` VARCHAR(255) NOT NULL DEFAULT '',
  `project_type` VARCHAR(128) NOT NULL DEFAULT '',
  `location` VARCHAR(255) NOT NULL DEFAULT '',
  `description` TEXT NOT NULL,
  `skills` VARCHAR(500) NOT NULL DEFAULT '',
  `engagement` VARCHAR(255) NOT NULL DEFAULT '',
  `contact_url` VARCHAR(500) NULL,
  `contact_email` VARCHAR(255) NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `deleted_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_cp_status_created` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `portal_notices` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `external_uid` CHAR(36) NULL UNIQUE,
  `title` VARCHAR(255) NOT NULL,
  `category` VARCHAR(64) NOT NULL DEFAULT 'General',
  `content` TEXT NOT NULL,
  `is_urgent` TINYINT(1) NOT NULL DEFAULT 0,
  `published_by` VARCHAR(128) NOT NULL DEFAULT 'Staff',
  `deleted_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_pn_urgent_created` (`is_urgent`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `portal_settings` (
  `setting_key` VARCHAR(128) PRIMARY KEY,
  `setting_value` TEXT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
