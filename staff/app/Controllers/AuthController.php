<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthService;
use App\Auth\Gate;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

class AuthController
{
    public function showLogin(Request $request, Response $response): void
    {
        if (Session::isAuthenticated()) {
            $response->redirect(Gate::firstAllowedPath() ?? '/');
        }
        View::render('auth.login', [
            'error'   => (string)(Session::flash('error') ?? ''),
            'message' => (string)(Session::flash('success') ?? ''),
        ]);
    }

    public function login(Request $request, Response $response): void
    {
        if (Session::isAuthenticated()) {
            $response->redirect(Gate::firstAllowedPath() ?? '/');
        }

        $csrfToken = $request->post('_csrf');
        if (!is_string($csrfToken) || !Csrf::verify($csrfToken)) {
            $response->setStatusCode(403);
            View::render('auth.login', ['error' => 'Your session expired. Reload the page and try again.']);
            return;
        }

        $identifier = $request->postStr('email');
        $password = (string)$request->post('password', '');
        if ($identifier === '' || $password === '') {
            View::render('auth.login', ['error' => 'Enter your identifier and password.']);
            return;
        }

        try {
            $result = (new AuthService())->attemptLogin($identifier, $password, $request->getIp());
        } catch (\Throwable $e) {
            error_log('EduLMS staff database lookup failed: ' . $e->getMessage());
            $response->setStatusCode(503);
            View::render('auth.login', ['error' => 'The staff portal database is unavailable.']);
            return;
        }

        if (!empty($result['ok'])) {
            $response->redirect((string)($result['redirect'] ?? '/'));
        }

        $response->setStatusCode(401);
        View::render('auth.login', ['error' => (string)($result['error'] ?? AuthService::GENERIC_LOGIN_ERROR)]);
    }

    public function logout(Request $request, Response $response): void
    {
        Session::logout();
        $response->redirect('/login');
    }

    public function showChangePassword(Request $request, Response $response): void
    {
        View::render('auth.password', [
            'title'   => 'Update Password',
            'active'  => '',
            'error'   => (string)(Session::flash('error') ?? ''),
            'message' => (string)(Session::flash('success') ?? ''),
        ], 'app');
    }

    public function changePassword(Request $request, Response $response): void
    {
        $new = (string)$request->post('new_password', '');
        $confirm = (string)$request->post('confirm_password', '');

        if (strlen($new) < 10 || $new !== $confirm) {
            Session::flash('error', 'Password must be at least 10 characters and match confirmation.');
            $response->redirect('/account/password');
        }

        (new AuthService())->changePassword(Session::staffId(), $new);
        Session::flash('success', 'Password updated.');
        $response->redirect(Gate::firstAllowedPath() ?? '/');
    }

    public function showTokenForm(Request $request, Response $response): void
    {
        $token = $request->getStr('token');
        View::render('auth.token', [
            'token' => $token,
            'error' => (string)(Session::flash('error') ?? ''),
        ]);
    }

    public function consumeToken(Request $request, Response $response): void
    {
        $csrfToken = $request->post('_csrf');
        if (!is_string($csrfToken) || !Csrf::verify($csrfToken)) {
            $response->setStatusCode(403);
            View::render('auth.token', ['token' => $request->postStr('token'), 'error' => 'Session expired. Reload and try again.']);
            return;
        }

        $token = $request->postStr('token');
        $password = (string)$request->post('password', '');
        $confirm = (string)$request->post('confirm_password', '');

        if ($token === '' || strlen($password) < 10 || $password !== $confirm) {
            View::render('auth.token', ['token' => $token, 'error' => 'Valid token and matching 10+ character password required.']);
            return;
        }

        if (!(new AuthService())->consumeToken($token, $password)) {
            View::render('auth.token', ['token' => $token, 'error' => 'Invite or reset link is invalid or expired.']);
            return;
        }

        Session::flash('success', 'Password set. You can sign in now.');
        $response->redirect('/login');
    }
}
