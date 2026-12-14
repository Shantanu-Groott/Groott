-- ============================================================================
-- Kalavanta Edutech Student ERP - Remote Content DB Upgrade Script (phpMyAdmin)
-- Import / Run Step 1 of 2 inside database: `groott_o1_content`
-- Compatible with MySQL 8.0+ and MariaDB 10.6+ (idempotent, no ALTER DATABASE)
-- ============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Convert all existing content tables to utf8mb4_unicode_ci before adding FKs
ALTER TABLE `curricula` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `curriculum_modules` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `curriculum_lessons` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `assignments` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `career_openings` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `company_projects` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `portal_notices` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `portal_settings` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 2. Create missing tracking & online exam tables in Content DB
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `migration` VARCHAR(191) NOT NULL UNIQUE,
  `batch` INT UNSIGNED NOT NULL,
  `checksum` CHAR(64) NOT NULL,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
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

ALTER TABLE `online_exams` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `online_exam_questions` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 3. Remove any genuine orphan child rows before enforcing FKs
DELETE l FROM `curriculum_lessons` l
LEFT JOIN `curriculum_modules` m ON m.`id` = l.`module_id`
WHERE m.`id` IS NULL;

DELETE m FROM `curriculum_modules` m
LEFT JOIN `curricula` c ON c.`id` = m.`curriculum_id`
WHERE c.`id` IS NULL;

DELETE a FROM `assignments` a
LEFT JOIN `curricula` c ON c.`id` = a.`course_id`
WHERE c.`id` IS NULL;

UPDATE `online_exams` e
LEFT JOIN `curricula` c ON c.`id` = e.`curriculum_id`
SET e.`curriculum_id` = NULL
WHERE e.`curriculum_id` IS NOT NULL AND c.`id` IS NULL;

DELETE q FROM `online_exam_questions` q
LEFT JOIN `online_exams` e ON e.`id` = q.`exam_id`
WHERE e.`id` IS NULL;

-- 4. Enforce Foreign Keys (only if equivalent FK does not already exist)
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curriculum_modules' AND COLUMN_NAME = 'curriculum_id' AND REFERENCED_TABLE_NAME = 'curricula') = 0,
  'ALTER TABLE `curriculum_modules` ADD CONSTRAINT `fk_cm_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curricula`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curriculum_lessons' AND COLUMN_NAME = 'module_id' AND REFERENCED_TABLE_NAME = 'curriculum_modules') = 0,
  'ALTER TABLE `curriculum_lessons` ADD CONSTRAINT `fk_cl_module` FOREIGN KEY (`module_id`) REFERENCES `curriculum_modules`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assignments' AND COLUMN_NAME = 'course_id' AND REFERENCED_TABLE_NAME = 'curricula') = 0,
  'ALTER TABLE `assignments` ADD CONSTRAINT `fk_assign_curriculum` FOREIGN KEY (`course_id`) REFERENCES `curricula`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'online_exams' AND COLUMN_NAME = 'curriculum_id' AND REFERENCED_TABLE_NAME = 'curricula') = 0,
  'ALTER TABLE `online_exams` ADD CONSTRAINT `fk_oe_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curricula`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'online_exam_questions' AND COLUMN_NAME = 'exam_id' AND REFERENCED_TABLE_NAME = 'online_exams') = 0,
  'ALTER TABLE `online_exam_questions` ADD CONSTRAINT `fk_oeq_exam` FOREIGN KEY (`exam_id`) REFERENCES `online_exams`(`id`) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Add external_uid, deleted_at, and assignments.submission_mode if missing
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curricula' AND COLUMN_NAME='external_uid')=0, 'ALTER TABLE `curricula` ADD COLUMN `external_uid` CHAR(36) NULL AFTER `id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curricula' AND COLUMN_NAME='deleted_at')=0, 'ALTER TABLE `curricula` ADD COLUMN `deleted_at` DATETIME NULL AFTER `status`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curriculum_modules' AND COLUMN_NAME='external_uid')=0, 'ALTER TABLE `curriculum_modules` ADD COLUMN `external_uid` CHAR(36) NULL AFTER `id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curriculum_modules' AND COLUMN_NAME='deleted_at')=0, 'ALTER TABLE `curriculum_modules` ADD COLUMN `deleted_at` DATETIME NULL AFTER `status`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curriculum_lessons' AND COLUMN_NAME='external_uid')=0, 'ALTER TABLE `curriculum_lessons` ADD COLUMN `external_uid` CHAR(36) NULL AFTER `id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curriculum_lessons' AND COLUMN_NAME='deleted_at')=0, 'ALTER TABLE `curriculum_lessons` ADD COLUMN `deleted_at` DATETIME NULL AFTER `status`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assignments' AND COLUMN_NAME='external_uid')=0, 'ALTER TABLE `assignments` ADD COLUMN `external_uid` CHAR(36) NULL AFTER `id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assignments' AND COLUMN_NAME='submission_mode')=0, "ALTER TABLE `assignments` ADD COLUMN `submission_mode` ENUM('both','file','link') NOT NULL DEFAULT 'both' AFTER `max_score`", 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assignments' AND COLUMN_NAME='deleted_at')=0, 'ALTER TABLE `assignments` ADD COLUMN `deleted_at` DATETIME NULL AFTER `status`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='career_openings' AND COLUMN_NAME='external_uid')=0, 'ALTER TABLE `career_openings` ADD COLUMN `external_uid` CHAR(36) NULL AFTER `id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='career_openings' AND COLUMN_NAME='deleted_at')=0, 'ALTER TABLE `career_openings` ADD COLUMN `deleted_at` DATETIME NULL AFTER `status`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='company_projects' AND COLUMN_NAME='external_uid')=0, 'ALTER TABLE `company_projects` ADD COLUMN `external_uid` CHAR(36) NULL AFTER `id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='company_projects' AND COLUMN_NAME='deleted_at')=0, 'ALTER TABLE `company_projects` ADD COLUMN `deleted_at` DATETIME NULL AFTER `status`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='portal_notices' AND COLUMN_NAME='external_uid')=0, 'ALTER TABLE `portal_notices` ADD COLUMN `external_uid` CHAR(36) NULL AFTER `id`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='portal_notices' AND COLUMN_NAME='deleted_at')=0, 'ALTER TABLE `portal_notices` ADD COLUMN `deleted_at` DATETIME NULL AFTER `published_by`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. Populate UUID external_uid values for all existing rows
UPDATE `curricula` SET `external_uid` = LOWER(UUID()) WHERE `external_uid` IS NULL OR `external_uid` = '';
UPDATE `curriculum_modules` SET `external_uid` = LOWER(UUID()) WHERE `external_uid` IS NULL OR `external_uid` = '';
UPDATE `curriculum_lessons` SET `external_uid` = LOWER(UUID()) WHERE `external_uid` IS NULL OR `external_uid` = '';
UPDATE `assignments` SET `external_uid` = LOWER(UUID()) WHERE `external_uid` IS NULL OR `external_uid` = '';
UPDATE `online_exams` SET `external_uid` = LOWER(UUID()) WHERE `external_uid` IS NULL OR `external_uid` = '';
UPDATE `career_openings` SET `external_uid` = LOWER(UUID()) WHERE `external_uid` IS NULL OR `external_uid` = '';
UPDATE `company_projects` SET `external_uid` = LOWER(UUID()) WHERE `external_uid` IS NULL OR `external_uid` = '';
UPDATE `portal_notices` SET `external_uid` = LOWER(UUID()) WHERE `external_uid` IS NULL OR `external_uid` = '';

