<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Auth\ScopeFilter;
use App\Core\Db;
use InvalidArgumentException;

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
                    COALESCE((SELECT SUM(fp.amount) FROM fee_payments fp WHERE fp.fee_id = f.id AND fp.status = 'verified'), 0) AS paid_amount,
                    COALESCE((SELECT SUM(fp.amount) FROM fee_payments fp WHERE fp.fee_id = f.id AND fp.status = 'pending_verification'), 0) AS pending_amount
             FROM fees f
             JOIN students st ON st.id = f.student_id
             JOIN users u ON u.id = st.user_id
             {$where}
             ORDER BY f.due_date DESC, f.id DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function paymentsScoped(ScopeFilter $scope, ?string $statusFilter = null): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $conds = [];
        if (!$scope->isAll()) {
            $conds[] = $scope->toSql(null, 'st.class_id', 'class', $params);
        }
        if ($statusFilter !== null && in_array($statusFilter, ['pending_verification', 'verified', 'rejected'], true)) {
            $conds[] = 'fp.status = ?';
            $params[] = $statusFilter;
        }
        $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

        $stmt = Db::student()->prepare(
            "SELECT fp.id, fp.fee_id, fp.amount, fp.method, fp.txn_ref, fp.status, fp.paid_at, fp.verified_by, fp.verified_at, fp.notes,
                    f.title AS fee_title, f.amount AS fee_total,
                    st.roll_no, st.class_id, u.full_name AS student_name
             FROM fee_payments fp
             JOIN fees f ON f.id = fp.fee_id
             JOIN students st ON st.id = f.student_id
             JOIN users u ON u.id = st.user_id
             {$where}
             ORDER BY FIELD(fp.status, 'pending_verification', 'verified', 'rejected'), fp.paid_at DESC, fp.id DESC
             LIMIT 100"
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

    public function reviewPayment(int $paymentId, string $decision, string $staffName): array
    {
        if (!in_array($decision, ['verified', 'rejected'], true)) {
            throw new InvalidArgumentException('Invalid payment verification decision.');
        }

        $pdo = Db::student();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM fee_payments WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $paymentId]);
            $payment = $stmt->fetch();
            if (!$payment) {
                throw new InvalidArgumentException('Payment record not found.');
            }

            $pdo->prepare(
                'UPDATE fee_payments SET status = :st, verified_by = :by, verified_at = UTC_TIMESTAMP() WHERE id = :id'
            )->execute([
                'st' => $decision,
                'by' => mb_substr($staffName, 0, 120),
                'id' => $paymentId,
            ]);

            $feeId = (int)$payment['fee_id'];
            $sumStmt = $pdo->prepare(
                "SELECT f.amount AS fee_amount,
                        COALESCE(SUM(CASE WHEN fp.status = 'verified' THEN fp.amount ELSE 0 END), 0) AS total_paid
                 FROM fees f
                 LEFT JOIN fee_payments fp ON fp.fee_id = f.id
                 WHERE f.id = :fid
                 GROUP BY f.id"
            );
            $sumStmt->execute(['fid' => $feeId]);
            $row = $sumStmt->fetch();

            $newFeeStatus = 'unpaid';
            if ($row) {
                $totalPaid = (float)$row['total_paid'];
                $feeAmount = (float)$row['fee_amount'];
                if ($totalPaid + 0.009 >= $feeAmount) {
                    $newFeeStatus = 'paid';
                } elseif ($totalPaid > 0) {
                    $newFeeStatus = 'partial';
                }
            }

            $pdo->prepare('UPDATE fees SET status = :st WHERE id = :fid')
                ->execute(['st' => $newFeeStatus, 'fid' => $feeId]);

            $pdo->commit();
            return ['fee_id' => $feeId, 'payment_status' => $decision, 'fee_status' => $newFeeStatus];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function delete(int $id): void
    {
        Db::student()->prepare('DELETE FROM fees WHERE id = :id')->execute(['id' => $id]);
    }
}
