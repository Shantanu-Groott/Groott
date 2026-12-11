<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $pdo): void {
    $tablesWithUid = [
        'curricula',
        'curriculum_modules',
        'curriculum_lessons',
        'assignments',
        'online_exams',
        'career_openings',
        'company_projects',
        'portal_notices',
    ];

    foreach ($tablesWithUid as $tbl) {
        MigrationHelper::addColumnIfMissing($pdo, $tbl, 'external_uid', 'CHAR(36) NULL AFTER `id`');
        $deletedDef = MigrationHelper::hasColumn($pdo, $tbl, 'status')
            ? 'DATETIME NULL AFTER `status`'
            : 'DATETIME NULL AFTER `published_by`';
        MigrationHelper::addColumnIfMissing($pdo, $tbl, 'deleted_at', $deletedDef);
        MigrationHelper::backfillUuids($pdo, $tbl, 'id', 'external_uid');
        MigrationHelper::addIndexIfMissing($pdo, $tbl, "uniq_{$tbl}_external_uid", '`external_uid`', true);
    }

    // Add deleted_at safely on portal_notices if AFTER `status` failed silently? Wait: portal_notices doesn't have `status`!
    // Correction handled cleanly: check and add if missing without AFTER `status` when table has no `status`.
    MigrationHelper::addColumnIfMissing($pdo, 'assignments', 'submission_mode', "ENUM('both', 'file', 'link') NOT NULL DEFAULT 'both' AFTER `max_score`");

    // Performance indexes on Content DB
    MigrationHelper::addIndexIfMissing($pdo, 'curricula', 'uniq_cur_code', '`code`', true);
    MigrationHelper::addIndexIfMissing($pdo, 'curricula', 'idx_cur_status_created', '`status`, `created_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'curriculum_modules', 'idx_cm_cur_status_order', '`curriculum_id`, `status`, `display_order`');
    MigrationHelper::addIndexIfMissing($pdo, 'curriculum_lessons', 'idx_cl_mod_status_order', '`module_id`, `status`, `display_order`');
    MigrationHelper::addIndexIfMissing($pdo, 'assignments', 'idx_assign_course_status_due', '`course_id`, `status`, `due_date`');
    MigrationHelper::addIndexIfMissing($pdo, 'online_exams', 'idx_oe_status_code', '`status`, `course_code`');
    MigrationHelper::addIndexIfMissing($pdo, 'online_exam_questions', 'idx_oeq_exam_order', '`exam_id`, `question_order`');
    MigrationHelper::addIndexIfMissing($pdo, 'career_openings', 'idx_co_status_deadline', '`status`, `deadline`');
    MigrationHelper::addIndexIfMissing($pdo, 'company_projects', 'idx_cp_status_created', '`status`, `created_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'portal_notices', 'idx_pn_urgent_created', '`is_urgent`, `created_at`');
};
