<?php

// ----------------------------------------------------
// Single Front Controller & Bootstrap Entry Point
// ----------------------------------------------------

define('APP_START', microtime(true));
define('ROOT_PATH', dirname(__DIR__));

require_once ROOT_PATH . '/app/Core/Env.php';
\App\Core\Env::load(ROOT_PATH . '/.env');

date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Kolkata');

// Register PSR-4 Autoloader (Native fallback if Composer vendor/autoload isn't run yet)
if (file_exists(ROOT_PATH . '/vendor/autoload.php')) {
    require_once ROOT_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(function ($class) {
        $prefix = 'App\\';
        $baseDir = ROOT_PATH . '/app/';

        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }

        $relativeClass = substr($class, $len);
        $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

        if (file_exists($file)) {
            require $file;
        }
    });
}

// Apply security headers & start DB-backed session handling
\App\Core\SecurityHeaders::apply();
\App\Core\Session::start();

// Initialize HTTP Context & Routing
$request = new \App\Core\Request();
$response = new \App\Core\Response();
$router = new \App\Core\Router($request, $response);

// Load Web Routes & Dispatch
require ROOT_PATH . '/routes/web.php';

try {
    $router->dispatch();
} catch (\Throwable $e) {
    \App\Services\Logger::error('http.unhandled_exception', [
        'exception' => get_class($e),
        'message'   => $e->getMessage(),
        'file'      => $e->getFile(),
        'line'      => $e->getLine(),
    ]);
    if (filter_var(getenv('APP_DEBUG'), FILTER_VALIDATE_BOOLEAN)) {
        http_response_code(500);
        echo "<h1>Application Error</h1>";
        echo "<p><strong>Message:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
    } else {
        $response->setStatusCode(500);
        \App\Core\View::render('errors.500', [
            'title' => 'Server Error',
            'message' => 'An error occurred while processing your request.'
        ]);
    }
}
