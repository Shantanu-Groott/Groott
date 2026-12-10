<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Compatibility facade delegating to strict 2-DB Db::* (`student` and `content`).
 */
final class Database
{
    public static function getConnection(?string $connectionName = null): PDO
    {
        if ($connectionName === 'content') {
            return Db::content();
        }
        if ($connectionName === 'local' || $connectionName === 'remote') {
            return Db::connection('student', $connectionName);
        }
        return Db::student();
    }

    public static function student(): PDO
    {
        return Db::student();
    }

    public static function content(): PDO
    {
        return Db::content();
    }

    public static function getContentConnection(): ?PDO
    {
        try {
            return Db::content();
        } catch (\Throwable $e) {
            error_log('Content DB unavailable: ' . $e->getMessage());
            return null;
        }
    }

    public static function getActiveTarget(): string
    {
        return Db::getActiveTarget();
    }

    public static function resetConnection(): void
    {
        Db::resetConnection();
    }
}
