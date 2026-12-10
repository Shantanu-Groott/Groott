<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Auth\ScopeFilter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\Content\CurriculumRepository;
use App\Repositories\Student\AcademicStructureRepository;
use App\Repositories\Student\StudentRepository;
use App\Services\AuditService;
use App\Services\SubjectProvisioner;

class AcademicsController
{
    public function index(Request $request, Response $response): void
    {
        $academics = new AcademicStructureRepository();
        $curricula = [];
        try {
            $curricula = (new CurriculumRepository())->curriculaForCodes(null);
        } catch (\Throwable $e) {
            error_log('Academics curriculum list failed: ' . $e->getMessage());
        }

        View::render('academics.index', [
            'title'       => 'Academics & Enrollments',
            'active'      => 'academics',
            'subtitle'    => 'Academic years, batches, subject catalog, and student enrollments.',
            'years'       => $academics->academicYears(),
            'departments' => $academics->departments(),
            'classes'     => $academics->classesScoped(Gate::scopeFor('batches.view')),
            'subjects'    => $academics->subjectsScoped(Gate::scopeFor('subjects.view')),
            'enrollments' => $academics->enrollmentsScoped(Gate::scopeFor('enrollments.view')),
            'students'    => Gate::allows('enrollments.manage') ? (new StudentRepository())->allScoped(ScopeFilter::all(), false) : [],
            'curricula'   => $curricula,
            'canManageBatches'  => Gate::allows('batches.manage'),
            'canManageSubjects' => Gate::allows('subjects.manage'),
            'canEnroll'         => Gate::allows('enrollments.manage'),
            'message'     => (string)(Session::flash('success') ?? ''),
            'error'       => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function storeBatch(Request $request, Response $response): void
    {
        Gate::authorize('batches.manage', [], false);
        $deptId = (int)$request->post('department_id', 0);
        $ayId = (int)$request->post('academic_year_id', 0);
        $name = $request->postStr('name');
        $division = $request->postStr('division');

        if ($deptId <= 0 || $ayId <= 0 || $name === '') {
            Session::flash('error', 'Department, academic year, and batch name are required.');
            $response->redirect('/academics');
        }

        try {
            $id = (new AcademicStructureRepository())->createBatch($deptId, $ayId, $name, $division);
            AuditService::log('academics.batch.create', 'student', 'class', $id, null, [
                'department_id' => $deptId,
                'academic_year_id' => $ayId,
                'name' => $name,
                'division' => $division,
            ]);
            Session::flash('success', 'Batch created.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'batch create failed', 'Could not create batch.'));
        }
        $response->redirect('/academics');
    }

    public function storeSubject(Request $request, Response $response): void
    {
        Gate::authorize('subjects.manage', [], false);
        $deptId = (int)$request->post('department_id', 0);
        $code = strtoupper($request->postStr('code'));
        $name = $request->postStr('name');
        $credits = (int)$request->post('credits', 4);
        $instName = $request->postStr('instructor_name') ?: 'Faculty Lead';
        $instTitle = $request->postStr('instructor_title') ?: 'Instructor';

        if ($deptId <= 0 || $code === '' || $name === '') {
            Session::flash('error', 'Department, subject code, and subject name are required.');
            $response->redirect('/academics');
        }

        try {
            $id = (new AcademicStructureRepository())->createSubject($deptId, $code, $name, $credits, $instName, $instTitle);
            AuditService::log('academics.subject.create', 'student', 'subject', $id, null, ['code' => $code, 'name' => $name]);
            Session::flash('success', "Subject {$code} created.");
        } catch (\Throwable $e) {
            Session::flash('error', (string)$e->getCode() === '23000'
                ? 'That subject code already exists.'
                : db_failure($e, 'subject create failed', 'Could not create subject.'));
        }
        $response->redirect('/academics');
    }

    public function provisionSubject(Request $request, Response $response): void
    {
        Gate::authorize('subjects.manage', [], false);
        $curriculumId = $request->postStr('curriculum_id');
        $deptId = max(1, (int)$request->post('department_id', 1));
        $credits = max(1, (int)$request->post('credits', 4));

        if ($curriculumId === '') {
            Session::flash('error', 'Select a curriculum to provision.');
            $response->redirect('/academics');
        }

        try {
            $result = (new SubjectProvisioner())->provisionFromCurriculum($curriculumId, $deptId, $credits);
            AuditService::log('academics.subject.provision', 'student', 'subject', (int)$result['subject_id'], null, $result);
            Session::flash('success', ($result['status'] ?? '') === 'created'
                ? "Provisioned subject {$result['code']} (#{$result['subject_id']})."
                : ($result['message'] ?? "Subject {$result['code']} (#{$result['subject_id']}) already exists and is linked."));
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'subject provision failed', $e->getMessage()));
        }
        $response->redirect('/academics');
    }

    public function enroll(Request $request, Response $response): void
    {
        Gate::authorize('enrollments.manage', [], false);
        $studentId = (int)$request->post('student_id', 0);
        $subjectId = (int)$request->post('subject_id', 0);

        if ($studentId <= 0 || $subjectId <= 0) {
            Session::flash('error', 'Select both student and subject.');
            $response->redirect('/academics');
        }

        try {
            $academics = new AcademicStructureRepository();
            $st = (new StudentRepository())->findRaw($studentId);
            if (!$st) {
                Session::flash('error', 'Student not found.');
                $response->redirect('/academics');
            }
            Gate::authorize('enrollments.manage', ['subject_id' => $subjectId, 'class_id' => (int)($st['class_id'] ?? 0)], true);
            $academics->enrollStudent($studentId, $subjectId);
            AuditService::log('academics.enroll', 'student', 'student_enrollment', null, null, [
                'student_id' => $studentId,
                'subject_id' => $subjectId,
            ]);
            Session::flash('success', 'Student enrolled in subject.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'enroll failed', 'Could not enroll student.'));
        }
        $response->redirect('/academics');
    }
}
