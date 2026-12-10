<?php
declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * Strict 2-database connection manager (`student`, `content`) for Student ERP.
 * Never falls back between profiles or targets.
 */
final class Db
{
    /** @var array<string, PDO> */
    private static array $instances = [];

    private function __construct() {}
    private function __clone() {}

    public static function student(): PDO
    {
        return self::connection('student');
    }

    public static function content(): PDO
    {
        return self::connection('content');
    }

    public static function connection(string $role = 'student', ?string $target = null): PDO
    {
        $config = self::loadConfig();
        $resolvedTarget = $target ?? ($config['target'] ?? 'local');
        $cacheKey = "{$resolvedTarget}:{$role}";

        if (isset(self::$instances[$cacheKey])) {
            return self::$instances[$cacheKey];
        }

        $connConfig = $config['targets'][$resolvedTarget][$role] ?? null;
        if (!is_array($connConfig)) {
            throw new InvalidArgumentException("Database role [{$role}] for target [{$resolvedTarget}] is not configured.");
        }

        self::$instances[$cacheKey] = self::createPdoInstance($connConfig, $config['options'] ?? []);
        return self::$instances[$cacheKey];
    }

    public static function getActiveTarget(): string
    {
        $config = self::loadConfig();
        return (string)($config['target'] ?? 'local');
    }

    public static function getRoleConfig(string $role, ?string $target = null): array
    {
        $config = self::loadConfig();
        $resolvedTarget = $target ?? ($config['target'] ?? 'local');
        return $config['targets'][$resolvedTarget][$role] ?? [];
    }

    public static function resetConnection(): void
    {
        self::$instances = [];
    }

    private static function loadConfig(): array
    {
        return require dirname(__DIR__, 2) . '/config/database.php';
    }

    private static function createPdoInstance(array $config, array $options = []): PDO
    {
        $host = trim((string)($config['host'] ?? ''));
        $database = trim((string)($config['database'] ?? ''));
        $username = trim((string)($config['username'] ?? ''));

        if ($host === '' || $database === '' || $username === '') {
            throw new PDOException('Database connection configuration is incomplete. Check environment variables.');
        }

        $dsn = sprintf(
            '%s:host=%s;port=%s;dbname=%s;charset=%s',
            $config['driver'] ?? 'mysql',
            $host,
            $config['port'] ?? '3306',
            $database,
            $config['charset'] ?? 'utf8mb4'
        );

        $defaultOptions = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO(
                $dsn,
                $username,
                (string)($config['password'] ?? ''),
                !empty($options) ? $options : $defaultOptions
            );
            $pdo->exec("SET time_zone = '+00:00'");
            return $pdo;
        } catch (PDOException $e) {
            error_log('EduLMS student DB connection error [' . $database . ']: ' . $e->getMessage());
            throw new \RuntimeException('Database connection failed. Please verify server configuration.');
        }
    }
}
