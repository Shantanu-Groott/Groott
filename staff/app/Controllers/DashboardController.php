<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Repositories\Content\CareerRepository;
use App\Repositories\Content\PortalNoticeRepository;
use App\Repositories\Student\AttendanceRepository;
use App\Repositories\Student\LectureRepository;
use App\Repositories\Student\StudentRepository;

class DashboardController
{
    public function index(Request $request, Response $response): void
    {
        $cards = [];

        if (Gate::allows('students.view')) {
            try {
                $count = count((new StudentRepository())->allScoped(Gate::scopeFor('students.view'), false));
                $cards[] = ['label' => 'Students in scope', 'value' => $count, 'href' => '/students'];
            } catch (\Throwable $e) {
                error_log('Dashboard students count failed: ' . $e->getMessage());
            }
        }

        if (Gate::allows('lectures.view')) {
            try {
                $count = count((new LectureRepository())->allScoped(Gate::scopeFor('lectures.view')));
                $cards[] = ['label' => 'Sessions', 'value' => $count, 'href' => '/lectures'];
            } catch (\Throwable $e) {
                error_log('Dashboard lectures count failed: ' . $e->getMessage());
            }
        }

        if (Gate::allows('attendance.view')) {
            try {
                $count = count((new AttendanceRepository())->recentScoped(Gate::scopeFor('attendance.view'), 100));
                $cards[] = ['label' => 'Attendance logs', 'value' => $count, 'href' => '/attendance'];
            } catch (\Throwable $e) {
                error_log('Dashboard attendance count failed: ' . $e->getMessage());
            }
        }

        if (Gate::allows('career.view')) {
            try {
                $career = new CareerRepository();
                $cards[] = ['label' => 'Open openings', 'value' => $career->activeOpeningsCount(), 'href' => '/openings'];
                $cards[] = ['label' => 'Active projects', 'value' => $career->activeProjectsCount(), 'href' => '/projects'];
            } catch (\Throwable $e) {
                error_log('Dashboard career count failed: ' . $e->getMessage());
            }
        }

        if (Gate::allows('announcements.view')) {
            try {
                $cards[] = ['label' => 'Published notices', 'value' => (new PortalNoticeRepository())->count(), 'href' => '/notices'];
            } catch (\Throwable $e) {
                error_log('Dashboard notices count failed: ' . $e->getMessage());
            }
        }

        View::render('dashboard.index', [
            'title'    => 'Overview',
            'active'   => 'dashboard',
            'subtitle' => 'Scoped operations summary for your assigned workspace.',
            'cards'    => $cards,
        ], 'app');
    }
}
