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
use App\Services\AuditService;
use App\Services\StudentService;

class StudentController
{
    public function index(Request $request, Response $response): void
    {
        $service = new StudentService();
        $academics = new AcademicStructureRepository();

        $editId = (int)$request->get('edit_id', 0);
        $editStudent = null;
        if ($editId > 0 && Gate::allows('students.update')) {
            $editStudent = $service->findScoped($editId);
        }

        View::render('students.index', [
            'title'            => 'Students',
            'active'           => 'students',
            'subtitle'         => 'Scoped student directory and enrollment records.',
            'students'         => $service->listScoped(),
            'classes'          => $academics->classesScoped(ScopeFilter::all()),
            'subjects'         => $academics->subjectsScoped(ScopeFilter::all()),
            'editStudent'      => $editStudent,
            'includeSensitive' => Gate::allows('students.view_sensitive'),
            'canManage'        => Gate::allows('students.create'),
            'canExport'        => Gate::allows('students.export'),
            'message'          => (string)(Session::flash('success') ?? ''),
            'error'            => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function store(Request $request, Response $response): void
    {
        $email = Validator::email($request->post('email'));
        $name = $request->postStr('name');
        $roll = $request->postStr('roll_no');
        $classId = (int)$request->post('class_id', 0);
        $password = (string)$request->post('password', '');

        if ($name === '' || $email === null || $roll === '' || $classId <= 0 || strlen($password) < 8) {
            Session::flash('error', 'Enter valid name, email, roll number, batch, and an 8+ character password.');
            $response->redirect('/students');
        }

        try {
            (new StudentService())->create([
                'name'           => $name,
                'email'          => $email,
                'phone'          => $request->postStr('phone'),
                'roll_no'        => $roll,
                'class_id'       => $classId,
                'subject_id'     => (int)$request->post('subject_id', 0),
                'track_enrolled' => $request->postStr('track_enrolled') ?: 'Cybersecurity',
                'dob'            => Validator::dateYmd($request->post('dob')),
                'guardian_name'  => $request->postStr('guardian_name'),
                'guardian_phone' => $request->postStr('guardian_phone'),
                'account_status' => $request->postStr('account_status') ?: 'active',
                'password'       => $password,
            ]);
            Session::flash('success', 'Student profile created.');
        } catch (\Throwable $e) {
            Session::flash('error', (string)$e->getCode() === '23000'
                ? 'That email or roll number is already registered.'
                : db_failure($e, 'student create failed', 'Could not create student profile.'));
        }
        $response->redirect('/students');
    }

    public function update(Request $request, Response $response, string $id): void
    {
        $studentId = (int)$id;
        $email = Validator::email($request->post('email'));
        $name = $request->postStr('name');
        $roll = $request->postStr('roll_no');
        $classId = (int)$request->post('class_id', 0);
        $password = (string)$request->post('password', '');

        if ($name === '' || $email === null || $roll === '' || $classId <= 0 || ($password !== '' && strlen($password) < 8)) {
            Session::flash('error', 'Enter valid details (optional password must be 8+ chars).');
            $response->redirect('/students?edit_id=' . $studentId);
        }

        try {
            (new StudentService())->update($studentId, [
                'name'           => $name,
                'email'          => $email,
                'phone'          => $request->postStr('phone'),
                'roll_no'        => $roll,
                'class_id'       => $classId,
                'track_enrolled' => $request->postStr('track_enrolled') ?: 'Cybersecurity',
                'dob'            => Validator::dateYmd($request->post('dob')),
                'guardian_name'  => $request->postStr('guardian_name'),
                'guardian_phone' => $request->postStr('guardian_phone'),
                'account_status' => $request->postStr('account_status') ?: 'active',
                'password'       => $password,
            ]);
            Session::flash('success', 'Student profile updated.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'student update failed', 'Could not update student profile.'));
        }
        $response->redirect('/students');
    }

    public function delete(Request $request, Response $response, string $id): void
    {
        try {
            (new StudentService())->archive((int)$id);
            Session::flash('success', 'Student account suspended and sessions cleared.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'student archive failed', 'Could not archive student.'));
        }
        $response->redirect('/students');
    }

    public function export(Request $request, Response $response): void
    {
        Gate::authorize('students.export', [], false);
        $students = (new StudentService())->listScoped();
        $includeSensitive = Gate::allows('students.view_sensitive');

        AuditService::log('students.export', 'student', 'student', null, null, null, ['rows' => count($students)]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="students-export-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        $headers = ['Roll No', 'Name', 'Email', 'Batch', 'Track', 'Status'];
        if ($includeSensitive) {
            $headers = array_merge($headers, ['DOB', 'Guardian', 'Guardian Phone']);
        }
        fputcsv($out, $headers);
        foreach ($students as $s) {
            $row = [
                Validator::csvSafeCell((string)$s['roll_no']),
                Validator::csvSafeCell((string)$s['name']),
                Validator::csvSafeCell((string)$s['email']),
                Validator::csvSafeCell((string)($s['class_name'] ?? '')),
                Validator::csvSafeCell((string)($s['track_enrolled'] ?? '')),
                Validator::csvSafeCell((string)($s['account_status'] ?? '')),
            ];
            if ($includeSensitive) {
                $row[] = Validator::csvSafeCell((string)($s['dob'] ?? ''));
                $row[] = Validator::csvSafeCell((string)($s['guardian_name'] ?? ''));
                $row[] = Validator::csvSafeCell((string)($s['guardian_phone'] ?? ''));
            }
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }
}
