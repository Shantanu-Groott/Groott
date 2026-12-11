<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $pdo): void {
    // Convert any pre-existing tables (e.g. latin1_swedish_ci on remote) before creating FK-linked baseline tables
    MigrationHelper::convertDatabaseAndTablesToUnicodeCi($pdo);

    // Baseline student schema from canonical database/schema.sql (CREATE TABLE IF NOT EXISTS)
    $schemaPath = ROOT_PATH . '/database/schema.sql';
    runSqlMigration($pdo, $schemaPath);

    // Ensure baseline exists even if legacy DB lacked specific columns
    MigrationHelper::addColumnIfMissing($pdo, 'users', 'failed_attempts', 'TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `must_change_password`');
    MigrationHelper::addColumnIfMissing($pdo, 'users', 'locked_until', 'DATETIME NULL AFTER `failed_attempts`');
    MigrationHelper::addColumnIfMissing($pdo, 'users', 'last_login_at', 'DATETIME NULL AFTER `locked_until`');
    MigrationHelper::addColumnIfMissing($pdo, 'students', 'track_enrolled', "VARCHAR(100) NULL DEFAULT 'Cyber Security' AFTER `guardian_phone`");
    MigrationHelper::addColumnIfMissing($pdo, 'students', 'bio', 'TEXT NULL AFTER `track_enrolled`');
    MigrationHelper::addColumnIfMissing($pdo, 'students', 'github_url', 'VARCHAR(255) NULL AFTER `bio`');
    MigrationHelper::addColumnIfMissing($pdo, 'students', 'linkedin_url', 'VARCHAR(255) NULL AFTER `github_url`');
    MigrationHelper::addColumnIfMissing($pdo, 'fee_payments', 'status', "ENUM('pending_verification','verified','rejected') NOT NULL DEFAULT 'verified' AFTER `txn_ref`");
    MigrationHelper::addColumnIfMissing($pdo, 'fee_payments', 'verified_by', 'VARCHAR(120) NULL AFTER `status`');
    MigrationHelper::addColumnIfMissing($pdo, 'fee_payments', 'verified_at', 'DATETIME NULL AFTER `verified_by`');
    MigrationHelper::addColumnIfMissing($pdo, 'fee_payments', 'notes', 'VARCHAR(255) NULL AFTER `verified_at`');
};
