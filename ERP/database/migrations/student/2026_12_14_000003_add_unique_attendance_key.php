<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $db): void {
    // 1. Remove any pre-existing duplicate attendance rows before adding unique key (retain latest row per date/subject/student)
    $db->exec("
        DELETE a1 FROM `attendance` a1
        JOIN `attendance` a2
          ON a1.`student_id` = a2.`student_id`
         AND a1.`subject_id` = a2.`subject_id`
         AND a1.`date` = a2.`date`
         AND a1.`id` < a2.`id`
    ");

    // 2. Enforce uniqueness so Attendance::mark() ON DUPLICATE KEY UPDATE updates cleanly instead of inserting duplicates
    MigrationHelper::addIndexIfMissing(
        $db,
        'attendance',
        'uniq_attendance_student_subj_date',
        '`student_id`, `subject_id`, `date`',
        true
    );
};
