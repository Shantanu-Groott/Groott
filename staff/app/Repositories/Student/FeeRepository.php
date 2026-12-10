<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Auth\ScopeFilter;
use App\Core\Db;

class FeeRepository
{
    public function allScoped(ScopeFilter $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql(null, 'st.class_id', 'class', $params);
        $stmt = Db::student()->prepare(
            "SELECT f.id, f.student_id, f.title, f.amount, f.due_date, f.status,
                    u.full_name AS student_name, st.roll_no, st.class_id,
                    COALESCE((SELECT SUM(fp.amount) FROM fee_payments fp WHERE fp.fee_id = f.id), 0) AS paid_amount
             FROM fees f
             JOIN students st ON st.id = f.student_id
             JOIN users u ON u.id = st.user_id
             {$where}
             ORDER BY f.due_date DESC, f.id DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function create(int $studentId, string $title, float $amount, string $dueDate): int
    {
        $pdo = Db::student();
        $pdo->prepare(
            "INSERT INTO fees (student_id, title, amount, due_date, status)
             VALUES (:sid, :title, :amt, :due, 'unpaid')"
        )->execute(['sid' => $studentId, 'title' => trim($title), 'amt' => $amount, 'due' => $dueDate]);
        return (int)$pdo->lastInsertId();
    }

    public function delete(int $id): void
    {
        Db::student()->prepare('DELETE FROM fees WHERE id = :id')->execute(['id' => $id]);
    }
}
