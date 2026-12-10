<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function render(string $view, array $data = [], ?string $layout = null): void
    {
        extract($data, EXTR_SKIP);

        $root = dirname(__DIR__, 2);
        $viewPath = $root . '/app/Views/' . str_replace('.', '/', $view) . '.php';

        if (!is_file($viewPath)) {
            http_response_code(500);
            echo "View [{$view}] not found.";
            return;
        }

        ob_start();
        require $viewPath;
        $content = (string)ob_get_clean();

        if ($layout !== null) {
            $layoutPath = $root . '/app/Views/layouts/' . $layout . '.php';
            if (is_file($layoutPath)) {
                require $layoutPath;
                return;
            }
        }

        echo $content;
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    public static function csrfField(): string
    {
        return Csrf::field();
    }

    public static function url(string $path = '/'): string
    {
        $path = '/' . ltrim($path, '/');
        $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        $baseDir = str_replace('\\', '/', dirname($scriptName));
        if ($baseDir !== '/' && $baseDir !== '.' && $baseDir !== '') {
            if (str_ends_with($baseDir, '/public')) {
                $baseDir = dirname($baseDir);
            }
            if ($baseDir !== '/' && $baseDir !== '.') {
                return rtrim($baseDir, '/') . $path;
            }
        }
        return $path;
    }

    public static function asset(string $path): string
    {
        return self::url('/' . ltrim($path, '/'));
    }
}
