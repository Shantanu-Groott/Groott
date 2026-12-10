<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Auth\ScopeFilter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\Student\AcademicStructureRepository;
use App\Repositories\Student\CertificateRepository;
use App\Repositories\Student\StudentRepository;
use App\Services\AuditService;

class CertificateController
{
    public function index(Request $request, Response $response): void
    {
        $scope = Gate::scopeFor('certificates.view');
        $academics = new AcademicStructureRepository();
        View::render('certificates.index', [
            'title'        => 'Certificates',
            'active'       => 'certificates',
            'subtitle'     => 'Issue, verify, and manage student academic & event credentials.',
            'certificates' => (new CertificateRepository())->allScoped($scope),
            'students'     => Gate::allows('certificates.manage') ? (new StudentRepository())->allScoped(ScopeFilter::all(), false) : [],
            'subjects'     => $academics->subjectsScoped(ScopeFilter::all()),
            'canManage'    => Gate::allows('certificates.manage'),
            'message'      => (string)(Session::flash('success') ?? ''),
            'error'        => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function store(Request $request, Response $response): void
    {
        Gate::authorize('certificates.manage', [], false);
        $studentId = (int)$request->post('student_id', 0);
        $subjectId = (int)$request->post('subject_id', 0);
        $title = $request->postStr('title');
        $category = $request->postStr('category');
        $issuedOn = Validator::dateYmd($request->post('issued_on')) ?? date('Y-m-d');

        if ($studentId <= 0 || $title === '') {
            Session::flash('error', 'Select a student and certificate title.');
            $response->redirect('/certificates');
        }

        try {
            $id = (new CertificateRepository())->issue([
                'student_id'  => $studentId,
                'subject_id'  => $subjectId > 0 ? $subjectId : null,
                'title'       => $title,
                'description' => $request->postStr('description'),
                'category'    => $category,
                'cert_code'   => $request->postStr('cert_code'),
                'issued_on'   => $issuedOn,
                'issued_by'   => Session::staffName(),
            ]);
            AuditService::log('certificates.issue', 'student', 'certificate', $id, null, [
                'student_id' => $studentId,
                'title'      => $title,
                'category'   => $category,
            ]);
            Session::flash('success', 'Certificate issued.');
        } catch (\Throwable $e) {
            Session::flash('error', (string)$e->getCode() === '23000'
                ? 'That certificate code already exists.'
                : db_failure($e, 'certificate issue failed', 'Could not issue certificate.'));
        }
        $response->redirect('/certificates');
    }

    public function toggleStatus(Request $request, Response $response, string $id): void
    {
        Gate::authorize('certificates.manage', [], false);
        $status = $request->postStr('status');
        try {
            (new CertificateRepository())->setStatus((int)$id, $status);
            AuditService::log('certificates.status', 'student', 'certificate', (int)$id, null, ['status' => $status]);
            Session::flash('success', 'Certificate status updated.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'certificate status failed', 'Could not update certificate status.'));
        }
        $response->redirect('/certificates');
    }
}
