-- ============================================================================
-- Kalavanta Edutech Student ERP - Remote Database Sync Migration
-- Run this SQL inside the `groott_o1_student` database (phpMyAdmin / MySQL)
-- Safe to run on MySQL 8.0+ and MariaDB 10.6+
-- ============================================================================

-- 1. Create `student_enrollments` (replaces session-based course tracking)
CREATE TABLE IF NOT EXISTS `student_enrollments` (
  `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `status` ENUM('enrolled','completed','dropped') NOT NULL DEFAULT 'enrolled',
  `progress_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `enrolled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_se_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_se_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_student_subject` (`student_id`, `subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Create `student_lesson_progress` (persists per-lesson completion status)
CREATE TABLE IF NOT EXISTS `student_lesson_progress` (
  `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_code` VARCHAR(20) NOT NULL,
  `lesson_code` VARCHAR(80) NOT NULL,
  `status` ENUM('not_started','in_progress','completed') NOT NULL DEFAULT 'not_started',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_slp_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_student_lesson` (`student_id`, `subject_code`, `lesson_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Create `job_applications` (persists Openings "Apply Now" submissions)
CREATE TABLE IF NOT EXISTS `job_applications` (
  `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  `job_opening_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `applicant_email` VARCHAR(190) NOT NULL,
  `portfolio_url` VARCHAR(255) NULL,
  `cover_note` TEXT NULL,
  `status` ENUM('submitted','shortlisted','rejected','withdrawn') NOT NULL DEFAULT 'submitted',
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ja_opening` FOREIGN KEY (`job_opening_id`) REFERENCES `job_openings`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ja_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_job_student` (`job_opening_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Create `project_applications` (persists Projects "Join Project" requests)
CREATE TABLE IF NOT EXISTS `project_applications` (
  `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `collaboration_mode` ENUM('solo','pair','team') NOT NULL DEFAULT 'solo',
  `repo_url` VARCHAR(255) NULL,
  `statement` TEXT NULL,
  `status` ENUM('pending','approved','completed','rejected') NOT NULL DEFAULT 'pending',
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_pa_project` FOREIGN KEY (`project_id`) REFERENCES `student_projects`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pa_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_project_student` (`project_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Add Student Profile fields to `students` table
-- (Skip any column below if it already exists in `students`)
ALTER TABLE `students`
  ADD COLUMN `track_enrolled` VARCHAR(100) NULL DEFAULT 'Cyber Security' AFTER `guardian_phone`,
  ADD COLUMN `bio` TEXT NULL AFTER `track_enrolled`,
  ADD COLUMN `github_url` VARCHAR(255) NULL AFTER `bio`,
  ADD COLUMN `linkedin_url` VARCHAR(255) NULL AFTER `github_url`;

-- 6. Populate initial profile details for Student ID 1 (if currently empty)
UPDATE `students`
SET
  `track_enrolled` = COALESCE(`track_enrolled`, 'Cyber Security'),
  `bio` = COALESCE(`bio`, 'Passionate cybersecurity undergraduate and ethical hacking student specializing in network defense, automated vulnerability discovery, and digital forensics.'),
  `github_url` = COALESCE(`github_url`, 'https://github.com/Shantanu-Groott'),
  `linkedin_url` = COALESCE(`linkedin_url`, 'https://linkedin.com/in/shantanu')
WHERE `id` = 1;

-- 7. Seed initial enrolled Cybersecurity courses for existing student(s)
INSERT IGNORE INTO `student_enrollments` (`student_id`, `subject_id`, `status`, `progress_pct`)
SELECT st.`id`, sub.`id`, 'enrolled',
       CASE sub.`code`
           WHEN 'CYB301' THEN 67
           WHEN 'CYB302' THEN 50
           WHEN 'CYB303' THEN 75
           WHEN 'CYB304' THEN 33
           ELSE 0
       END
FROM `students` st
JOIN `subjects` sub ON sub.`code` IN ('CYB301', 'CYB302', 'CYB303', 'CYB304');
