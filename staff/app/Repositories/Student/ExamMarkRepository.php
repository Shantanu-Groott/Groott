<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Auth\ScopeFilter;
use App\Core\Db;

class ExamMarkRepository
{
    public function examsScoped(ScopeFilter $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql(null, 'e.class_id', 'class', $params);
        $stmt = Db::student()->prepare(
            "SELECT e.*, c.name AS class_name
             FROM exams e
             LEFT JOIN classes c ON c.id = e.class_id
             {$where}
             ORDER BY e.exam_date DESC, e.id DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findExam(int $examId): ?array
    {
        $stmt = Db::student()->prepare('SELECT * FROM exams WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $examId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createExam(int $classId, string $name, ?string $examDate): int
    {
        $pdo = Db::student();
        $pdo->prepare('INSERT INTO exams (class_id, name, exam_date) VALUES (:cid, :name, :dt)')
            ->execute(['cid' => $classId, 'name' => trim($name), 'dt' => $examDate ?: null]);
        return (int)$pdo->lastInsertId();
    }

    public function rosterForExamSubject(int $examId, int $subjectId, int $classId): array
    {
        $stmt = Db::student()->prepare(
            "SELECT st.id AS student_id, st.roll_no, u.full_name AS student_name,
                    m.marks_obtained, m.max_marks
             FROM student_enrollments se
             JOIN students st ON st.id = se.student_id
             JOIN users u ON u.id = st.user_id
             LEFT JOIN marks m ON m.exam_id = :eid AND m.student_id = st.id AND m.subject_id = se.subject_id
             WHERE se.subject_id = :subid AND st.class_id = :cid AND se.status = 'enrolled'
             ORDER BY st.roll_no ASC"
        );
        $stmt->execute(['eid' => $examId, 'subid' => $subjectId, 'cid' => $classId]);
        return $stmt->fetchAll();
    }

    public function findMark(int $examId, int $studentId, int $subjectId): ?array
    {
        $stmt = Db::student()->prepare(
            'SELECT * FROM marks WHERE exam_id = :eid AND student_id = :sid AND subject_id = :subid LIMIT 1'
        );
        $stmt->execute(['eid' => $examId, 'sid' => $studentId, 'subid' => $subjectId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function saveMark(int $examId, int $studentId, int $subjectId, float $obtained, float $max): void
    {
        Db::student()->prepare(
            'INSERT INTO marks (exam_id, student_id, subject_id, marks_obtained, max_marks)
             VALUES (:eid, :sid, :subid, :obt, :max)
             ON DUPLICATE KEY UPDATE
               marks_obtained = VALUES(marks_obtained),
               max_marks = VALUES(max_marks)'
        )->execute([
            'eid'   => $examId,
            'sid'   => $studentId,
            'subid' => $subjectId,
            'obt'   => $obtained,
            'max'   => $max,
        ]);
    }

    public function recentMarksScoped(ScopeFilter $scope, int $limit = 40): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql('m.subject_id', 'st.class_id', 'subject_class', $params);
        $stmt = Db::student()->prepare(
            "SELECT m.id, m.exam_id, m.student_id, m.subject_id, m.marks_obtained, m.max_marks,
                    e.name AS exam_name, e.exam_date,
                    sub.code AS subject_code, sub.name AS subject_name,
                    st.roll_no, st.class_id, u.full_name AS student_name, c.name AS class_name
             FROM marks m
             JOIN exams e ON e.id = m.exam_id
             JOIN students st ON st.id = m.student_id
             JOIN users u ON u.id = st.user_id
             JOIN subjects sub ON sub.id = m.subject_id
             LEFT JOIN classes c ON c.id = st.class_id
             {$where}
             ORDER BY m.id DESC LIMIT {$limit}"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function summaryScoped(ScopeFilter $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql('m.subject_id', 'st.class_id', 'subject_class', $params);
        $stmt = Db::student()->prepare(
            "SELECT sub.code AS subject_code, sub.name AS subject_name, e.name AS exam_name,
                    COUNT(*) AS graded_count,
                    ROUND(AVG((m.marks_obtained / NULLIF(m.max_marks, 0)) * 100), 1) AS avg_pct
             FROM marks m
             JOIN exams e ON e.id = m.exam_id
             JOIN students st ON st.id = m.student_id
             JOIN subjects sub ON sub.id = m.subject_id
             {$where}
             GROUP BY sub.id, sub.code, sub.name, e.id, e.name
             ORDER BY e.exam_date DESC, sub.code ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
