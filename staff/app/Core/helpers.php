<?php
declare(strict_types=1);

use App\Auth\Gate;
use App\Core\Csrf;
use App\Core\View;

if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return View::escape($value);
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('can')) {
    function can(string $permission, array $context = []): bool
    {
        return Gate::allows($permission, $context);
    }
}

if (!function_exists('db_failure')) {
    function db_failure(\Throwable $exception, string $context, string $friendly): string
    {
        error_log('EduLMS staff ' . $context . ': ' . $exception->getMessage());
        return $friendly;
    }
}
