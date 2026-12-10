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
use App\Repositories\Staff\StaffUserRepository;
use App\Repositories\Student\AcademicStructureRepository;
use App\Services\AccessPolicyService;
use App\Services\TeachingAssignmentService;

class AccessController
{
    public function index(Request $request, Response $response): void
    {
        $staffRepo = new StaffUserRepository();
        $academics = new AcademicStructureRepository();
        $policyService = new AccessPolicyService();
        $taService = new TeachingAssignmentService();

        $previewStaffId = (int)$request->get('preview_staff_id', 0);
        $previewAccess = $previewStaffId > 0 ? $policyService->previewEffectiveAccess($previewStaffId) : null;

        View::render('access.index', [
            'title'         => 'Access & Teaching Assignments',
            'active'        => 'access',
            'subtitle'      => 'Configure scoped coordinator policies, faculty teaching assignments, and preview effective access.',
            'staffList'     => $staffRepo->all(),
            'permMatrix'    => AccessPolicyService::compatibilityMatrix($staffRepo->permissions()),
            'policies'      => $policyService->listAll(),
            'assignments'          => Gate::allows('access.assignment.manage') ? $taService->listAll() : [],
            'canManagePolicies'    => Gate::allows('access.policy.manage'),
            'canManageAssignments' => Gate::allows('access.assignment.manage'),
            'subjects'      => $academics->subjectsScoped(ScopeFilter::all()),
            'classes'       => $academics->classesScoped(ScopeFilter::all()),
            'academicYears' => $academics->academicYears(),
            'previewId'     => $previewStaffId,
            'previewAccess' => $previewAccess,
            'message'       => (string)(Session::flash('success') ?? ''),
            'error'         => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function createPolicy(Request $request, Response $response): void
    {
        $staffId = (int)$request->post('staff_id', 0);
        $name = $request->postStr('name');
        $permIds = array_map('intval', $request->postArray('permission_ids'));
        $scopeKind = $request->postStr('scope_kind') ?: 'all';
        $subjectId = (int)$request->post('subject_id', 0);
        $classId = (int)$request->post('class_id', 0);

        if ($staffId <= 0 || $name === '' || !$permIds) {
            Session::flash('error', 'Select a staff member, policy name, and at least one permission.');
            $response->redirect('/access');
        }

        try {
            (new AccessPolicyService())->createPolicy(
                $staffId,
                $name,
                $request->postStr('note'),
                Validator::dateYmd($request->post('valid_from')),
                Validator::dateYmd($request->post('valid_until')),
                $permIds,
                [['scope_kind' => $scopeKind, 'subject_id' => $subjectId, 'class_id' => $classId]]
            );
            Session::flash('success', 'Access policy saved and effective access updated.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        $response->redirect('/access?preview_staff_id=' . $staffId);
    }

    public function togglePolicy(Request $request, Response $response, string $id): void
    {
        try {
            $status = $request->postStr('status') === 'disabled' ? 'disabled' : 'active';
            (new AccessPolicyService())->toggleStatus((int)$id, $status);
            Session::flash('success', 'Policy status updated.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        $response->redirect('/access');
    }

    public function deletePolicy(Request $request, Response $response, string $id): void
    {
        try {
            (new AccessPolicyService())->deletePolicy((int)$id);
            Session::flash('success', 'Policy removed.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        $response->redirect('/access');
    }

    public function assignTeaching(Request $request, Response $response): void
    {
        $staffId = (int)$request->post('staff_id', 0);
        try {
            (new TeachingAssignmentService())->assign([
                'staff_id'         => $staffId,
                'subject_id'       => (int)$request->post('subject_id', 0),
                'class_id'         => (int)$request->post('class_id', 0),
                'academic_year_id' => (int)$request->post('academic_year_id', 0),
                'role_in_course'   => $request->postStr('role_in_course') ?: 'primary',
                'starts_on'        => Validator::dateYmd($request->post('starts_on')) ?: date('Y-m-d'),
                'ends_on'          => Validator::dateYmd($request->post('ends_on')),
            ]);
            Session::flash('success', 'Teaching assignment saved.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        $response->redirect('/access?preview_staff_id=' . $staffId);
    }

    public function endTeaching(Request $request, Response $response, string $id): void
    {
        try {
            (new TeachingAssignmentService())->endAssignment((int)$id);
            Session::flash('success', 'Teaching assignment ended.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        $response->redirect('/access');
    }
}
