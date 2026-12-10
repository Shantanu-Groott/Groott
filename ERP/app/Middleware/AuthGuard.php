<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Db;
use App\Core\Response;
use App\Core\Session;

final class AuthGuard
{
    private const PENDING_ALLOWED = ['/change-password', '/logout'];

    public static function enforce(Response $response): bool
    {
        if (!Session::has('user_id')) {
            $response->redirect('/login');
            return false;
        }

        $userId = (int)Session::get('user_id', 0);
        if ($userId <= 0) {
            Session::invalidate();
            $response->redirect('/login');
            return false;
        }

        try {
            $stmt = Db::student()->prepare('SELECT status, must_change_password FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $userId]);
            $user = $stmt->fetch();
            if (!$user || $user['status'] !== 'active') {
                Session::invalidate();
                $response->redirect('/login');
                return false;
            }
            Session::set('_must_change', (int)$user['must_change_password'] === 1);
        } catch (\Throwable $e) {
            error_log('Student AuthGuard status check failed: ' . $e->getMessage());
            Session::invalidate();
            $response->redirect('/login');
            return false;
        }

        if (Session::get('_must_change') === true) {
            $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
            if (!in_array($path, self::PENDING_ALLOWED, true)) {
                $response->redirect('/change-password');
                return false;
            }
        }

        return true;
    }
}
