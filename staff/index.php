<?php
declare(strict_types=1);

/**
 * Kalavanta Edutech Staff ERP - Built-in Server Router & Front Proxy
 *
 * Supports:
 *   1) php -S localhost:8000 -t public
 *   2) php -S localhost:8000 index.php
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
$publicPath = __DIR__ . '/public';
$realPublic = realpath($publicPath);

if ($realPublic !== false && $uri !== '/' && !str_contains($uri, "\0")) {
    $relative = ltrim(str_replace('\\', '/', $uri), '/');
    $segments = array_filter(explode('/', $relative), static fn(string $s): bool => $s !== '');
    $hasHiddenSegment = false;
    foreach ($segments as $seg) {
        if (str_starts_with($seg, '.')) {
            $hasHiddenSegment = true;
            break;
        }
    }

    if (!$hasHiddenSegment) {
        $candidate = realpath($realPublic . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative));
        if (
            $candidate !== false &&
            str_starts_with($candidate, $realPublic . DIRECTORY_SEPARATOR) &&
            is_file($candidate)
        ) {
            $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
            $mimes = [
                'css'   => 'text/css; charset=utf-8',
                'js'    => 'application/javascript; charset=utf-8',
                'png'   => 'image/png',
                'jpg'   => 'image/jpeg',
                'jpeg'  => 'image/jpeg',
                'gif'   => 'image/gif',
                'svg'   => 'image/svg+xml',
                'ico'   => 'image/x-icon',
                'woff'  => 'font/woff',
                'woff2' => 'font/woff2',
                'ttf'   => 'font/ttf',
                'json'  => 'application/json',
                'pdf'   => 'application/pdf',
            ];
            if (isset($mimes[$ext])) {
                header('Content-Type: ' . $mimes[$ext]);
                readfile($candidate);
                exit;
            }
        }
    }
}

$_SERVER['DOCUMENT_ROOT'] = $publicPath;
if (empty($_SERVER['SCRIPT_NAME']) || $_SERVER['SCRIPT_NAME'] === '/index.php') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
}
$_SERVER['SCRIPT_FILENAME'] = $publicPath . '/index.php';

require_once $publicPath . '/index.php';