-- 7. Unique & performance composite indexes
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curricula' AND INDEX_NAME='uniq_curricula_external_uid')=0, 'ALTER TABLE `curricula` ADD UNIQUE INDEX `uniq_curricula_external_uid` (`external_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curricula' AND INDEX_NAME='uniq_cur_code')=0, 'ALTER TABLE `curricula` ADD UNIQUE INDEX `uniq_cur_code` (`code`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curricula' AND INDEX_NAME='idx_cur_status_created')=0, 'ALTER TABLE `curricula` ADD INDEX `idx_cur_status_created` (`status`, `created_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curriculum_modules' AND INDEX_NAME='uniq_curriculum_modules_external_uid')=0, 'ALTER TABLE `curriculum_modules` ADD UNIQUE INDEX `uniq_curriculum_modules_external_uid` (`external_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curriculum_modules' AND INDEX_NAME='idx_cm_cur_status_order')=0, 'ALTER TABLE `curriculum_modules` ADD INDEX `idx_cm_cur_status_order` (`curriculum_id`, `status`, `display_order`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curriculum_lessons' AND INDEX_NAME='uniq_curriculum_lessons_external_uid')=0, 'ALTER TABLE `curriculum_lessons` ADD UNIQUE INDEX `uniq_curriculum_lessons_external_uid` (`external_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curriculum_lessons' AND INDEX_NAME='idx_cl_mod_status_order')=0, 'ALTER TABLE `curriculum_lessons` ADD INDEX `idx_cl_mod_status_order` (`module_id`, `status`, `display_order`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assignments' AND INDEX_NAME='uniq_assignments_external_uid')=0, 'ALTER TABLE `assignments` ADD UNIQUE INDEX `uniq_assignments_external_uid` (`external_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='assignments' AND INDEX_NAME='idx_assign_course_status_due')=0, 'ALTER TABLE `assignments` ADD INDEX `idx_assign_course_status_due` (`course_id`, `status`, `due_date`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='career_openings' AND INDEX_NAME='uniq_career_openings_external_uid')=0, 'ALTER TABLE `career_openings` ADD UNIQUE INDEX `uniq_career_openings_external_uid` (`external_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='career_openings' AND INDEX_NAME='idx_co_status_deadline')=0, 'ALTER TABLE `career_openings` ADD INDEX `idx_co_status_deadline` (`status`, `deadline`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='company_projects' AND INDEX_NAME='uniq_company_projects_external_uid')=0, 'ALTER TABLE `company_projects` ADD UNIQUE INDEX `uniq_company_projects_external_uid` (`external_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='company_projects' AND INDEX_NAME='idx_cp_status_created')=0, 'ALTER TABLE `company_projects` ADD INDEX `idx_cp_status_created` (`status`, `created_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='portal_notices' AND INDEX_NAME='uniq_portal_notices_external_uid')=0, 'ALTER TABLE `portal_notices` ADD UNIQUE INDEX `uniq_portal_notices_external_uid` (`external_uid`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='portal_notices' AND INDEX_NAME='idx_pn_urgent_created')=0, 'ALTER TABLE `portal_notices` ADD INDEX `idx_pn_urgent_created` (`is_urgent`, `created_at`)', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 8. Add CMS course thumbnails & configurable grading/achievement policy settings
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curricula' AND COLUMN_NAME='thumbnail_url')=0, 'ALTER TABLE `curricula` ADD COLUMN `thumbnail_url` VARCHAR(255) NULL AFTER `description`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `curricula` SET `thumbnail_url` = '/assets/img/course-network.png' WHERE UPPER(`code`) = 'CYB-401' AND (`thumbnail_url` IS NULL OR `thumbnail_url` = '');
UPDATE `curricula` SET `thumbnail_url` = '/assets/img/course-hacking.png' WHERE UPPER(`code`) = 'DSC-402' AND (`thumbnail_url` IS NULL OR `thumbnail_url` = '');
UPDATE `curricula` SET `thumbnail_url` = '/assets/img/course-crypto.png' WHERE UPPER(`code`) = 'OPS-403' AND (`thumbnail_url` IS NULL OR `thumbnail_url` = '');
UPDATE `curricula` SET `thumbnail_url` = '/assets/img/course-incident.png' WHERE UPPER(`code`) = 'FLT-404' AND (`thumbnail_url` IS NULL OR `thumbnail_url` = '');

INSERT IGNORE INTO `portal_settings` (`setting_key`, `setting_value`) VALUES
  ('grading_scheme', '{"grades":[{"min":90,"grade":"A+","status":"Excellent","bucket":"90_100"},{"min":85,"grade":"A","status":"Good","bucket":"80_90"},{"min":80,"grade":"A-","status":"Good","bucket":"80_90"},{"min":75,"grade":"B+","status":"Passed","bucket":"70_80"},{"min":70,"grade":"B","status":"Passed","bucket":"70_80"},{"min":0,"grade":"C","status":"Needs Review","bucket":"under_70"}],"buckets":[{"key":"90_100","label":"90% \u2013 100%","color":"#2d6a4f"},{"key":"80_90","label":"80% \u2013 90%","color":"#52b788"},{"key":"70_80","label":"70% \u2013 80%","color":"#f59e0b"},{"key":"under_70","label":"< 70%","color":"#dc2626"}]}'),
  ('achievement_policies', '{"consistent_scholar":{"enabled":true,"min_attendance_pct":75,"title":"Consistent Scholar","category":"Attendance","icon":"shield","badge_color":"#1c4b32","badge_bg":"#d7e8db","status":"Verified Record"},"honor_roll":{"enabled":true,"min_avg_pct":85,"title":"Dean''s Honor Roll","category":"Academic Excellence","icon":"trophy","badge_color":"#744210","badge_bg":"#fef3c7","status":"Academic Award"},"track_specialist":{"enabled":true,"min_enrolled_courses":1,"title":"Track Specialist","icon":"key","badge_color":"#2d6a4f","badge_bg":"#e2ece4","status":"Active Enrollment"},"subject_distinction":{"enabled":true,"min_score_pct":90,"icon":"target","badge_color":"#1b4332","badge_bg":"#d8f3dc","status":"Verified Score"}}');

-- 9. Record applied migrations in schema_migrations
INSERT IGNORE INTO `schema_migrations` (`migration`, `batch`, `checksum`) VALUES
  ('2026_12_11_000001_baseline_content_schema.php', 1, 'b24b21f79d448f8400ceda1c96e793d0d3166974dd2aa5d083bd9f3e13038c25'),
  ('2026_12_11_000002_standardize_collations_and_add_foreign_keys.php', 1, '6ab3dc528d85127bcda1419013ed679193f7428923c7475d1ddaa0975eeebb5a'),
  ('2026_12_11_000003_add_external_uids_soft_delete_and_indexes.php', 1, '8537f82ff1d1e20487c383b716a5218cf99db94e02ff2796452a3b63ea055e54'),
  ('2026_12_11_000004_deduplicate_online_exam_question_fks.php', 1, '94e6488f370afa244b989b95d23270f708372e8782c4e645c7192af43c0e41d2'),
  ('2026_12_14_000001_add_thumbnails_settings_and_policies.php', 1, 'd90d1c105babb4a7a6c2f21551c9aeecf88d01935895904155fedc6c691ebce3');

SET FOREIGN_KEY_CHECKS = 1;
