<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

class CsrfMiddleware
{
    public function handle(Request $request, Response $response): void
    {
        if ($request->isPost()) {
            $token = $request->post('_csrf');
            if (!Csrf::verify(is_string($token) ? $token : null)) {
                Session::flash('error', 'Your session expired. Reload the page and try again.');
                $referer = (string)($_SERVER['HTTP_REFERER'] ?? '/');
                $path = parse_url($referer, PHP_URL_PATH) ?: '/';
                $response->redirect($path);
            }
        }
    }
}
