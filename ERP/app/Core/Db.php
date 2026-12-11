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

        $pdoOptions = self::buildPdoOptions($config, $options);

        try {
            $pdo = new PDO(
                $dsn,
                $username,
                (string)($config['password'] ?? ''),
                $pdoOptions
            );
            $pdo->exec("SET time_zone = '+00:00'");
            return $pdo;
        } catch (PDOException $e) {
            $ssl = $config['ssl'] ?? [];
            $isAutoSsl = !empty($ssl['enabled']) && empty($ssl['strict']);
            $msg = strtolower($e->getMessage());
            $isSslFailure = str_contains($msg, 'ssl') || str_contains($msg, '2026') || str_contains($msg, 'certificate');

            // If TLS was auto-enabled (not explicitly required via EDULMS_DB_SSL=true) and the server does not support TLS, retry plain
            if ($isAutoSsl && $isSslFailure) {
                try {
                    $fallbackOptions = !empty($options) ? $options : [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,
                    ];
                    $pdo = new PDO($dsn, $username, (string)($config['password'] ?? ''), $fallbackOptions);
                    $pdo->exec("SET time_zone = '+00:00'");
                    error_log('EduLMS DB TLS auto-fallback used for host [' . $host . ':' . ($config['port'] ?? '3306') . ']: ' . $e->getMessage());
                    return $pdo;
                } catch (PDOException $e2) {
                    $e = $e2;
                }
            }

            error_log('EduLMS DB connection error [' . $host . ':' . ($config['port'] ?? '3306') . '/' . $database . ']: ' . $e->getMessage());
            throw new \RuntimeException('Database connection failed. Please verify server configuration.');
        }
    }

    /**
     * Merge base PDO options with explicit TLS/SSL attributes when enabled in target config.
     */
    public static function buildPdoOptions(array $connConfig, array $baseOptions = []): array
    {
        $resolved = !empty($baseOptions) ? $baseOptions : [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        $ssl = $connConfig['ssl'] ?? [];
        if (empty($ssl['enabled'])) {
            return $resolved;
        }

        if (defined('PDO::MYSQL_ATTR_SSL_CIPHER')) {
            $resolved[PDO::MYSQL_ATTR_SSL_CIPHER] = !empty($ssl['cipher']) ? (string)$ssl['cipher'] : 'DEFAULT';
        }

        $ca = !empty($ssl['ca']) ? (string)$ssl['ca'] : null;
        if ($ca !== null && defined('PDO::MYSQL_ATTR_SSL_CA')) {
            $resolved[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        }
        if (!empty($ssl['capath']) && defined('PDO::MYSQL_ATTR_SSL_CAPATH')) {
            $resolved[PDO::MYSQL_ATTR_SSL_CAPATH] = (string)$ssl['capath'];
        }
        if (!empty($ssl['cert']) && defined('PDO::MYSQL_ATTR_SSL_CERT')) {
            $resolved[PDO::MYSQL_ATTR_SSL_CERT] = (string)$ssl['cert'];
        }
        if (!empty($ssl['key']) && defined('PDO::MYSQL_ATTR_SSL_KEY')) {
            $resolved[PDO::MYSQL_ATTR_SSL_KEY] = (string)$ssl['key'];
        }
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $resolved[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = array_key_exists('verify_server_cert', $ssl)
                ? (bool)$ssl['verify_server_cert']
                : ($ca !== null || !empty($ssl['capath']));
        }

        return $resolved;
    }
}
