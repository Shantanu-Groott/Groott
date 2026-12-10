<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

class MustChangePassword
{
    public function handle(Request $request, Response $response): void
    {
        if (Session::isAuthenticated() && Session::mustChangePassword()) {
            $uri = $request->getUri();
            if ($uri !== '/account/password' && $uri !== '/logout') {
                $response->redirect('/account/password');
            }
        }
    }
}
