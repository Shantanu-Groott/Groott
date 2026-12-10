<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\Student\FeeRepository;
use App\Repositories\Student\StudentRepository;
use App\Services\AuditService;

class FeeController
{
    public function index(Request $request, Response $response): void
    {
        $scope = Gate::scopeFor('fees.view');
        $repo = new FeeRepository();
        View::render('fees.index', [
            'title'     => 'Fees & Billing',
            'active'    => 'fees',
            'subtitle'  => 'Student fee invoices and payment verification.',
            'fees'      => $repo->allScoped($scope),
            'payments'  => $repo->paymentsScoped($scope),
            'students'  => Gate::allows('fees.manage') ? (new StudentRepository())->allScoped($scope, false) : [],
            'canManage' => Gate::allows('fees.manage'),
            'message'   => (string)(Session::flash('success') ?? ''),
            'error'     => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function store(Request $request, Response $response): void
    {
        Gate::authorize('fees.manage', [], false);
        $studentId = (int)$request->post('student_id', 0);
        $title = $request->postStr('title');
        $amount = (float)$request->post('amount', 0);
        $dueDate = Validator::dateYmd($request->post('due_date'));

        if ($studentId <= 0 || $title === '' || $amount <= 0 || $dueDate === null) {
            Session::flash('error', 'Select student, invoice title, positive amount, and due date.');
            $response->redirect('/fees');
        }

        try {
            $st = (new StudentRepository())->findRaw($studentId);
            if (!$st) {
                Session::flash('error', 'Student not found.');
                $response->redirect('/fees');
            }
            Gate::authorize('fees.manage', ['class_id' => (int)($st['class_id'] ?? 0)], true);
            $id = (new FeeRepository())->create($studentId, $title, $amount, $dueDate);
            AuditService::log('fees.create', 'student', 'fee', $id, null, [
                'student_id' => $studentId,
                'title'      => $title,
                'amount'     => $amount,
                'due_date'   => $dueDate,
            ]);
            Session::flash('success', 'Fee invoice created.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'fee create failed', 'Could not create fee invoice.'));
        }
        $response->redirect('/fees');
    }

    public function reviewPayment(Request $request, Response $response, string $id): void
    {
        Gate::authorize('fees.manage', [], false);
        $decision = $request->postStr('decision');
        if (!in_array($decision, ['verified', 'rejected'], true)) {
            Session::flash('error', 'Invalid verification decision.');
            $response->redirect('/fees');
        }

        try {
            $res = (new FeeRepository())->reviewPayment((int)$id, $decision, Session::staffName());
            AuditService::log('fees.payment.' . $decision, 'student', 'fee_payment', (int)$id, null, $res);
            Session::flash('success', "Payment #{$id} marked as {$decision}.");
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'payment verify failed', $e->getMessage()));
        }
        $response->redirect('/fees');
    }

    public function delete(Request $request, Response $response, string $id): void
    {
        Gate::authorize('fees.manage', [], false);
        try {
            (new FeeRepository())->delete((int)$id);
            AuditService::log('fees.delete', 'student', 'fee', (int)$id);
            Session::flash('success', 'Fee invoice deleted.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'fee delete failed', 'Could not delete invoice.'));
        }
        $response->redirect('/fees');
    }
}
