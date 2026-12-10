<?php
declare(strict_types=1);

namespace App\Core;

final class Validator
{
    public static function requiredStr(mixed $val): string
    {
        return trim((string)($val ?? ''));
    }

    public static function email(mixed $val): ?string
    {
        $s = trim((string)($val ?? ''));
        return filter_var($s, FILTER_VALIDATE_EMAIL) ? strtolower($s) : null;
    }

    public static function dateYmd(mixed $val): ?string
    {
        $s = trim((string)($val ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $s));
        return checkdate($m, $d, $y) ? $s : null;
    }

    public static function intRange(mixed $val, int $min, int $max): ?int
    {
        if ($val === null || $val === '' || !is_numeric($val)) {
            return null;
        }
        $n = (int)$val;
        return ($n >= $min && $n <= $max) ? $n : null;
    }

    public static function urlOrEmpty(mixed $val): ?string
    {
        $s = trim((string)($val ?? ''));
        if ($s === '') {
            return '';
        }
        if (!filter_var($s, FILTER_VALIDATE_URL)) {
            return null;
        }
        $scheme = strtolower((string)parse_url($s, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $s : null;
    }

    public static function csvSafeCell(string $val): string
    {
        if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $val;
        }
        return $val;
    }
}
