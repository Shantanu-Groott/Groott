<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $pdo): void {
    if (!MigrationHelper::hasTable($pdo, 'online_exam_questions')) {
        return;
    }

    $stmt = $pdo->query("
        SELECT CONSTRAINT_NAME
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'online_exam_questions'
          AND COLUMN_NAME = 'exam_id'
          AND REFERENCED_TABLE_NAME = 'online_exams'
        ORDER BY CONSTRAINT_NAME ASC
    ");
    $fkNames = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($fkNames)) {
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
        return;
    }

    $hasNamed = in_array('fk_oeq_exam', $fkNames, true);
    $keepName = $hasNamed ? 'fk_oeq_exam' : $fkNames[0];

    foreach ($fkNames as $fkName) {
        if ($fkName !== $keepName) {
            MigrationHelper::dropForeignKeyIfExists($pdo, 'online_exam_questions', (string)$fkName);
        }
    }

    // If only an auto-generated name existed (no fk_oeq_exam), standardize it to fk_oeq_exam
    if (!$hasNamed) {
        MigrationHelper::dropForeignKeyIfExists($pdo, 'online_exam_questions', (string)$keepName);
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
    }
};
