<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Fee
{
    public static function all(): array
    {
        $db = Database::getConnection();
        $stmt = $db->query("
            SELECT f.*, u.full_name as student_name, s.roll_no, c.name as class_name, c.division,
                   COALESCE(SUM(CASE WHEN fp.status = 'verified' THEN fp.amount ELSE 0 END), 0) as paid_amount,
                   COALESCE(SUM(CASE WHEN fp.status = 'pending_verification' THEN fp.amount ELSE 0 END), 0) as pending_amount
            FROM fees f
            JOIN students s ON f.student_id = s.id
            JOIN users u ON s.user_id = u.id
            JOIN classes c ON s.class_id = c.id
            LEFT JOIN fee_payments fp ON f.id = fp.fee_id
            GROUP BY f.id
            ORDER BY f.due_date ASC
        ");
        return $stmt->fetchAll();
    }

    public static function getByStudent(int $studentId): array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT f.*,
                   COALESCE(SUM(CASE WHEN fp.status = 'verified' THEN fp.amount ELSE 0 END), 0) as paid_amount,
                   COALESCE(SUM(CASE WHEN fp.status = 'pending_verification' THEN fp.amount ELSE 0 END), 0) as pending_amount
            FROM fees f
            LEFT JOIN fee_payments fp ON f.id = fp.fee_id
            WHERE f.student_id = :student_id
            GROUP BY f.id
            ORDER BY FIELD(f.status, 'unpaid', 'partial', 'paid'), f.due_date ASC
        ");
        $stmt->execute(['student_id' => $studentId]);
        return $stmt->fetchAll();
    }

    public static function findByIdForStudent(int $feeId, int $studentId): ?array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT f.*,
                   COALESCE(SUM(CASE WHEN fp.status = 'verified' THEN fp.amount ELSE 0 END), 0) as paid_amount,
                   COALESCE(SUM(CASE WHEN fp.status = 'pending_verification' THEN fp.amount ELSE 0 END), 0) as pending_amount
            FROM fees f
            LEFT JOIN fee_payments fp ON f.id = fp.fee_id
            WHERE f.id = :id AND f.student_id = :student_id
            GROUP BY f.id
            LIMIT 1
        ");
        $stmt->execute(['id' => $feeId, 'student_id' => $studentId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getPaymentsByStudent(int $studentId): array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT fp.*, f.title as fee_title, f.amount as fee_total, f.due_date
            FROM fee_payments fp
            JOIN fees f ON fp.fee_id = f.id
            WHERE f.student_id = :student_id
            ORDER BY fp.paid_at DESC, fp.id DESC
        ");
        $stmt->execute(['student_id' => $studentId]);
        return $stmt->fetchAll();
    }

    public static function submitPendingPayment(int $feeId, float $amount, string $method, string $txnRef, ?string $notes = null): int
    {
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $lockFee = $db->prepare('SELECT id, amount FROM fees WHERE id = :id LIMIT 1 FOR UPDATE');
            $lockFee->execute(['id' => $feeId]);
            $feeRow = $lockFee->fetch();
            if (!$feeRow) {
                throw new \RuntimeException('Fee invoice not found.', 404);
            }

            $sumStmt = $db->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN status = 'verified' THEN amount ELSE 0 END), 0) AS verified_paid,
                    COALESCE(SUM(CASE WHEN status = 'pending_verification' THEN amount ELSE 0 END), 0) AS pending_amt
                FROM fee_payments
                WHERE fee_id = :fid
                FOR UPDATE
            ");
            $sumStmt->execute(['fid' => $feeId]);
            $totals = $sumStmt->fetch() ?: ['verified_paid' => 0, 'pending_amt' => 0];

            $remaining = max(0.0, round((float)$feeRow['amount'] - (float)$totals['verified_paid'] - (float)$totals['pending_amt'], 2));
            if ($remaining <= 0.0) {
                throw new \RuntimeException('This invoice is already settled or has payments awaiting verification.', 409);
            }
            if ($amount > ($remaining + 0.01)) {
                throw new \RuntimeException('Amount exceeds remaining unsubmitted balance of ₹' . number_format($remaining, 2) . '.', 422);
            }

            $stmt = $db->prepare("
                INSERT INTO fee_payments (fee_id, amount, method, txn_ref, status, notes, paid_at)
                VALUES (:fee_id, :amount, :method, :txn_ref, 'pending_verification', :notes, UTC_TIMESTAMP())
            ");
            $stmt->execute([
                'fee_id'  => $feeId,
                'amount'  => $amount,
                'method'  => $method,
                'txn_ref' => $txnRef,
                'notes'   => $notes,
            ]);
            $payId = (int)$db->lastInsertId();
            $db->commit();
            return $payId;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function getTotalRevenue(): float
    {
        try {
            $db = Database::getConnection();
            return (float)$db->query("SELECT SUM(amount) FROM fee_payments WHERE status = 'verified'")->fetchColumn() ?: 0.0;
        } catch (\Throwable $e) {
            \App\Services\Logger::error('fee.total_revenue_query_failed', ['error' => $e->getMessage()]);
            return 0.0;
        }
    }
}
