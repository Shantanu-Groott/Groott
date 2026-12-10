<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Auth\ScopeFilter;
use App\Core\Db;

class AttendanceRepository
{
    /**
     * Generates the expected student roster from active enrollments in (subject_id, class_id)
     * merged with any existing attendance record on $date.
     */
    public function rosterFor(int $subjectId, int $classId, string $date): array
    {
        $stmt = Db::student()->prepare(
            "SELECT st.id AS student_id, st.roll_no, u.full_name AS student_name,
                    a.status AS current_status, a.remarks AS current_remarks
             FROM student_enrollments se
             JOIN students st ON st.id = se.student_id
             JOIN users u ON u.id = st.user_id
             LEFT JOIN attendance a
               ON a.student_id = st.id AND a.subject_id = se.subject_id AND a.date = :dt
             WHERE se.subject_id = :subid
               AND st.class_id = :cid
               AND se.status = 'enrolled'
               AND u.status = 'active'
             ORDER BY st.roll_no ASC"
        );
        $stmt->execute([
            'dt'    => $date,
            'subid' => $subjectId,
            'cid'   => $classId,
        ]);
        return $stmt->fetchAll();
    }

    public function isEnrolledInRoster(int $studentId, int $subjectId, int $classId): bool
    {
        $stmt = Db::student()->prepare(
            "SELECT 1
             FROM student_enrollments se
             JOIN students st ON st.id = se.student_id
             WHERE se.student_id = :sid
               AND se.subject_id = :subid
               AND st.class_id = :cid
               AND se.status = 'enrolled'
             LIMIT 1"
        );
        $stmt->execute(['sid' => $studentId, 'subid' => $subjectId, 'cid' => $classId]);
        return (bool)$stmt->fetchColumn();
    }

    public function upsertRecord(int $studentId, int $subjectId, string $date, string $status, ?string $remarks): void
    {
        Db::student()->prepare(
            'INSERT INTO attendance (student_id, subject_id, date, status, remarks)
             VALUES (:sid, :subid, :dt, :st, :rem)
             ON DUPLICATE KEY UPDATE
               status = VALUES(status),
               remarks = VALUES(remarks)'
        )->execute([
            'sid'   => $studentId,
            'subid' => $subjectId,
            'dt'    => $date,
            'st'    => $status,
            'rem'   => ($remarks !== null && $remarks !== '') ? mb_substr($remarks, 0, 150) : null,
        ]);
    }

    public function recentScoped(ScopeFilter $scope, int $limit = 30): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql('a.subject_id', 'st.class_id', 'subject_class', $params);
        $stmt = Db::student()->prepare(
            "SELECT a.id, a.student_id, a.subject_id, a.date, a.status, a.remarks,
                    st.roll_no, st.class_id, u.full_name AS student_name,
                    sub.code AS subject_code, sub.name AS subject_name,
                    c.name AS class_name
             FROM attendance a
             JOIN students st ON st.id = a.student_id
             JOIN users u ON u.id = st.user_id
             JOIN subjects sub ON sub.id = a.subject_id
             LEFT JOIN classes c ON c.id = st.class_id
             {$where}
             ORDER BY a.date DESC, a.id DESC
             LIMIT {$limit}"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function summaryScoped(ScopeFilter $scope, ?string $fromDate = null, ?string $toDate = null): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $conds = [];
        if (!$scope->isAll()) {
            $conds[] = $scope->toSql('a.subject_id', 'st.class_id', 'subject_class', $params);
        }
        if ($fromDate !== null && $fromDate !== '') {
            $conds[] = 'a.date >= ?';
            $params[] = $fromDate;
        }
        if ($toDate !== null && $toDate !== '') {
            $conds[] = 'a.date <= ?';
            $params[] = $toDate;
        }
        $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

        $stmt = Db::student()->prepare(
            "SELECT sub.code AS subject_code, sub.name AS subject_name, c.name AS class_name,
                    COUNT(*) AS total_records,
                    SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_count,
                    SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent_count,
                    SUM(CASE WHEN a.status IN ('late','excused') THEN 1 ELSE 0 END) AS other_count
             FROM attendance a
             JOIN students st ON st.id = a.student_id
             JOIN subjects sub ON sub.id = a.subject_id
             LEFT JOIN classes c ON c.id = st.class_id
             {$where}
             GROUP BY sub.id, sub.code, sub.name, c.id, c.name
             ORDER BY sub.code ASC, c.name ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
