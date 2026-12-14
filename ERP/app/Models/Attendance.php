<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class Attendance
{
    public static function mark(array $data): bool
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            INSERT INTO attendance (student_id, subject_id, date, status, remarks)
            VALUES (:student_id, :subject_id, :date, :status, :remarks)
            ON DUPLICATE KEY UPDATE
                status = VALUES(status),
                remarks = VALUES(remarks)
        ");
        return $stmt->execute([
            'student_id' => $data['student_id'],
            'subject_id' => $data['subject_id'],
            'date' => $data['date'],
            'status' => $data['status'],
            'remarks' => $data['remarks'] ?? null,
        ]);
    }

    public static function getByStudent(int $studentId): array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT a.*, c.name as class_name, c.division, s.name as subject_name, s.code as subject_code,
                   s.instructor_name as faculty_name, s.instructor_title as faculty_designation
            FROM attendance a
            JOIN students st ON a.student_id = st.id
            JOIN classes c ON st.class_id = c.id
            JOIN subjects s ON a.subject_id = s.id
            WHERE a.student_id = :student_id
            ORDER BY a.date DESC
        ");
        $stmt->execute(['student_id' => $studentId]);
        return $stmt->fetchAll();
    }

    /**
     * SQL-paginated attendance records (`COUNT(*)` + `LIMIT`/`OFFSET`) with optional SQL status filter.
     */
    public static function getPageByStudent(int $studentId, string $statusFilter = 'all', int $page = 1, int $perPage = 20): array
    {
        $db = Database::getConnection();
        $allowedFilters = ['present', 'absent', 'late', 'excused'];
        $whereSql = 'WHERE a.student_id = :student_id';
        $params = ['student_id' => $studentId];
        if (in_array($statusFilter, $allowedFilters, true)) {
            $whereSql .= ' AND a.status = :status';
            $params['status'] = $statusFilter;
        }

        $cntStmt = $db->prepare("SELECT COUNT(*) FROM attendance a {$whereSql}");
        $cntStmt->execute($params);
        $total = (int)$cntStmt->fetchColumn();

        $perPage = max(1, min(100, $perPage));
        $clampedPage = \App\Core\Paginator::clampPage($page, $total, $perPage);
        $offset = ($clampedPage - 1) * $perPage;

        $sql = "
            SELECT a.*, c.name as class_name, c.division, s.name as subject_name, s.code as subject_code,
                   s.instructor_name as faculty_name, s.instructor_title as faculty_designation
            FROM attendance a
            JOIN students st ON a.student_id = st.id
            JOIN classes c ON st.class_id = c.id
            JOIN subjects s ON a.subject_id = s.id
            {$whereSql}
            ORDER BY a.date DESC, a.id DESC
            LIMIT :lim OFFSET :off
        ";
        $stmt = $db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return \App\Core\Paginator::fromSlice($stmt->fetchAll(), $total, $clampedPage, $perPage);
    }

    /**
     * Lightweight yearly summary rows for the 365/366-day GitHub-style attendance heatmap.
     */
    public static function getYearlyHeatmap(int $studentId, int $year): array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT a.date, a.status, s.code AS subject_code, s.name AS subject_name
            FROM attendance a
            JOIN subjects s ON a.subject_id = s.id
            WHERE a.student_id = :sid
              AND a.date >= :start_date
              AND a.date <= :end_date
            ORDER BY a.date ASC
        ");
        $stmt->execute([
            'sid'        => $studentId,
            'start_date' => sprintf('%04d-01-01', $year),
            'end_date'   => sprintf('%04d-12-31', $year),
        ]);
        return $stmt->fetchAll();
    }

    public static function getStudentStats(int $studentId): array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_days,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_days,
                SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused_days
            FROM attendance
            WHERE student_id = :student_id
        ");
        $stmt->execute(['student_id' => $studentId]);
        $stats = $stmt->fetch();
        $total = (int)($stats['total_days'] ?? 0);
        $present = (int)($stats['present_days'] ?? 0);
        $percentage = $total > 0 ? round(($present / $total) * 100, 1) : 0;
        $late = (int)($stats['late_days'] ?? 0);
        $excused = (int)($stats['excused_days'] ?? 0);
        
        return [
            'total' => $total,
            'present' => $present,
            'absent' => (int)($stats['absent_days'] ?? 0),
            'late' => $late,
            'excused' => $excused,
            'late_excused' => $late + $excused,
            'percentage' => $percentage,
        ];
    }
}
