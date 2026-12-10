<?php
declare(strict_types=1);

namespace App\Core;

final class Env
{
    public static function load(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }

        $parsed = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if ($key === '') {
                continue;
            }

            $value = trim($value);
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"') && strlen($value) >= 2) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'") && strlen($value) >= 2)
            ) {
                $value = substr($value, 1, -1);
            }

            $value = preg_replace_callback('/\$\{([A-Za-z0-9_]+)\}/', static function (array $m) use (&$parsed): string {
                $ref = $m[1];
                if (isset($parsed[$ref])) {
                    return $parsed[$ref];
                }
                $envVal = getenv($ref);
                return $envVal !== false ? (string)$envVal : '';
            }, $value) ?? $value;

            $parsed[$key] = $value;
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
