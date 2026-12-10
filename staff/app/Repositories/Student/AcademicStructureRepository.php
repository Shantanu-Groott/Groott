<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Auth\ScopeFilter;
use App\Core\Db;

class AcademicStructureRepository
{
    public function academicYears(): array
    {
        return Db::student()->query('SELECT * FROM academic_years ORDER BY is_current DESC, start_date DESC')->fetchAll();
    }

    public function departments(): array
    {
        return Db::student()->query('SELECT * FROM departments ORDER BY name ASC')->fetchAll();
    }

    public function classesScoped(ScopeFilter $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql(null, 'c.id', 'class', $params);
        $stmt = Db::student()->prepare(
            "SELECT c.*, d.name AS department_name, d.code AS department_code, ay.label AS academic_year_label
             FROM classes c
             LEFT JOIN departments d ON d.id = c.department_id
             LEFT JOIN academic_years ay ON ay.id = c.academic_year_id
             {$where}
             ORDER BY c.id ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function subjectsScoped(ScopeFilter $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql('s.id', null, 'subject', $params);
        $stmt = Db::student()->prepare(
            "SELECT s.*, d.name AS department_name, d.code AS department_code
             FROM subjects s
             LEFT JOIN departments d ON d.id = s.department_id
             {$where}
             ORDER BY s.code ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findSubject(int $id): ?array
    {
        $stmt = Db::student()->prepare('SELECT * FROM subjects WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findSubjectByCode(string $code): ?array
    {
        $stmt = Db::student()->prepare('SELECT * FROM subjects WHERE code = :code LIMIT 1');
        $stmt->execute(['code' => strtoupper(trim($code))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findClass(int $id): ?array
    {
        $stmt = Db::student()->prepare('SELECT * FROM classes WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findAcademicYear(int $id): ?array
    {
        $stmt = Db::student()->prepare('SELECT * FROM academic_years WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createSubject(int $departmentId, string $code, string $name, int $credits, string $instructorName, string $instructorTitle): int
    {
        $pdo = Db::student();
        $pdo->prepare(
            'INSERT INTO subjects (department_id, code, name, credits, instructor_name, instructor_title)
             VALUES (:dept, :code, :name, :credits, :inst, :title)'
        )->execute([
            'dept'    => $departmentId,
            'code'    => strtoupper(trim($code)),
            'name'    => trim($name),
            'credits' => max(1, $credits),
            'inst'    => $instructorName !== '' ? $instructorName : 'Faculty Lead',
            'title'   => $instructorTitle !== '' ? $instructorTitle : 'Instructor',
        ]);
        return (int)$pdo->lastInsertId();
    }

    public function createBatch(int $departmentId, int $academicYearId, string $name, string $division): int
    {
        $pdo = Db::student();
        $pdo->prepare(
            'INSERT INTO classes (department_id, academic_year_id, name, division)
             VALUES (:dept, :ay, :name, :div)'
        )->execute([
            'dept' => $departmentId,
            'ay'   => $academicYearId,
            'name' => trim($name),
            'div'  => trim($division) !== '' ? trim($division) : null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public function enrollmentsScoped(ScopeFilter $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql('se.subject_id', 'st.class_id', 'subject_class', $params);
        $stmt = Db::student()->prepare(
            "SELECT se.id, se.student_id, se.subject_id, se.status, se.progress_pct, se.enrolled_at,
                    u.full_name AS student_name, st.roll_no, st.class_id,
                    c.name AS class_name, sub.code AS subject_code, sub.name AS subject_name
             FROM student_enrollments se
             JOIN students st ON st.id = se.student_id
             JOIN users u ON u.id = st.user_id
             LEFT JOIN classes c ON c.id = st.class_id
             JOIN subjects sub ON sub.id = se.subject_id
             {$where}
             ORDER BY se.id DESC LIMIT 100"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function enrollStudent(int $studentId, int $subjectId): void
    {
        Db::student()->prepare(
            "INSERT INTO student_enrollments (student_id, subject_id, status, progress_pct)
             VALUES (:sid, :subid, 'enrolled', 0)
             ON DUPLICATE KEY UPDATE status = 'enrolled'"
        )->execute(['sid' => $studentId, 'subid' => $subjectId]);
    }
}
