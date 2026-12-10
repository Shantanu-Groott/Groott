<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\Student\AcademicStructureRepository;
use App\Services\AttendanceService;

class AttendanceController
{
    public function index(Request $request, Response $response): void
    {
        $service = new AttendanceService();
        $academics = new AcademicStructureRepository();
        $scope = Gate::scopeFor('attendance.view');

        $subjects = $academics->subjectsScoped($scope);
        $classes = $academics->classesScoped($scope);

        $subjectId = (int)$request->get('subject_id', (int)($subjects[0]['id'] ?? 0));
        $classId = (int)$request->get('class_id', (int)($classes[0]['id'] ?? 0));
        $date = Validator::dateYmd($request->get('date')) ?? date('Y-m-d');

        $roster = [];
        if ($subjectId > 0 && $classId > 0 && Gate::allows('attendance.view', ['subject_id' => $subjectId, 'class_id' => $classId])) {
            $roster = $service->rosterFor($subjectId, $classId, $date);
        }

        View::render('attendance.index', [
            'title'       => 'Attendance',
            'active'      => 'attendance',
            'subtitle'    => 'Mark session attendance for enrolled batch rosters.',
            'subjects'    => $subjects,
            'classes'     => $classes,
            'subjectId'   => $subjectId,
            'classId'     => $classId,
            'date'        => $date,
            'roster'      => $roster,
            'recent'      => $service->recentScoped(40),
            'canMark'     => Gate::allows('attendance.mark'),
            'canOverride' => Gate::allows('attendance.override'),
            'message'     => (string)(Session::flash('success') ?? ''),
            'error'       => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function store(Request $request, Response $response): void
    {
        $subjectId = (int)$request->post('subject_id', 0);
        $classId = (int)$request->post('class_id', 0);
        $date = Validator::dateYmd($request->post('date'));
        $statuses = $request->post('statuses', []);
        $remarks = $request->post('remarks', []);
        $overrideReason = $request->postStr('override_reason');

        if ($subjectId <= 0 || $classId <= 0 || $date === null || !is_array($statuses) || $statuses === []) {
            Session::flash('error', 'Select subject, batch, date, and at least one enrolled student.');
            $response->redirect('/attendance');
        }

        try {
            $saved = (new AttendanceService())->submitRoster(
                $subjectId,
                $classId,
                $date,
                $statuses,
                is_array($remarks) ? $remarks : [],
                $overrideReason
            );
            Session::flash('success', "Attendance saved for {$saved} enrolled students.");
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'attendance submit failed', $e->getMessage()));
        }
        $response->redirect("/attendance?subject_id={$subjectId}&class_id={$classId}&date=" . urlencode($date));
    }
}
