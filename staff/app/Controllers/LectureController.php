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
use App\Services\LectureService;

class LectureController
{
    public function index(Request $request, Response $response): void
    {
        $academics = new AcademicStructureRepository();
        $scope = Gate::allows('lectures.create') ? Gate::scopeFor('lectures.create') : Gate::scopeFor('lectures.view');

        View::render('lectures.index', [
            'title'     => 'Lectures & Timetable',
            'active'    => 'lectures',
            'subtitle'  => 'Scheduled sessions, join links, and completion tracking.',
            'lectures'  => (new LectureService())->listScoped(),
            'subjects'  => $academics->subjectsScoped($scope),
            'classes'   => $academics->classesScoped($scope),
            'canCreate' => Gate::allows('lectures.create'),
            'canUpdate' => Gate::allows('lectures.update'),
            'message'   => (string)(Session::flash('success') ?? ''),
            'error'     => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function store(Request $request, Response $response): void
    {
        $subjectId = (int)$request->post('subject_id', 0);
        $classId = (int)$request->post('class_id', 0);
        $title = $request->postStr('title');
        $date = Validator::dateYmd($request->post('session_date'));
        $startTime = $request->postStr('start_time');
        $duration = Validator::intRange($request->post('duration_min', 60), 15, 480);
        $meetingUrl = Validator::urlOrEmpty($request->post('meeting_url'));

        if ($subjectId <= 0 || $classId <= 0 || $title === '' || $date === null || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $startTime) || $duration === null || $meetingUrl === null) {
            Session::flash('error', 'Provide valid subject, batch, title, date, start time, duration, and join URL.');
            $response->redirect('/lectures');
        }

        $scheduledAt = $date . ' ' . (strlen($startTime) === 5 ? $startTime . ':00' : $startTime);
        $status = $request->postStr('status');
        if (!in_array($status, ['live', 'scheduled', 'completed'], true)) {
            $status = 'scheduled';
        }

        try {
            (new LectureService())->schedule([
                'subject_id'       => $subjectId,
                'class_id'         => $classId,
                'title'            => $title,
                'room_code'        => $request->postStr('room_code') ?: 'SEC-LAB-804',
                'presenter_name'   => $request->postStr('presenter_name') ?: Session::staffName(),
                'scheduled_at'     => $scheduledAt,
                'duration_minutes' => $duration,
                'meeting_url'      => $meetingUrl,
                'description'      => $request->postStr('description'),
                'prerequisites'    => $request->postStr('prerequisites'),
                'status'           => $status,
            ]);
            Session::flash('success', 'Lecture session scheduled.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'lecture schedule failed', $e->getMessage()));
        }
        $response->redirect('/lectures');
    }

    public function updateStatus(Request $request, Response $response, string $id): void
    {
        $status = $request->postStr('status');
        try {
            (new LectureService())->updateStatus((int)$id, $status);
            Session::flash('success', 'Session status updated.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'lecture status failed', $e->getMessage()));
        }
        $response->redirect('/lectures');
    }
}
