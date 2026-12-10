<?php
declare(strict_types=1);

namespace App\Core;

class Request
{
    private array $get;
    private array $post;
    private array $server;
    private static ?string $requestId = null;

    public function __construct()
    {
        $this->get = $_GET;
        $this->post = $_POST;
        $this->server = $_SERVER;
    }

    public function getMethod(): string
    {
        return strtoupper((string)($this->server['REQUEST_METHOD'] ?? 'GET'));
    }

    public function getUri(): string
    {
        $uri = (string)($this->server['REQUEST_URI'] ?? '/');
        $pos = strpos($uri, '?');
        if ($pos !== false) {
            $uri = substr($uri, 0, $pos);
        }

        $scriptName = (string)($this->server['SCRIPT_NAME'] ?? '');
        $baseDir = str_replace('\\', '/', dirname($scriptName));
        if ($baseDir !== '/' && $baseDir !== '.' && $baseDir !== '') {
            if (str_starts_with($uri, $baseDir)) {
                $uri = substr($uri, strlen($baseDir));
            } elseif (str_ends_with($baseDir, '/public')) {
                $parent = dirname($baseDir);
                if ($parent !== '/' && $parent !== '.' && str_starts_with($uri, $parent)) {
                    $uri = substr($uri, strlen($parent));
                }
            }
        }

        $clean = '/' . ltrim(rtrim($uri, '/'), '/');
        return $clean === '' ? '/' : $clean;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->get[$key] ?? $default;
    }

    public function getStr(string $key, string $default = ''): string
    {
        return trim((string)($this->get[$key] ?? $default));
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $default;
    }

    public function postStr(string $key, string $default = ''): string
    {
        return trim((string)($this->post[$key] ?? $default));
    }

    public function postArray(string $key): array
    {
        return (array)($this->post[$key] ?? []);
    }

    public function isPost(): bool
    {
        return $this->getMethod() === 'POST';
    }

    public function getIp(): string
    {
        return substr((string)($this->server['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
    }

    public function getUserAgent(): string
    {
        return substr((string)($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public static function requestId(): string
    {
        if (self::$requestId === null) {
            self::$requestId = strtoupper(bin2hex(random_bytes(13)));
        }
        return self::$requestId;
    }
}
