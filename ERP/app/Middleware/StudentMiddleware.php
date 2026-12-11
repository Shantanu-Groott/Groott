<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Student;
use App\Services\Logger;

/**
 * Centralized Student Role & Profile Ownership Guard.
 * Enforces `user_role === 'student'` and resolves/caches the active `students` record once per request.
 */
final class StudentMiddleware
{
    public function handle(Request $request, Response $response): void
    {
        $userId = (int)Session::get('user_id', 0);
        $role   = strtolower(trim((string)Session::get('user_role', 'student')));

        if ($userId <= 0 || $role !== 'student') {
            Logger::security('authz.role_denied', ['user_id' => $userId, 'role' => $role]);
            $this->deny($request, $response, 403, 'Access Forbidden', 'Student role required for this resource.');
            exit;
        }

        $student = Student::findByUserId($userId);
        if (!$student) {
            Logger::security('authz.student_profile_missing', ['user_id' => $userId]);
            $this->deny(
                $request,
                $response,
                403,
                'Profile Not Provisioned',
                'Your student academic profile is not provisioned yet. Please contact administration.'
            );
            exit;
        }

        Student::setCurrent($student);
    }

    private function deny(Request $request, Response $response, int $status, string $title, string $message): void
    {
        $acceptsJson = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || $request->isPost();

        if ($acceptsJson) {
            $response->json(['success' => false, 'message' => $message], $status);
            return;
        }

        $response->setStatusCode($status);
        View::render('errors.403', [
            'title'   => $title,
            'message' => $message,
        ]);
    }
}
