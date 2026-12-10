<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Compatibility alias so existing CLI scripts or helpers using Database::* continue to work
 * via Db::* with strict 3-DB isolation.
 */
final class Database
{
    public static function staff(): PDO
    {
        return Db::staff();
    }

    public static function student(): PDO
    {
        return Db::student();
    }

    public static function content(): PDO
    {
        return Db::content();
    }

    public static function connection(string $role = 'staff', ?string $target = null): PDO
    {
        return Db::connection($role, $target);
    }

    public static function getActiveTarget(): string
    {
        return Db::getActiveTarget();
    }

    public static function getRoleConfig(string $role, ?string $target = null): array
    {
        return Db::getRoleConfig($role, $target);
    }

    public static function resetConnection(): void
    {
        Db::resetConnection();
    }
}
