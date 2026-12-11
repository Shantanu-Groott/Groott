<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Structured JSON logger for application errors, database outages, and security events.
 * Writes append-only JSON Lines into `storage/logs/app.log` and `storage/logs/security.log`.
 */
final class Logger
{
    private const REDACT_KEYS = [
        'password', 'password_hash', 'new_password', 'confirm_password',
        '_csrf', 'token', 'token_hash', 'secret', 'app_key', 'db_password',
    ];

    public static function info(string $event, array $context = [], string $channel = 'app'): void
    {
        self::write('INFO', $channel, $event, $context);
    }

    public static function warning(string $event, array $context = [], string $channel = 'app'): void
    {
        self::write('WARN', $channel, $event, $context);
    }

    public static function error(string $event, array $context = [], string $channel = 'app'): void
    {
        self::write('ERROR', $channel, $event, $context);
    }

    public static function security(string $event, array $context = []): void
    {
        self::write('SECURITY', 'security', $event, $context);
    }

    private static function write(string $level, string $channel, string $event, array $context): void
    {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $logDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir) && !@mkdir($logDir, 0750, true) && !is_dir($logDir)) {
            return;
        }

        $fileName = $channel === 'security' ? 'security.log' : 'app.log';
        $filePath = $logDir . DIRECTORY_SEPARATOR . $fileName;

        $payload = [
            'ts'          => gmdate('Y-m-d\TH:i:s\Z'),
            'level'       => $level,
            'channel'     => $channel,
            'event'       => $event,
            'user_id'     => $_SESSION['user_id'] ?? null,
            'ip'          => $_SERVER['REMOTE_ADDR'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
            'method'      => $_SERVER['REQUEST_METHOD'] ?? PHP_SAPI,
            'uri'         => isset($_SERVER['REQUEST_URI']) ? (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH) : null,
            'context'     => self::sanitize($context),
        ];

        $line = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($line === false) {
            return;
        }

        @file_put_contents($filePath, $line . "\n", FILE_APPEND | LOCK_EX);
    }

    private static function sanitize(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $keyLower = strtolower((string)$k);
            $isSensitive = false;
            foreach (self::REDACT_KEYS as $rk) {
                if (str_contains($keyLower, $rk)) {
                    $isSensitive = true;
                    break;
                }
            }
            if ($isSensitive) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::sanitize($v);
            } elseif (is_object($v)) {
                $out[$k] = get_class($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
