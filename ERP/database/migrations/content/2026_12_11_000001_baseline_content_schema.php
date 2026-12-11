<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $pdo): void {
    // Convert any pre-existing tables (e.g. utf8mb4_general_ci on remote) before creating FK-linked baseline tables
    MigrationHelper::convertDatabaseAndTablesToUnicodeCi($pdo);

    // Baseline content schema from canonical database/schema_content.sql (CREATE TABLE IF NOT EXISTS)
    $schemaPath = ROOT_PATH . '/database/schema_content.sql';
    runSqlMigration($pdo, $schemaPath);
};
