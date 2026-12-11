<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $pdo): void {
    // 1. Drop legacy FK constraints pointing to removed tables (if running on older remote setups)
    MigrationHelper::dropForeignKeyIfExists($pdo, 'job_applications', 'fk_ja_opening');
    MigrationHelper::dropForeignKeyIfExists($pdo, 'project_applications', 'fk_pa_project');

    // 2. Drop deprecated/unused duplicate tables from student DB (moved to content DB / unified attendance)
    $pdo->exec("DROP TABLE IF EXISTS `job_openings`");
    $pdo->exec("DROP TABLE IF EXISTS `student_projects`");
    $pdo->exec("DROP TABLE IF EXISTS `student_attendance`");

    // 3. Reconcile subjects.code length to match content.curricula.code
    if (MigrationHelper::hasTable($pdo, 'subjects')) {
        $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `code` VARCHAR(64) NOT NULL");
    }

    // 4. Reconcile student_lesson_progress.subject_code length to VARCHAR(64)
    if (MigrationHelper::hasTable($pdo, 'student_lesson_progress')) {
        $pdo->exec("ALTER TABLE `student_lesson_progress` MODIFY COLUMN `subject_code` VARCHAR(64) NOT NULL");
    }

    // 5. Reconcile job_applications.job_opening_id & project_applications.project_id to BIGINT UNSIGNED
    if (MigrationHelper::hasTable($pdo, 'job_applications')) {
        $pdo->exec("ALTER TABLE `job_applications` MODIFY COLUMN `job_opening_id` BIGINT UNSIGNED NOT NULL");
    }
    if (MigrationHelper::hasTable($pdo, 'project_applications')) {
        $pdo->exec("ALTER TABLE `project_applications` MODIFY COLUMN `project_id` BIGINT UNSIGNED NOT NULL");
    }

    // 6. Standardize charset/collation across ALL tables in student DB (utf8mb4_unicode_ci)
    MigrationHelper::convertDatabaseAndTablesToUnicodeCi($pdo);

    // 7. Reconcile assessment_submissions.student_id from VARCHAR(64) -> INT UNSIGNED + FK + unique pair
    if (MigrationHelper::hasTable($pdo, 'assessment_submissions')) {
        // Delete any invalid non-numeric or orphaned rows before tightening type & FK
        $pdo->exec("
            DELETE FROM `assessment_submissions`
            WHERE `student_id` NOT REGEXP '^[0-9]+$'
               OR CAST(`student_id` AS UNSIGNED) NOT IN (SELECT `id` FROM `students`)
        ");

        $colStmt = $pdo->query("
            SELECT DATA_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'assessment_submissions'
              AND COLUMN_NAME = 'student_id'
        ");
        $colType = strtolower((string)$colStmt->fetchColumn());
        if ($colType !== 'int') {
            $pdo->exec("ALTER TABLE `assessment_submissions` MODIFY COLUMN `student_id` INT UNSIGNED NOT NULL");
        }

        // Normalize status values before enforcing ENUM
        $pdo->exec("
            UPDATE `assessment_submissions`
            SET `status` = CASE
                WHEN `status` IN ('submitted', 'graded', 'resubmit_requested') THEN `status`
                ELSE 'submitted'
            END
        ");
        $pdo->exec("
            ALTER TABLE `assessment_submissions`
            MODIFY COLUMN `status` ENUM('submitted', 'graded', 'resubmit_requested') NOT NULL DEFAULT 'submitted'
        ");

        MigrationHelper::addForeignKeyIfMissing(
            $pdo,
            'assessment_submissions',
            'fk_as_student',
            'student_id',
            'students',
            'id',
            'CASCADE',
            'CASCADE'
        );
        MigrationHelper::addIndexIfMissing(
            $pdo,
            'assessment_submissions',
            'uniq_as_assign_student',
            '`assignment_id`, `student_id`',
            true
        );
    }
};
