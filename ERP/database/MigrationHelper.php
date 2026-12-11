<?php
declare(strict_types=1);

namespace Database;

use PDO;

/**
 * Shared idempotent schema helpers for MySQL 8.0+ / MariaDB migrations.
 */
final class MigrationHelper
{
    public static function hasTable(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl
        ");
        $stmt->execute(['tbl' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function hasColumn(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND COLUMN_NAME = :col
        ");
        $stmt->execute(['tbl' => $table, 'col' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function hasIndex(PDO $pdo, string $table, string $indexName): bool
    {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND INDEX_NAME = :idx
        ");
        $stmt->execute(['tbl' => $table, 'idx' => $indexName]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function hasForeignKey(PDO $pdo, string $table, string $constraintName): bool
    {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = :tbl
              AND CONSTRAINT_NAME = :cname
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ");
        $stmt->execute(['tbl' => $table, 'cname' => $constraintName]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        if (!self::hasTable($pdo, $table) || self::hasColumn($pdo, $table, $column)) {
            return;
        }
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }

    public static function addIndexIfMissing(PDO $pdo, string $table, string $indexName, string $columnsSql, bool $unique = false): void
    {
        if (!self::hasTable($pdo, $table) || self::hasIndex($pdo, $table, $indexName)) {
            return;
        }
        $kind = $unique ? 'ADD UNIQUE INDEX' : 'ADD INDEX';
        $pdo->exec("ALTER TABLE `{$table}` {$kind} `{$indexName}` ({$columnsSql})");
    }

    public static function hasEquivalentForeignKey(
        PDO $pdo,
        string $table,
        string $column,
        string $refTable,
        string $refColumn = 'id'
    ): bool {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = :tbl
              AND COLUMN_NAME = :col
              AND REFERENCED_TABLE_NAME = :rtbl
              AND REFERENCED_COLUMN_NAME = :rcol
        ");
        $stmt->execute([
            'tbl'  => $table,
            'col'  => $column,
            'rtbl' => $refTable,
            'rcol' => $refColumn,
        ]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function addForeignKeyIfMissing(
        PDO $pdo,
        string $table,
        string $constraintName,
        string $column,
        string $refTable,
        string $refColumn = 'id',
        string $onDelete = 'RESTRICT',
        string $onUpdate = 'CASCADE'
    ): void {
        if (!self::hasTable($pdo, $table) || !self::hasTable($pdo, $refTable)) {
            return;
        }
        if (self::hasForeignKey($pdo, $table, $constraintName)
            || self::hasEquivalentForeignKey($pdo, $table, $column, $refTable, $refColumn)
        ) {
            return;
        }
        $pdo->exec("
            ALTER TABLE `{$table}`
            ADD CONSTRAINT `{$constraintName}`
            FOREIGN KEY (`{$column}`) REFERENCES `{$refTable}`(`{$refColumn}`)
            ON DELETE {$onDelete} ON UPDATE {$onUpdate}
        ");
    }

    public static function dropForeignKeyIfExists(PDO $pdo, string $table, string $constraintName): void
    {
        if (!self::hasTable($pdo, $table) || !self::hasForeignKey($pdo, $table, $constraintName)) {
            return;
        }
        $pdo->exec("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraintName}`");
    }

    public static function convertDatabaseAndTablesToUnicodeCi(PDO $pdo): void
    {
        $dbName = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
        if ($dbName !== '') {
            $pdo->exec("ALTER DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }

        $tables = $pdo->query("
            SELECT TABLE_NAME, TABLE_COLLATION
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
        ")->fetchAll();

        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        try {
            foreach ($tables as $t) {
                $tbl = $t['TABLE_NAME'];
                if ($t['TABLE_COLLATION'] !== 'utf8mb4_unicode_ci') {
                    $pdo->exec("ALTER TABLE `{$tbl}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                }
            }
        } finally {
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        }
    }

    public static function backfillUuids(PDO $pdo, string $table, string $pkCol = 'id', string $uidCol = 'external_uid'): void
    {
        if (!self::hasTable($pdo, $table) || !self::hasColumn($pdo, $table, $uidCol)) {
            return;
        }
        $rows = $pdo->query("SELECT `{$pkCol}` AS pk FROM `{$table}` WHERE `{$uidCol}` IS NULL OR `{$uidCol}` = ''")->fetchAll();
        if (empty($rows)) {
            return;
        }
        $upd = $pdo->prepare("UPDATE `{$table}` SET `{$uidCol}` = :uid WHERE `{$pkCol}` = :pk");
        foreach ($rows as $r) {
            $upd->execute([
                'uid' => self::uuidV4(),
                'pk'  => $r['pk'],
            ]);
        }
    }

    public static function uuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
