<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $db): void {
    MigrationHelper::addColumnIfMissing(
        $db,
        'student_lesson_progress',
        'time_spent_seconds',
        'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `status`'
    );
    MigrationHelper::addColumnIfMissing(
        $db,
        'student_lesson_progress',
        'last_studied_at',
        'DATETIME NULL AFTER `time_spent_seconds`'
    );
    MigrationHelper::addIndexIfMissing(
        $db,
        'student_lesson_progress',
        'idx_slp_student_studied',
        '`student_id`, `last_studied_at`'
    );

    MigrationHelper::addColumnIfMissing(
        $db,
        'announcements',
        'category',
        "VARCHAR(64) NOT NULL DEFAULT 'Academic' AFTER `audience`"
    );
    MigrationHelper::addColumnIfMissing(
        $db,
        'announcements',
        'is_urgent',
        'TINYINT(1) NOT NULL DEFAULT 0 AFTER `category`'
    );

    // Backfill explicit categories for initial seeded announcements so UI never guesses from title keywords
    $db->exec("UPDATE `announcements` SET `category` = 'Event' WHERE `id` = 1 AND `category` = 'Academic' AND `title` LIKE '%Hackathon%'");
    $db->exec("UPDATE `announcements` SET `category` = 'System' WHERE `id` = 2 AND `category` = 'Academic' AND `title` LIKE '%Maintenance%'");
    $db->exec("UPDATE `announcements` SET `category` = 'Academic', `is_urgent` = 1 WHERE `id` = 3 AND `title` LIKE '%Guidelines%'");
};
