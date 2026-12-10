<?php
declare(strict_types=1);

define('APP_START', microtime(true));
define('ROOT_PATH', dirname(__DIR__));

require_once ROOT_PATH . '/app/Core/Env.php';
\App\Core\Env::load(ROOT_PATH . '/.env');

$appConfig = require ROOT_PATH . '/config/app.php';
date_default_timezone_set($appConfig['timezone'] ?? 'Asia/Kolkata');

if (is_file(ROOT_PATH . '/vendor/autoload.php')) {
    require_once ROOT_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'App\\';
        $baseDir = ROOT_PATH . '/app/';
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }
        $relative = substr($class, $len);
        $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

require_once ROOT_PATH . '/app/Core/helpers.php';

\App\Core\SecurityHeaders::apply();
\App\Core\Session::start();

$request = new \App\Core\Request();
$response = new \App\Core\Response();
$router = new \App\Core\Router($request, $response);

require_once ROOT_PATH . '/routes/web.php';

try {
    $router->dispatch();
} catch (\App\Core\Exceptions\HttpException $e) {
    $code = $e->getStatusCode();
    $response->setStatusCode($code);
    $view = in_array($code, [403, 404], true) ? "errors.{$code}" : 'errors.500';
    \App\Core\View::render($view, [
        'title'    => $code === 403 ? 'Access Denied' : ($code === 404 ? 'Page Not Found' : 'Server Error'),
        'message'  => $e->getMessage(),
        'homePath' => \App\Auth\Gate::firstAllowedPath(),
    ]);
} catch (\Throwable $e) {
    error_log('EduLMS staff uncaught [' . \App\Core\Request::requestId() . '] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $response->setStatusCode(500);
    $debug = (bool)($appConfig['debug'] ?? false);
    \App\Core\View::render('errors.500', [
        'title'   => 'Server Error',
        'debug'   => $debug,
        'message' => $debug
            ? get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
            : 'Please try again shortly.',
    ]);
}
