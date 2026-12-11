<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\Logger;

class CsrfMiddleware
{
    private const AUTH_FORM_ROUTES = ['/login', '/forgot-password', '/reset-password'];

    public function handle(Request $request, Response $response): void
    {
        if ($request->isPost()) {
            $token = $request->input('_csrf');
            if (!Csrf::verify(is_string($token) ? $token : null)) {
                $uri = $request->getUri();
                Logger::security('csrf.verification_failed', [
                    'uri'         => $uri,
                    'has_token'   => is_string($token) && $token !== '',
                    'has_session' => Session::has('_csrf'),
                ]);

                // Check if DB session store is actually reachable (surface real DB config issues clearly)
                $dbOk = true;
                try {
                    Db::student()->query('SELECT 1');
                } catch (\Throwable $e) {
                    $dbOk = false;
                    Logger::error('session.db_unavailable_on_csrf', ['error' => $e->getMessage()]);
                }

                $acceptsJson = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
                    || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
                if ($acceptsJson) {
                    $response->json([
                        'success' => false,
                        'message' => $dbOk
                            ? 'Security token expired. Please refresh and try again.'
                            : 'Database connection unavailable. Please try again shortly.',
                    ], $dbOk ? 419 : 503);
                    exit;
                }

                if ($dbOk && in_array($uri, self::AUTH_FORM_ROUTES, true)) {
                    Session::flash('error', 'Your session expired. Please refresh and sign in again.');
                    $response->redirect($uri);
                    exit;
                }

                $response->setStatusCode($dbOk ? 419 : 503);
                View::render('errors.500', [
                    'code'    => $dbOk ? 419 : 503,
                    'title'   => $dbOk ? 'Page Expired' : 'Service Temporarily Unavailable',
                    'message' => $dbOk
                        ? 'CSRF verification failed or session expired. Please refresh and try again.'
                        : 'Database service unavailable. Please check server logs or retry shortly.',
                ]);
                exit;
            }
        }
    }
}
