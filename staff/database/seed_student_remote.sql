-- ============================================================================
-- Kalavanta Edutech ERP — Student Database Seed (groott_o1_student)
-- Compatible with MySQL 8.0+ and MariaDB (phpMyAdmin SQL / Import tab).
-- Safe to run on an empty database OR an existing groott_o1_student database:
--   - Does NOT alter any existing table structure
--   - Uses utf8mb4_unicode_ci for MariaDB compatibility
--   - Idempotent inserts (no duplicate rows if run multiple times)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `academic_years` (
  `id` SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `label` VARCHAR(20) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `is_current` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `label` (`label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `departments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `code` VARCHAR(10) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `classes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `department_id` INT UNSIGNED NOT NULL,
  `academic_year_id` SMALLINT UNSIGNED NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `division` VARCHAR(10) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `department_id` (`department_id`, `academic_year_id`, `name`, `division`),
  KEY `academic_year_id` (`academic_year_id`),
  CONSTRAINT `classes_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`),
  CONSTRAINT `classes_ibfk_2` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `department_id` INT UNSIGNED NOT NULL,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `credits` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `instructor_name` VARCHAR(120) NOT NULL DEFAULT 'Arif',
  `instructor_title` VARCHAR(80) NOT NULL DEFAULT 'Lead Instructor',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `department_id` (`department_id`),
  CONSTRAINT `subjects_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(190) NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(20) NULL,
  `status` ENUM('active','suspended','pending') NOT NULL DEFAULT 'active',
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `failed_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL,
  `last_login_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `students` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `roll_no` VARCHAR(30) NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `dob` DATE NULL,
  `guardian_name` VARCHAR(120) NULL,
  `guardian_phone` VARCHAR(20) NULL,
  `track_enrolled` VARCHAR(100) NULL DEFAULT 'Cybersecurity',
  `bio` TEXT NULL,
  `github_url` VARCHAR(255) NULL,
  `linkedin_url` VARCHAR(255) NULL,
  `admitted_on` DATE NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  UNIQUE KEY `roll_no` (`roll_no`),
  KEY `class_id` (`class_id`),
  CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `students_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_enrollments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `status` ENUM('enrolled','completed','dropped') NOT NULL DEFAULT 'enrolled',
  `progress_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `enrolled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_id` (`student_id`, `subject_id`),
  KEY `subject_id` (`subject_id`),
  CONSTRAINT `student_enrollments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `student_enrollments_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attendance` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `date` DATE NOT NULL,
  `status` ENUM('present','absent','late','excused') NOT NULL,
  `remarks` VARCHAR(150) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_id` (`student_id`, `subject_id`, `date`),
  KEY `subject_id` (`subject_id`),
  CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `exams` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `class_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `exam_date` DATE NULL,
  PRIMARY KEY (`id`),
  KEY `class_id` (`class_id`),
  CONSTRAINT `exams_ibfk_1` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `marks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `marks_obtained` DECIMAL(5,2) NOT NULL,
  `max_marks` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `exam_id` (`exam_id`, `student_id`, `subject_id`),
  KEY `student_id` (`student_id`),
  KEY `subject_id` (`subject_id`),
  CONSTRAINT `marks_ibfk_1` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE CASCADE,
  CONSTRAINT `marks_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `marks_ibfk_3` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `live_classes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(180) NOT NULL,
  `subject_id` INT UNSIGNED NULL,
  `class_id` INT UNSIGNED NULL,
  `room_code` VARCHAR(40) NOT NULL DEFAULT 'SEC-LAB-804',
  `meeting_url` VARCHAR(255) NOT NULL,
  `scheduled_at` DATETIME NOT NULL,
  `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  `status` ENUM('live','scheduled','completed') NOT NULL DEFAULT 'scheduled',
  `presenter_name` VARCHAR(120) NOT NULL DEFAULT 'Arif',
  `description` TEXT NULL,
  `prerequisites` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `subject_id` (`subject_id`),
  KEY `class_id` (`class_id`),
  CONSTRAINT `live_classes_ibfk_1` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE SET NULL,
  CONSTRAINT `live_classes_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fees` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `due_date` DATE NOT NULL,
  `status` ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  PRIMARY KEY (`id`),
  KEY `student_id` (`student_id`),
  CONSTRAINT `fees_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fee_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `fee_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `method` VARCHAR(30) NOT NULL,
  `txn_ref` VARCHAR(80) NULL,
  `paid_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fee_id` (`fee_id`),
  CONSTRAINT `fee_payments_ibfk_1` FOREIGN KEY (`fee_id`) REFERENCES `fees` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `announcements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `author_id` INT UNSIGNED NULL,
  `audience` ENUM('all','students') NOT NULL DEFAULT 'students',
  `title` VARCHAR(180) NOT NULL,
  `body` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `assessment_submissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `assignment_id` VARCHAR(64) NOT NULL,
  `student_id` VARCHAR(64) NOT NULL,
  `file_name` VARCHAR(255) NULL,
  `github_url` VARCHAR(512) NULL,
  `comments` TEXT NULL,
  `submitted_at` DATETIME NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'submitted',
  `score` INT NULL,
  `grade` VARCHAR(16) NULL,
  `feedback` TEXT NULL,
  `graded_by` VARCHAR(128) NULL,
  `graded_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- 1. Academic Year & Departments
-- ============================================================================
INSERT INTO `academic_years` (`label`, `start_date`, `end_date`, `is_current`)
VALUES ('2026-27', '2026-07-01', '2027-06-30', 1)
ON DUPLICATE KEY UPDATE
  `start_date` = VALUES(`start_date`),
  `end_date` = VALUES(`end_date`),
  `is_current` = VALUES(`is_current`);

SET @ay_id := (SELECT `id` FROM `academic_years` WHERE `label` = '2026-27' LIMIT 1);

INSERT INTO `departments` (`name`, `code`)
VALUES
  ('Cybersecurity', 'CYB'),
  ('Computer Engineering', 'COMP'),
  ('Information Technology', 'IT')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

SET @dept_cyb  := (SELECT `id` FROM `departments` WHERE `code` = 'CYB' LIMIT 1);
SET @dept_comp := (SELECT `id` FROM `departments` WHERE `code` = 'COMP' LIMIT 1);

-- ============================================================================
-- 2. Batches / Classes
-- ============================================================================
INSERT IGNORE INTO `classes` (`department_id`, `academic_year_id`, `name`, `division`)
VALUES
  (@dept_cyb,  @ay_id, 'Cybersecurity Cohort', 'A'),
  (@dept_cyb,  @ay_id, 'Cybersecurity Cohort', 'B'),
  (@dept_comp, @ay_id, 'TE Computer', 'A');

SET @cls_cyb_a := (SELECT `id` FROM `classes` WHERE `department_id` = @dept_cyb AND `academic_year_id` = @ay_id AND `name` = 'Cybersecurity Cohort' AND `division` = 'A' LIMIT 1);
SET @cls_cyb_b := (SELECT `id` FROM `classes` WHERE `department_id` = @dept_cyb AND `academic_year_id` = @ay_id AND `name` = 'Cybersecurity Cohort' AND `division` = 'B' LIMIT 1);

-- ============================================================================
-- 3. Subjects (CYB-401 matches groott_o1_content.curricula.code = 'CYB-401')
-- ============================================================================
INSERT INTO `subjects` (`department_id`, `code`, `name`, `credits`, `instructor_name`, `instructor_title`)
VALUES
  (@dept_cyb, 'CYB-401', 'Cybersecurity', 6, 'Arif', 'Lead Instructor'),
  (@dept_cyb, 'CYB-101', 'Networking & Security Fundamentals', 4, 'Arif', 'Lead Instructor'),
  (@dept_cyb, 'CYB-201', 'Red Teaming & Penetration Testing', 4, 'Arif', 'Lead Instructor'),
  (@dept_cyb, 'CYB-301', 'Blue Teaming & SOC Operations', 4, 'Arif', 'Lead Instructor'),
  (@dept_cyb, 'CYB-402', 'Digital Forensics & Incident Investigation', 4, 'Arif', 'Lead Instructor')
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `credits` = VALUES(`credits`),
  `instructor_name` = VALUES(`instructor_name`),
  `instructor_title` = VALUES(`instructor_title`);

SET @sub_cyb401 := (SELECT `id` FROM `subjects` WHERE `code` = 'CYB-401' LIMIT 1);
SET @sub_cyb101 := (SELECT `id` FROM `subjects` WHERE `code` = 'CYB-101' LIMIT 1);

-- ============================================================================
-- 4. Sample Student Users (Default password for both: Student@2026)
-- ============================================================================
INSERT INTO `users` (`email`, `username`, `password_hash`, `full_name`, `phone`, `status`, `must_change_password`)
VALUES
  ('shantanu@erp.local', 'shantanu', '$2y$10$.DN4.7SsnQwV8PGts0RJe.GmKkOA721awu.C8xUsAOxsHPqX2QaxO', 'Shantanu', '+91 98200 11001', 'active', 0),
  ('rohan@erp.local',    'rohan',    '$2y$10$.DN4.7SsnQwV8PGts0RJe.GmKkOA721awu.C8xUsAOxsHPqX2QaxO', 'Rohan Kulkarni', '+91 98200 11002', 'active', 0),
  ('ananya@erp.local',   'ananya',   '$2y$10$.DN4.7SsnQwV8PGts0RJe.GmKkOA721awu.C8xUsAOxsHPqX2QaxO', 'Ananya Deshmukh', '+91 98200 11003', 'active', 0)
ON DUPLICATE KEY UPDATE
  `full_name` = VALUES(`full_name`),
  `status` = 'active';

SET @u_shantanu := (SELECT `id` FROM `users` WHERE `email` = 'shantanu@erp.local' LIMIT 1);
SET @u_rohan    := (SELECT `id` FROM `users` WHERE `email` = 'rohan@erp.local' LIMIT 1);
SET @u_ananya   := (SELECT `id` FROM `users` WHERE `email` = 'ananya@erp.local' LIMIT 1);

INSERT IGNORE INTO `students` (`user_id`, `roll_no`, `class_id`, `dob`, `guardian_name`, `guardian_phone`, `track_enrolled`, `admitted_on`)
VALUES
  (@u_shantanu, 'CYB-2026-001', @cls_cyb_a, '2005-04-12', 'Guardian Shantanu', '+91 98200 99001', 'Cybersecurity', '2026-08-01'),
  (@u_rohan,    'CYB-2026-002', @cls_cyb_a, '2005-07-19', 'Guardian Rohan',    '+91 98200 99002', 'Cybersecurity', '2026-08-01'),
  (@u_ananya,   'CYB-2026-003', @cls_cyb_b, '2005-11-04', 'Guardian Ananya',   '+91 98200 99003', 'Cybersecurity', '2026-08-01');

SET @st_shantanu := (SELECT `id` FROM `students` WHERE `user_id` = @u_shantanu LIMIT 1);
SET @st_rohan    := (SELECT `id` FROM `students` WHERE `user_id` = @u_rohan LIMIT 1);
SET @st_ananya   := (SELECT `id` FROM `students` WHERE `user_id` = @u_ananya LIMIT 1);

-- ============================================================================
-- 5. Active Enrollments (Required for Attendance & Exam Marks Rosters)
-- ============================================================================
INSERT IGNORE INTO `student_enrollments` (`student_id`, `subject_id`, `status`, `progress_pct`)
VALUES
  (@st_shantanu, @sub_cyb401, 'enrolled', 25),
  (@st_shantanu, @sub_cyb101, 'enrolled', 40),
  (@st_rohan,    @sub_cyb401, 'enrolled', 20),
  (@st_rohan,    @sub_cyb101, 'enrolled', 35),
  (@st_ananya,   @sub_cyb401, 'enrolled', 15);

-- ============================================================================
-- 6. Sample Exams, Marks, Attendance, Live Session & Fee Invoices
-- ============================================================================
INSERT INTO `exams` (`class_id`, `name`, `exam_date`)
SELECT @cls_cyb_a, 'Module 1 MCQ & Networking Practical', '2026-12-20'
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `exams` WHERE `class_id` = @cls_cyb_a AND `name` = 'Module 1 MCQ & Networking Practical'
);

SET @exam_m1 := (SELECT `id` FROM `exams` WHERE `class_id` = @cls_cyb_a AND `name` = 'Module 1 MCQ & Networking Practical' LIMIT 1);

INSERT IGNORE INTO `marks` (`exam_id`, `student_id`, `subject_id`, `marks_obtained`, `max_marks`)
VALUES
  (@exam_m1, @st_shantanu, @sub_cyb401, 88.00, 100.00),
  (@exam_m1, @st_rohan,    @sub_cyb401, 82.50, 100.00);

INSERT IGNORE INTO `attendance` (`student_id`, `subject_id`, `date`, `status`, `remarks`)
VALUES
  (@st_shantanu, @sub_cyb401, '2026-12-08', 'present', 'Week 1 Lab Completed'),
  (@st_rohan,    @sub_cyb401, '2026-12-08', 'present', 'Week 1 Lab Completed');

INSERT INTO `live_classes` (`title`, `subject_id`, `class_id`, `room_code`, `meeting_url`, `scheduled_at`, `duration_minutes`, `status`, `presenter_name`, `description`)
SELECT 'Week 1 Day 3: OSI Model & TCP/IP Packet Inspection', @sub_cyb401, @cls_cyb_a, 'SEC-LAB-804', 'https://meet.google.com/kalavanta-cyb-401', '2026-12-12 10:00:00', 120, 'scheduled', 'Arif', 'Live packet walkthrough and layer isolation exercise.'
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `live_classes` WHERE `title` = 'Week 1 Day 3: OSI Model & TCP/IP Packet Inspection' AND `class_id` = @cls_cyb_a
);

INSERT INTO `fees` (`student_id`, `title`, `amount`, `due_date`, `status`)
SELECT @st_shantanu, 'Cybersecurity Track — Term 1 Tuition', 25000.00, '2026-12-31', 'unpaid'
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `fees` WHERE `student_id` = @st_shantanu AND `title` = 'Cybersecurity Track — Term 1 Tuition'
);

INSERT INTO `announcements` (`audience`, `title`, `body`)
SELECT 'students', 'Cybersecurity Track Orientation', 'Welcome to the 9-month Cybersecurity program. Ensure Wireshark and VirtualBox/Kali lab environments are ready before Week 2.'
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `announcements` WHERE `title` = 'Cybersecurity Track Orientation'
);
