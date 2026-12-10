<?php
/**
 * Idempotent Remote/Live Database Migration Script
 * Usage on server via SSH: php database/migrate_remote_dynamic.php
 */

$rootPath = dirname(__DIR__);

// Load .env exactly like public/index.php
$envPath = $rootPath . '/.env';
if (file_exists($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        putenv("{$k}={$v}");
        $_ENV[$k] = $v;
        $_SERVER[$k] = $v;
    }
}

require_once $rootPath . '/app/Core/Db.php';
require_once $rootPath . '/app/Core/Database.php';

try {
    $pdo = \App\Core\Database::getConnection();
    $dbName = $pdo->query('SELECT DATABASE()')->fetchColumn();
    echo "Connected to database: {$dbName}\n";

    // 1. Create student_enrollments
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_enrollments` (
          `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
          `student_id` INT UNSIGNED NOT NULL,
          `subject_id` INT UNSIGNED NOT NULL,
          `status` ENUM('enrolled','completed','dropped') NOT NULL DEFAULT 'enrolled',
          `progress_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
          `enrolled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
          FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
          UNIQUE (`student_id`, `subject_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "[OK] student_enrollments ready.\n";

    // 2. Create student_lesson_progress
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_lesson_progress` (
          `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
          `student_id` INT UNSIGNED NOT NULL,
          `subject_code` VARCHAR(20) NOT NULL,
          `lesson_code` VARCHAR(80) NOT NULL,
          `status` ENUM('not_started','in_progress','completed') NOT NULL DEFAULT 'not_started',
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
          UNIQUE (`student_id`, `subject_code`, `lesson_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $pdo->exec("ALTER TABLE `student_lesson_progress` MODIFY COLUMN `lesson_code` VARCHAR(80) NOT NULL");
    echo "[OK] student_lesson_progress ready.\n";

    // 3. Create job_applications
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `job_applications` (
          `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
          `job_opening_id` INT UNSIGNED NOT NULL,
          `student_id` INT UNSIGNED NOT NULL,
          `applicant_email` VARCHAR(190) NOT NULL,
          `portfolio_url` VARCHAR(255) NULL,
          `cover_note` TEXT NULL,
          `status` ENUM('submitted','shortlisted','rejected','withdrawn') NOT NULL DEFAULT 'submitted',
          `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          FOREIGN KEY (`job_opening_id`) REFERENCES `job_openings`(`id`) ON DELETE CASCADE,
          FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
          UNIQUE (`job_opening_id`, `student_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "[OK] job_applications ready.\n";

    // 4. Create project_applications
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `project_applications` (
          `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
          `project_id` INT UNSIGNED NOT NULL,
          `student_id` INT UNSIGNED NOT NULL,
          `collaboration_mode` ENUM('solo','pair','team') NOT NULL DEFAULT 'solo',
          `repo_url` VARCHAR(255) NULL,
          `statement` TEXT NULL,
          `status` ENUM('pending','approved','completed','rejected') NOT NULL DEFAULT 'pending',
          `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          FOREIGN KEY (`project_id`) REFERENCES `student_projects`(`id`) ON DELETE CASCADE,
          FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
          UNIQUE (`project_id`, `student_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "[OK] project_applications ready.\n";

    // 5. Safely add profile columns to `students` table if missing
    $existingCols = $pdo->query("SHOW COLUMNS FROM `students`")->fetchAll(PDO::FETCH_COLUMN);
    $alterClauses = [];
    if (!in_array('track_enrolled', $existingCols, true)) {
        $alterClauses[] = "ADD COLUMN `track_enrolled` VARCHAR(100) NULL DEFAULT 'Cyber Security' AFTER `guardian_phone`";
    }
    if (!in_array('bio', $existingCols, true)) {
        $alterClauses[] = "ADD COLUMN `bio` TEXT NULL AFTER `track_enrolled`";
    }
    if (!in_array('github_url', $existingCols, true)) {
        $alterClauses[] = "ADD COLUMN `github_url` VARCHAR(255) NULL AFTER `bio`";
    }
    if (!in_array('linkedin_url', $existingCols, true)) {
        $alterClauses[] = "ADD COLUMN `linkedin_url` VARCHAR(255) NULL AFTER `github_url`";
    }

    if (!empty($alterClauses)) {
        $pdo->exec("ALTER TABLE `students` " . implode(', ', $alterClauses));
        echo "[OK] Added profile columns to students.\n";
    } else {
        echo "[OK] Profile columns already exist on students.\n";
    }

    // 6. Seed profile defaults if NULL
    $pdo->exec("
        UPDATE `students`
        SET `track_enrolled` = COALESCE(`track_enrolled`, 'Cyber Security'),
            `bio` = COALESCE(`bio`, 'Passionate cybersecurity undergraduate and ethical hacking student specializing in network defense, automated vulnerability discovery, and digital forensics.'),
            `github_url` = COALESCE(`github_url`, 'https://github.com/Shantanu-Groott'),
            `linkedin_url` = COALESCE(`linkedin_url`, 'https://linkedin.com/in/shantanu')
        WHERE `id` = 1
    ");

    // 7. Seed initial enrollments if none exist
    $enrollCount = (int)$pdo->query("SELECT COUNT(*) FROM `student_enrollments`")->fetchColumn();
    if ($enrollCount === 0) {
        $pdo->exec("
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
            JOIN `subjects` sub ON sub.`code` IN ('CYB301', 'CYB302', 'CYB303', 'CYB304')
        ");
        echo "[OK] Seeded initial course enrollments.\n";
    }

    // 8. Create Online Exams tables
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `online_exams` (
          `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
          `subject_id` INT UNSIGNED NOT NULL,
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
          `status` ENUM('draft','published','archived') NOT NULL DEFAULT 'published',
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `online_exam_questions` (
          `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
          `exam_id` INT UNSIGNED NOT NULL,
          `question_order` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
          `question_text` TEXT NOT NULL,
          `options_json` TEXT NOT NULL,
          `correct_option` VARCHAR(8) NOT NULL,
          `marks` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
          `explanation` TEXT NULL,
          FOREIGN KEY (`exam_id`) REFERENCES `online_exams`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `online_exam_attempts` (
          `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
          `exam_id` INT UNSIGNED NOT NULL,
          `student_id` INT UNSIGNED NOT NULL,
          `status` ENUM('in_progress','submitted','timed_out') NOT NULL DEFAULT 'in_progress',
          `answers_json` LONGTEXT NULL,
          `score` DECIMAL(6,2) NULL,
          `total_marks` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
          `correct_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
          `wrong_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
          `started_at` DATETIME NOT NULL,
          `expires_at` DATETIME NOT NULL,
          `submitted_at` DATETIME NULL,
          `tab_switches` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
          FOREIGN KEY (`exam_id`) REFERENCES `online_exams`(`id`) ON DELETE CASCADE,
          FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
          INDEX (`exam_id`, `student_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "[OK] Online exams tables ready.\n";

    echo "\nRemote DB migration finished successfully!\n";
} catch (\Throwable $e) {
    fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n");
    exit(1);
}
