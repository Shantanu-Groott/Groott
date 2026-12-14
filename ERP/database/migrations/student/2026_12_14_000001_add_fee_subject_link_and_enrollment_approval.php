<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $pdo): void {
    // 1. Link course-specific fee invoices cleanly to subjects
    MigrationHelper::addColumnIfMissing(
        $pdo,
        'fees',
        'subject_id',
        'INT UNSIGNED NULL AFTER `student_id`'
    );
    MigrationHelper::addIndexIfMissing(
        $pdo,
        'fees',
        'idx_fees_student_subject',
        '`student_id`, `subject_id`'
    );
    MigrationHelper::addForeignKeyIfMissing(
        $pdo,
        'fees',
        'fk_fees_subject',
        'subject_id',
        'subjects',
        'id',
        'SET NULL',
        'CASCADE'
    );

    // 2. Track verified fee invoice that approved a student enrollment
    MigrationHelper::addColumnIfMissing(
        $pdo,
        'student_enrollments',
        'verified_fee_id',
        'INT UNSIGNED NULL AFTER `subject_id`'
    );
    MigrationHelper::addForeignKeyIfMissing(
        $pdo,
        'student_enrollments',
        'fk_se_verified_fee',
        'verified_fee_id',
        'fees',
        'id',
        'SET NULL',
        'CASCADE'
    );

    // 3. Backfill verified_fee_id on pre-existing enrolled rows when student has a paid verified invoice
    $paidByStudent = [];
    $paidStmt = $pdo->query("
        SELECT f.id, f.student_id
        FROM fees f
        WHERE f.status = 'paid'
          AND EXISTS (
              SELECT 1 FROM fee_payments fp
              WHERE fp.fee_id = f.id AND fp.status = 'verified'
          )
        ORDER BY f.id ASC
    ");
    foreach ($paidStmt->fetchAll() as $fr) {
        $sid = (int)$fr['student_id'];
        if (!isset($paidByStudent[$sid])) {
            $paidByStudent[$sid] = (int)$fr['id'];
        }
    }
    if (!empty($paidByStudent)) {
        $upd = $pdo->prepare("
            UPDATE student_enrollments
            SET verified_fee_id = :fid
            WHERE student_id = :sid AND verified_fee_id IS NULL AND status != 'dropped'
        ");
        foreach ($paidByStudent as $sid => $fid) {
            $upd->execute(['fid' => $fid, 'sid' => $sid]);
        }
    }
};
