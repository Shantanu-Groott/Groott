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
use App\Services\StaffService;

class StaffController
{
    public function index(Request $request, Response $response): void
    {
        $service = new StaffService();
        $academics = new AcademicStructureRepository();
        $editId = (int)$request->get('edit_id', 0);
        $editStaff = $editId > 0 ? $service->findStaff($editId) : null;

        View::render('staff.index', [
            'title'       => 'Staff Accounts',
            'active'      => 'staff',
            'subtitle'    => 'Manage staff profiles, credentials, and operational status.',
            'staffList'   => $service->listStaff(),
            'roles'       => $service->listRoles(),
            'departments' => $academics->departments(),
            'editStaff'   => $editStaff,
            'inviteUrl'   => Session::flash('invite_url'),
            'canCreate'   => Gate::allows('staff.create'),
            'canUpdate'   => Gate::allows('staff.update'),
            'canDelete'   => Gate::allows('staff.delete'),
            'message'     => (string)(Session::flash('success') ?? ''),
            'error'       => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function store(Request $request, Response $response): void
    {
        $email = Validator::email($request->post('email'));
        $code = $request->postStr('staff_code');
        $username = $request->postStr('username');
        $fullName = $request->postStr('full_name');
        $roleId = (int)$request->post('role_id', 0);

        if ($code === '' || $email === null || $username === '' || $fullName === '' || $roleId <= 0) {
            Session::flash('error', 'Staff code, email, username, full name, and access template are required.');
            $response->redirect('/staff');
        }

        try {
            $res = (new StaffService())->createStaff([
                'staff_code'      => $code,
                'email'           => $email,
                'username'        => $username,
                'full_name'       => $fullName,
                'phone'           => $request->postStr('phone'),
                'role_id'         => $roleId,
                'password'        => (string)$request->post('password', ''),
                'designation'     => $request->postStr('designation'),
                'department_id'   => (int)$request->post('department_id', 0) ?: null,
                'employment_type' => $request->postStr('employment_type') ?: 'full_time',
            ], (string)$request->post('acting_password', ''));

            Session::flash('success', 'Staff account created.');
            Session::flash('invite_url', View::url('/invite?token=' . urlencode($res['invite_token'])));
        } catch (\Throwable $e) {
            Session::flash('error', (string)$e->getCode() === '23000'
                ? 'That staff code, email, or username is already registered.'
                : $e->getMessage());
        }
        $response->redirect('/staff');
    }

    public function update(Request $request, Response $response, string $id): void
    {
        $staffId = (int)$id;
        $email = Validator::email($request->post('email'));
        if ($email === null || $request->postStr('full_name') === '') {
            Session::flash('error', 'Valid email and full name are required.');
            $response->redirect('/staff?edit_id=' . $staffId);
        }

        try {
            (new StaffService())->updateStaff($staffId, [
                'staff_code'      => $request->postStr('staff_code'),
                'email'           => $email,
                'username'        => $request->postStr('username'),
                'full_name'       => $request->postStr('full_name'),
                'phone'           => $request->postStr('phone'),
                'role_id'         => (int)$request->post('role_id', 0),
                'status'          => $request->postStr('status') ?: 'active',
                'designation'     => $request->postStr('designation'),
                'department_id'   => (int)$request->post('department_id', 0) ?: null,
                'employment_type' => $request->postStr('employment_type') ?: 'full_time',
            ], (string)$request->post('acting_password', ''));
            Session::flash('success', 'Staff account updated.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        $response->redirect('/staff');
    }

    public function delete(Request $request, Response $response, string $id): void
    {
        try {
            (new StaffService())->softDeleteStaff((int)$id);
            Session::flash('success', 'Staff account archived and active sessions terminated.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        $response->redirect('/staff');
    }
}
