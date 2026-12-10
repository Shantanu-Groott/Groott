-- Baseline snapshot of content DB (groott_o1_content) captured on 2026-12-09T16:10:59+00:00

CREATE TABLE `assignments` (
  `id` varchar(64) NOT NULL,
  `course_id` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `module_title` varchar(255) NOT NULL DEFAULT '',
  `instructions` text,
  `due_date` date DEFAULT NULL,
  `max_score` int NOT NULL DEFAULT '100',
  `status` varchar(32) NOT NULL DEFAULT 'published',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `career_openings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_name` varchar(255) NOT NULL,
  `title` varchar(255) NOT NULL,
  `course_codes` varchar(255) NOT NULL DEFAULT '',
  `employment_type` varchar(128) NOT NULL DEFAULT '',
  `location` varchar(255) NOT NULL DEFAULT '',
  `description` text NOT NULL,
  `skills` varchar(500) NOT NULL DEFAULT '',
  `application_url` varchar(500) DEFAULT NULL,
  `application_email` varchar(255) DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_openings_status_deadline` (`status`,`deadline`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `company_projects` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_name` varchar(255) NOT NULL,
  `title` varchar(255) NOT NULL,
  `course_codes` varchar(255) NOT NULL DEFAULT '',
  `project_type` varchar(128) NOT NULL DEFAULT '',
  `location` varchar(255) NOT NULL DEFAULT '',
  `description` text NOT NULL,
  `skills` varchar(500) NOT NULL DEFAULT '',
  `engagement` varchar(255) NOT NULL DEFAULT '',
  `contact_url` varchar(500) DEFAULT NULL,
  `contact_email` varchar(255) DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_projects_status_created` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `curricula` (
  `id` varchar(64) NOT NULL,
  `code` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `level` varchar(64) NOT NULL DEFAULT '',
  `duration_weeks` int NOT NULL DEFAULT '0',
  `batch_timing` varchar(128) NOT NULL DEFAULT '',
  `instructor_name` varchar(128) NOT NULL DEFAULT '',
  `instructor_title` varchar(128) NOT NULL DEFAULT '',
  `status` varchar(32) NOT NULL DEFAULT 'published',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `curriculum_lessons` (
  `id` varchar(64) NOT NULL,
  `module_id` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `duration` varchar(64) NOT NULL DEFAULT '',
  `notes_file` varchar(255) NOT NULL DEFAULT '',
  `display_order` int NOT NULL DEFAULT '1',
  `status` varchar(32) NOT NULL DEFAULT 'published',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lessons_module_order` (`module_id`,`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `curriculum_modules` (
  `id` varchar(64) NOT NULL,
  `curriculum_id` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `subtitle` varchar(255) NOT NULL DEFAULT '',
  `description` text,
  `display_order` int NOT NULL DEFAULT '1',
  `status` varchar(32) NOT NULL DEFAULT 'published',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_modules_curriculum_order` (`curriculum_id`,`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `portal_notices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `category` varchar(64) NOT NULL DEFAULT 'General',
  `content` text NOT NULL,
  `is_urgent` tinyint(1) NOT NULL DEFAULT '0',
  `published_by` varchar(128) NOT NULL DEFAULT 'Staff',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notices_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `portal_settings` (
  `setting_key` varchar(128) NOT NULL,
  `setting_value` text,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
