<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Baseline content schema from canonical database/schema_content.sql (CREATE TABLE IF NOT EXISTS)
    $schemaPath = ROOT_PATH . '/database/schema_content.sql';
    runSqlMigration($pdo, $schemaPath);
};
