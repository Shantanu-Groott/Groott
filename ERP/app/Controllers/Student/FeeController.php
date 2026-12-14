<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Fee;
use App\Models\Student;
use App\Services\AuditService;
use App\Services\Logger;

class FeeController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));

        $dbError = null;
        try {
            $rawFees = Fee::getByStudent($studentId);
            $payments = Fee::getPaymentsByStudent($studentId);
        } catch (\Throwable $e) {
            Logger::error('fees.load_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $response->setStatusCode(503);
            $rawFees = [];
            $payments = [];
            $dbError = 'Fee invoices and payment history are temporarily unavailable because the database could not be reached.';
        }

        $totalBilled = 0.0;
        $totalPaid = 0.0;
        $totalPendingVerification = 0.0;
        $outstandingBalance = 0.0;
        $pendingCount = 0;
        $paidCount = 0;
        $nextDueDate = null;

        $fees = [];
        foreach ($rawFees as $f) {
            $amount = (float)$f['amount'];
            $paid = min($amount, (float)$f['paid_amount']);
            $pendingVer = max(0.0, (float)($f['pending_amount'] ?? 0.0));
            $balance = max(0.0, round($amount - $paid, 2));

            $totalBilled += $amount;
            $totalPaid += $paid;
            $totalPendingVerification += $pendingVer;
            $outstandingBalance += $balance;

            if ($balance <= 0.01) {
                $paidCount++;
                $computedStatus = 'paid';
            } else {
                $pendingCount++;
                $computedStatus = ($paid > 0) ? 'partial' : 'unpaid';
                if ($nextDueDate === null || strtotime((string)$f['due_date']) < strtotime($nextDueDate)) {
                    $nextDueDate = (string)$f['due_date'];
                }
            }

            $f['amount_num'] = $amount;
            $f['paid_num'] = $paid;
            $f['pending_num'] = $pendingVer;
            $f['balance_num'] = $balance;
            $f['computed_status'] = $computedStatus;
            $f['progress_pct'] = $amount > 0 ? min(100, (int)round(($paid / $amount) * 100)) : 100;
            $f['formatted_due'] = date('M d, Y', strtotime((string)$f['due_date']));
            $f['is_overdue'] = ($balance > 0.01 && strtotime((string)$f['due_date']) < strtotime('today'));
            $fees[] = $f;
        }

        View::render('student.fees', [
            'title'                    => 'Fees & Payments - Kalavanta Edutech',
            'headerTitle'              => 'Fees & Payments',
            'headerSubtitle'           => 'Track tuition invoices, pending verifications, and verified receipts',
            'headerIcon'               => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
            'searchPlaceholder'        => 'Search invoices or TXN ref...',
            'student'                  => $student,
            'fees'                     => $fees,
            'payments'                 => $payments,
            'totalBilled'              => $totalBilled,
            'totalPaid'                => $totalPaid,
            'totalPendingVerification' => $totalPendingVerification,
            'outstandingBalance'       => $outstandingBalance,
            'pendingCount'             => $pendingCount,
            'paidCount'                => $paidCount,
            'nextDueDate'              => $nextDueDate ? date('M d, Y', strtotime($nextDueDate)) : 'All Clear',
            'dbUnavailableMsg'         => $dbError,
        ], 'student');
    }

    /**
     * Handle POST /student/fees/pay - submit payment into 'pending_verification' until gateway webhook or Staff confirms.
     */
    public function pay(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired. Please refresh the page.'], 419);
            return;
        }

        $student = Student::requireCurrent($response, true);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));

        $feeId = (int)$request->input('fee_id', 0);
        $amount = round((float)$request->input('amount', 0), 2);
        $method = trim((string)$request->input('method', 'UPI'));
        $rawRef = preg_replace('/[^A-Za-z0-9_\-\.]/', '', trim((string)$request->input('payment_ref', '')));
        $notes  = trim((string)$request->input('notes', ''));

        $allowedMethods = ['UPI', 'Net Banking', 'Bank Transfer', 'Payment Gateway'];
        if (!in_array($method, $allowedMethods, true)) {
            $method = 'UPI';
        }

        if ($feeId <= 0 || $amount <= 0) {
            $response->json(['success' => false, 'message' => 'Please enter a valid payment amount greater than zero.'], 422);
            return;
        }

        $fee = Fee::findByIdForStudent($feeId, $studentId);
        if (!$fee) {
            $response->json(['success' => false, 'message' => 'Fee invoice not found for your account.'], 404);
            return;
        }

        $txnRef = $rawRef !== '' ? mb_substr($rawRef, 0, 80) : ('PEND-' . strtoupper(bin2hex(random_bytes(4))));
        try {
            $paymentId = Fee::submitPendingPayment(
                $feeId,
                $amount,
                $method,
                $txnRef,
                $notes !== '' ? mb_substr($notes, 0, 255) : null
            );
        } catch (\RuntimeException $e) {
            $code = (int)$e->getCode();
            $httpCode = in_array($code, [404, 409, 422], true) ? $code : 422;
            $response->json(['success' => false, 'message' => $e->getMessage()], $httpCode);
            return;
        }

        AuditService::log($userId, 'fee.payment.submitted', 'fee_payment', $paymentId, [
            'fee_id'  => $feeId,
            'amount'  => $amount,
            'method'  => $method,
            'txn_ref' => $txnRef,
            'status'  => 'pending_verification',
        ]);

        $response->json([
            'success' => true,
            'message' => "Payment of ₹" . number_format($amount, 2) . " submitted (Ref: {$txnRef}) and is pending verification.",
            'txn_ref' => $txnRef,
            'status'  => 'pending_verification',
        ]);
    }
}
