<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

class Auth
{
    public function handle(Request $request, Response $response): void
    {
        if (!Session::isAuthenticated()) {
            $response->redirect('/login');
        }

        Gate::reset();
        if (Gate::current() === null) {
            Session::invalidate();
            $response->redirect('/login');
        }
    }
}
