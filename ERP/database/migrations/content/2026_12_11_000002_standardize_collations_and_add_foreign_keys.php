<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $pdo): void {
    // 1. Standardize charset & collation across ALL 10 tables in content DB
    MigrationHelper::convertDatabaseAndTablesToUnicodeCi($pdo);

    // 2. Remove any genuine orphan content children (defensive cleanup before enforcing FKs)
    $pdo->exec("
        DELETE l FROM `curriculum_lessons` l
        LEFT JOIN `curriculum_modules` m ON m.`id` = l.`module_id`
        WHERE m.`id` IS NULL
    ");
    $pdo->exec("
        DELETE m FROM `curriculum_modules` m
        LEFT JOIN `curricula` c ON c.`id` = m.`curriculum_id`
        WHERE c.`id` IS NULL
    ");
    $pdo->exec("
        DELETE a FROM `assignments` a
        LEFT JOIN `curricula` c ON c.`id` = a.`course_id`
        WHERE c.`id` IS NULL
    ");
    $pdo->exec("
        UPDATE `online_exams` e
        LEFT JOIN `curricula` c ON c.`id` = e.`curriculum_id`
        SET e.`curriculum_id` = NULL
        WHERE e.`curriculum_id` IS NOT NULL AND c.`id` IS NULL
    ");
    $pdo->exec("
        DELETE q FROM `online_exam_questions` q
        LEFT JOIN `online_exams` e ON e.`id` = q.`exam_id`
        WHERE e.`id` IS NULL
    ");

    // 3. Enforce referential integrity foreign keys & deletion policies across content DB
    MigrationHelper::addForeignKeyIfMissing(
        $pdo,
        'curriculum_modules',
        'fk_cm_curriculum',
        'curriculum_id',
        'curricula',
        'id',
        'RESTRICT',
        'CASCADE'
    );
    MigrationHelper::addForeignKeyIfMissing(
        $pdo,
        'curriculum_lessons',
        'fk_cl_module',
        'module_id',
        'curriculum_modules',
        'id',
        'RESTRICT',
        'CASCADE'
    );
    MigrationHelper::addForeignKeyIfMissing(
        $pdo,
        'assignments',
        'fk_assign_curriculum',
        'course_id',
        'curricula',
        'id',
        'RESTRICT',
        'CASCADE'
    );
    MigrationHelper::addForeignKeyIfMissing(
        $pdo,
        'online_exams',
        'fk_oe_curriculum',
        'curriculum_id',
        'curricula',
        'id',
        'RESTRICT',
        'CASCADE'
    );
    MigrationHelper::addForeignKeyIfMissing(
        $pdo,
        'online_exam_questions',
        'fk_oeq_exam',
        'exam_id',
        'online_exams',
        'id',
        'CASCADE',
        'CASCADE'
    );
};
