-- ============================================================================
-- Kalavanta Edutech Student ERP - Student Database Canonical Schema
-- Target database: groott_o1_student (MySQL 8.0+ / MariaDB 10.6+)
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

-- 1. Users & Authentication
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `email` VARCHAR(190) NOT NULL UNIQUE,
  `username` VARCHAR(60) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(20) NULL,
  `status` ENUM('active', 'suspended', 'pending') NOT NULL DEFAULT 'active',
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `failed_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL,
  `last_login_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Database-Backed Sessions
CREATE TABLE IF NOT EXISTS `sessions` (
  `id` VARCHAR(128) PRIMARY KEY,
  `user_id` INT UNSIGNED NULL,
  `data` MEDIUMTEXT NOT NULL,
  `ip_address` VARCHAR(45) NULL,
  `user_agent` VARCHAR(255) NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  INDEX `idx_sessions_user` (`user_id`),
  INDEX `idx_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Password Resets (Strict 15-min TTL, One-Time Token Hashes)
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_token_hash` (`token_hash`),
  INDEX `idx_pw_reset_user_exp` (`user_id`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Login Attempts (Brute-Force Rate Limiting with HMAC Identifiers)
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `identifier` VARCHAR(190) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `success` TINYINT(1) NOT NULL,
  `attempted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_identifier_time` (`identifier`, `attempted_at`),
  INDEX `idx_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Academic Structure
CREATE TABLE IF NOT EXISTS `academic_years` (
  `id` SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `label` VARCHAR(20) NOT NULL UNIQUE,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `is_current` TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `departments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL UNIQUE,
  `code` VARCHAR(10) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `classes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `department_id` INT UNSIGNED NOT NULL,
  `academic_year_id` SMALLINT UNSIGNED NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `division` VARCHAR(10) NULL,
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`),
  FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`),
  UNIQUE KEY `uniq_class` (`department_id`, `academic_year_id`, `name`, `division`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subjects` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `department_id` INT UNSIGNED NOT NULL,
  `code` VARCHAR(64) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `credits` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `instructor_name` VARCHAR(120) NOT NULL DEFAULT 'Faculty Instructor',
  `instructor_title` VARCHAR(80) NOT NULL DEFAULT 'Course Mentor',
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Student Profiles
CREATE TABLE IF NOT EXISTS `students` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL UNIQUE,
  `roll_no` VARCHAR(30) NOT NULL UNIQUE,
  `class_id` INT UNSIGNED NOT NULL,
  `dob` DATE NULL,
  `guardian_name` VARCHAR(120) NULL,
  `guardian_phone` VARCHAR(20) NULL,
  `track_enrolled` VARCHAR(100) NULL DEFAULT 'Cyber Security',
  `bio` TEXT NULL,
  `github_url` VARCHAR(255) NULL,
  `linkedin_url` VARCHAR(255) NULL,
  `admitted_on` DATE NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Course Enrollments & Lesson Progress (Cross-DB linked via content_uid + subject code)
CREATE TABLE IF NOT EXISTS `student_enrollments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `verified_fee_id` INT UNSIGNED NULL,
  `content_uid` CHAR(36) NULL,
  `course_title_snapshot` VARCHAR(180) NULL,
  `status` ENUM('enrolled', 'completed', 'dropped') NOT NULL DEFAULT 'enrolled',
  `progress_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_accessed_at` DATETIME NULL,
  `enrolled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`verified_fee_id`) REFERENCES `fees`(`id`) ON DELETE SET NULL,
  UNIQUE KEY `uniq_student_subject` (`student_id`, `subject_id`),
  INDEX `idx_se_student_status` (`student_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_lesson_progress` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_code` VARCHAR(64) NOT NULL,
  `lesson_code` VARCHAR(80) NOT NULL,
  `content_uid` CHAR(36) NULL,
  `status` ENUM('not_started', 'in_progress', 'completed') NOT NULL DEFAULT 'not_started',
  `time_spent_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_studied_at` DATETIME NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_student_lesson` (`student_id`, `subject_code`, `lesson_code`),
  INDEX `idx_slp_student_subject` (`student_id`, `subject_code`),
  INDEX `idx_slp_student_studied` (`student_id`, `last_studied_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Attendance Records
CREATE TABLE IF NOT EXISTS `attendance` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `date` DATE NOT NULL,
  `status` ENUM('present', 'absent', 'late', 'excused') NOT NULL,
  `remarks` VARCHAR(150) NULL,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_attendance_student_subj_date` (`student_id`, `subject_id`, `date`),
  INDEX `idx_attendance_student_subj_date` (`student_id`, `subject_id`, `date`),
  INDEX `idx_attendance_student_date` (`student_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Offline/Term Exams & Marks
CREATE TABLE IF NOT EXISTS `exams` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `class_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `exam_date` DATE NULL,
  FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE,
  INDEX `idx_exams_class_date` (`class_id`, `exam_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `marks` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `exam_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `marks_obtained` DECIMAL(5,2) NOT NULL,
  `max_marks` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
  FOREIGN KEY (`exam_id`) REFERENCES `exams`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`),
  UNIQUE KEY `uniq_mark_entry` (`exam_id`, `student_id`, `subject_id`),
  INDEX `idx_marks_student_subject` (`student_id`, `subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Assignment Submissions (Cross-DB linked to content.assignments with snapshots)
CREATE TABLE IF NOT EXISTS `assessment_submissions` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `assignment_id` VARCHAR(64) NOT NULL,
  `content_uid` CHAR(36) NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `course_code` VARCHAR(64) NULL,
  `assignment_title_snapshot` VARCHAR(255) NULL,
  `max_score_snapshot` INT NULL,
  `due_date_snapshot` DATE NULL,
  `file_name` VARCHAR(255) NULL,
  `file_mime` VARCHAR(120) NULL,
  `file_size` INT UNSIGNED NULL,
  `storage_path` VARCHAR(255) NULL,
  `github_url` VARCHAR(512) NULL,
  `comments` TEXT NULL,
  `submitted_at` DATETIME NULL,
  `status` ENUM('submitted', 'graded', 'resubmit_requested') NOT NULL DEFAULT 'submitted',
  `score` INT NULL,
  `grade` VARCHAR(16) NULL,
  `feedback` TEXT NULL,
  `graded_by` VARCHAR(128) NULL,
  `graded_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_as_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_as_assign_student` (`assignment_id`, `student_id`),
  INDEX `idx_as_student_submitted` (`student_id`, `submitted_at`),
  INDEX `idx_as_content_uid` (`content_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Online Exam Attempts (Cross-DB linked to content.online_exams with immutable attempt snapshots)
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

-- 12. Fees & Verified Payment Submissions
CREATE TABLE IF NOT EXISTS `fees` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NULL,
  `title` VARCHAR(120) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `due_date` DATE NOT NULL,
  `status` ENUM('unpaid', 'partial', 'paid') NOT NULL DEFAULT 'unpaid',
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE SET NULL,
  INDEX `idx_fees_student_status_due` (`student_id`, `status`, `due_date`),
  INDEX `idx_fees_student_subject` (`student_id`, `subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fee_payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `fee_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `method` VARCHAR(30) NOT NULL,
  `txn_ref` VARCHAR(80) NULL,
  `status` ENUM('pending_verification', 'verified', 'rejected') NOT NULL DEFAULT 'verified',
  `verified_by` VARCHAR(120) NULL,
  `verified_at` DATETIME NULL,
  `notes` VARCHAR(255) NULL,
  `paid_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`fee_id`) REFERENCES `fees`(`id`) ON DELETE CASCADE,
  INDEX `idx_fp_fee_status` (`fee_id`, `status`),
  INDEX `idx_fp_paid_at` (`paid_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Student Announcements, Certificates & Live Labs
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `author_id` INT UNSIGNED NULL,
  `audience` ENUM('all', 'students') NOT NULL DEFAULT 'students',
  `category` VARCHAR(64) NOT NULL DEFAULT 'Academic',
  `is_urgent` TINYINT(1) NOT NULL DEFAULT 0,
  `title` VARCHAR(180) NOT NULL,
  `body` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_ann_audience_created` (`audience`, `created_at`)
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

CREATE TABLE IF NOT EXISTS `live_classes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(180) NOT NULL,
  `subject_id` INT UNSIGNED NULL,
  `class_id` INT UNSIGNED NULL,
  `room_code` VARCHAR(40) NOT NULL DEFAULT 'SEC-LAB-804',
  `meeting_url` VARCHAR(255) NOT NULL,
  `scheduled_at` DATETIME NOT NULL,
  `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  `status` ENUM('live', 'scheduled', 'completed') NOT NULL DEFAULT 'scheduled',
  `presenter_name` VARCHAR(120) NOT NULL DEFAULT 'Faculty Mentor',
  `description` TEXT NULL,
  `prerequisites` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE SET NULL,
  INDEX `idx_lc_status_sched` (`status`, `scheduled_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Career Openings & Project Applications (Cross-DB linked to content.career_openings / company_projects)
CREATE TABLE IF NOT EXISTS `job_applications` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_opening_id` BIGINT UNSIGNED NOT NULL,
  `content_uid` CHAR(36) NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `opening_title_snapshot` VARCHAR(255) NULL,
  `company_name_snapshot` VARCHAR(255) NULL,
  `employment_type_snapshot` VARCHAR(128) NULL,
  `location_snapshot` VARCHAR(255) NULL,
  `applicant_email` VARCHAR(190) NOT NULL,
  `portfolio_url` VARCHAR(255) NULL,
  `cover_note` TEXT NULL,
  `status` ENUM('submitted', 'shortlisted', 'rejected', 'withdrawn') NOT NULL DEFAULT 'submitted',
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_job_student` (`job_opening_id`, `student_id`),
  INDEX `idx_ja_student_applied` (`student_id`, `applied_at`),
  INDEX `idx_ja_content_uid` (`content_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `project_applications` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `project_id` BIGINT UNSIGNED NOT NULL,
  `content_uid` CHAR(36) NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `project_title_snapshot` VARCHAR(255) NULL,
  `company_name_snapshot` VARCHAR(255) NULL,
  `project_type_snapshot` VARCHAR(128) NULL,
  `engagement_snapshot` VARCHAR(255) NULL,
  `collaboration_mode` ENUM('solo', 'pair', 'team') NOT NULL DEFAULT 'solo',
  `repo_url` VARCHAR(255) NULL,
  `statement` TEXT NULL,
  `status` ENUM('pending', 'approved', 'completed', 'rejected') NOT NULL DEFAULT 'pending',
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uniq_project_student` (`project_id`, `student_id`),
  INDEX `idx_pa_student_applied` (`student_id`, `applied_at`),
  INDEX `idx_pa_content_uid` (`content_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Security Audit Logs
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity` VARCHAR(60) NULL,
  `entity_id` INT UNSIGNED NULL,
  `meta` JSON NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_audit_user` (`user_id`),
  INDEX `idx_audit_action_created` (`action`, `created_at`),
  INDEX `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
