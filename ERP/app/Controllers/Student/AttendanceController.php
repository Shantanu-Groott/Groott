<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Attendance;
use App\Models\Student;

class AttendanceController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }

        $filter = (string)$request->input('filter', 'all');
        $allRecords = Attendance::getByStudent((int)$student['id']);
        $stats = Attendance::getStudentStats((int)$student['id']);

        if ($filter !== 'all') {
            $records = array_values(array_filter($allRecords, static fn(array $r): bool => ($r['status'] ?? '') === $filter));
        } else {
            $records = $allRecords;
        }

        $calendarYear = (int)date('Y');
        try {
            $db = Database::getConnection();
            $ay = $db->query('SELECT label FROM academic_years WHERE is_current = 1 LIMIT 1')->fetchColumn();
            if ($ay && preg_match('/^(\d{4})/', (string)$ay, $m)) {
                $calendarYear = (int)$m[1];
            }
        } catch (\Throwable $e) {
            // Keep current year
        }

        $pagination = Paginator::paginate($records, max(1, (int)$request->input('page', 1)), 20);

        View::render('student.attendance', [
            'title'             => 'Attendance - Kalavanta Edutech',
            'headerTitle'       => 'Attendance',
            'headerSubtitle'    => 'Track your daily class attendance and session archives',
            'headerIcon'        => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
            'searchPlaceholder' => 'Search sessions, classes...',
            'student'           => $student,
            'records'           => $pagination['items'],
            'pagination'        => $pagination,
            'allRecords'        => $allRecords,
            'stats'             => $stats,
            'filter'            => $filter,
            'calendarYear'      => $calendarYear,
        ], 'student');
    }
}
