<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Core\Db;

class SubmissionRepository
{
    /** @return array<string, int> */
    public function countsByAssignment(): array
    {
        $rows = Db::student()->query(
            'SELECT assignment_id, COUNT(*) AS total FROM assessment_submissions GROUP BY assignment_id'
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[(string)$r['assignment_id']] = (int)$r['total'];
        }
        return $map;
    }

    public function find(int $id): ?array
    {
        $stmt = Db::student()->prepare('SELECT * FROM assessment_submissions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @param array<int, string>|null $assignmentIds Null means ALL */
    public function recentForAssignments(?array $assignmentIds, int $limit = 50): array
    {
        if ($assignmentIds !== null && $assignmentIds === []) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $params = [];
        $extra = '';
        if ($assignmentIds !== null) {
            $in = implode(',', array_fill(0, count($assignmentIds), '?'));
            $extra = " AND s.assignment_id IN ({$in})";
            $params = array_values($assignmentIds);
        }

        $stmt = Db::student()->prepare(
            "SELECT s.id, s.assignment_id, s.student_id, s.status, s.score, s.grade, s.feedback, s.updated_at
             FROM assessment_submissions s
             WHERE s.status IN ('submitted', 'graded', 'returned') {$extra}
             ORDER BY s.updated_at DESC LIMIT {$limit}"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if (!$rows) {
            return [];
        }

        $stRows = Db::student()->query(
            'SELECT st.id, st.roll_no, u.full_name FROM students st JOIN users u ON u.id = st.user_id'
        )->fetchAll();
        $stMap = [];
        foreach ($stRows as $st) {
            $stMap[(string)$st['id']] = $st;
        }

        foreach ($rows as &$r) {
            $st = $stMap[(string)$r['student_id']] ?? null;
            $r['student_name'] = $st['full_name'] ?? 'Student';
            $r['roll_number'] = $st['roll_no'] ?? (string)$r['student_id'];
        }
        unset($r);

        return $rows;
    }

    public function grade(int $id, int $score, string $grade, string $feedback, string $gradedBy): void
    {
        Db::student()->prepare(
            "UPDATE assessment_submissions
             SET status = 'graded', score = :score, grade = :grade, feedback = :feedback,
                 graded_by = :by, graded_at = UTC_TIMESTAMP()
             WHERE id = :id"
        )->execute([
            'id'       => $id,
            'score'    => $score,
            'grade'    => $grade,
            'feedback' => $feedback,
            'by'       => $gradedBy,
        ]);
    }
}
