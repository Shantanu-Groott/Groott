<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class Student
{
    private static ?array $currentStudent = null;

    public static function setCurrent(?array $student): void
    {
        self::$currentStudent = $student;
    }

    public static function getCurrent(): ?array
    {
        return self::$currentStudent;
    }

    /**
     * Centralized active-student accessor shared across Student controllers.
     * Reuses middleware-resolved profile when available and renders standardized 403 otherwise.
     */
    public static function requireCurrent(\App\Core\Response $response, bool $asJson = false): ?array
    {
        if (self::$currentStudent !== null) {
            return self::$currentStudent;
        }

        $userId = (int)\App\Core\Session::get('user_id', 0);
        $student = $userId > 0 ? self::findByUserId($userId) : null;
        if (!$student) {
            if ($asJson) {
                $response->json(['success' => false, 'message' => 'Student profile not found.'], 403);
            } else {
                $response->setStatusCode(403);
                \App\Core\View::render('errors.403', [
                    'title'   => 'Profile Not Provisioned',
                    'message' => 'Your student academic profile is not provisioned yet. Please contact administration.',
                ]);
            }
            return null;
        }

        self::$currentStudent = $student;
        return $student;
    }

    public static function all(): array
    {
        $db = Database::getConnection();
        $stmt = $db->query("
            SELECT s.*, u.full_name as name, u.email, u.username, u.phone, u.status, 
                   c.name as class_name, c.division, d.name as department_name,
                   ay.label as academic_year_label
            FROM students s
            JOIN users u ON s.user_id = u.id
            JOIN classes c ON s.class_id = c.id
            JOIN departments d ON c.department_id = d.id
            LEFT JOIN academic_years ay ON c.academic_year_id = ay.id
            ORDER BY s.id DESC
        ");
        return $stmt->fetchAll();
    }

    public static function findById(int $id): ?array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT s.*, u.full_name as name, u.email, u.username, u.phone, u.status, 
                   c.name as class_name, c.division, d.name as department_name,
                   ay.label as academic_year_label
            FROM students s
            JOIN users u ON s.user_id = u.id
            JOIN classes c ON s.class_id = c.id
            JOIN departments d ON c.department_id = d.id
            LEFT JOIN academic_years ay ON c.academic_year_id = ay.id
            WHERE s.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByUserId(int $userId): ?array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT s.*, u.full_name as name, u.email, u.phone, 
                   c.name as class_name, c.division, d.name as department_name,
                   ay.label as academic_year_label
            FROM students s
            JOIN users u ON s.user_id = u.id
            JOIN classes c ON s.class_id = c.id
            JOIN departments d ON c.department_id = d.id
            LEFT JOIN academic_years ay ON c.academic_year_id = ay.id
            WHERE s.user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByClass(int $classId): array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT s.*, u.full_name as name, u.email
            FROM students s
            JOIN users u ON s.user_id = u.id
            WHERE s.class_id = :class_id
            ORDER BY s.roll_no ASC
        ");
        $stmt->execute(['class_id' => $classId]);
        return $stmt->fetchAll();
    }

    public static function create(array $data): int
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            INSERT INTO students (user_id, roll_no, class_id, dob, guardian_name, guardian_phone, admitted_on)
            VALUES (:user_id, :roll_no, :class_id, :dob, :guardian_name, :guardian_phone, :admitted_on)
        ");
        $stmt->execute([
            'user_id' => $data['user_id'],
            'roll_no' => $data['roll_no'],
            'class_id' => $data['class_id'],
            'dob' => $data['dob'] ?? null,
            'guardian_name' => $data['guardian_name'] ?? null,
            'guardian_phone' => $data['guardian_phone'] ?? null,
            'admitted_on' => $data['admitted_on'] ?? date('Y-m-d'),
        ]);
        return (int)$db->lastInsertId();
    }

    public static function updateProfile(int $studentId, array $data): bool
    {
        $allowed = ['track_enrolled', 'bio', 'github_url', 'linkedin_url', 'dob', 'guardian_name', 'guardian_phone'];
        $sets = [];
        $params = ['id' => $studentId];

        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $data[$col];
            }
        }

        if (empty($sets)) {
            return true;
        }

        $db = Database::getConnection();
        $sql = "UPDATE students SET " . implode(', ', $sets) . " WHERE id = :id";
        return $db->prepare($sql)->execute($params);
    }

    public static function getCurrentAcademicYearLabel(): string
    {
        try {
            $db = Database::getConnection();
            $label = $db->query('SELECT label FROM academic_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1')->fetchColumn();
            return $label ? (string)$label : '—';
        } catch (\Throwable $e) {
            \App\Services\Logger::error('student.academic_year_lookup_failed', ['error' => $e->getMessage()]);
            return '—';
        }
    }

    public static function count(): int
    {
        try {
            $db = Database::getConnection();
            return (int)$db->query("SELECT COUNT(*) FROM students")->fetchColumn();
        } catch (\Throwable $e) {
            \App\Services\Logger::error('student.count_failed', ['error' => $e->getMessage()]);
            return 0;
        }
    }
}
