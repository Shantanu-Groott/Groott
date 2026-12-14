<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\Attendance;
use App\Models\Student;
use App\Services\Logger;

class AttendanceController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];

        $rawFilter = strtolower(trim((string)$request->input('filter', 'all')));
        $filter = in_array($rawFilter, ['all', 'present', 'absent', 'late', 'excused'], true) ? $rawFilter : 'all';
        $page = max(1, (int)$request->input('page', 1));

        $calendarYear = (int)date('Y');
        $dbError = null;
        try {
            $db = Database::getConnection();
            $ay = $db->query('SELECT label FROM academic_years WHERE is_current = 1 LIMIT 1')->fetchColumn();
            if ($ay && preg_match('/^(\d{4})/', (string)$ay, $m)) {
                $calendarYear = (int)$m[1];
            }

            $pagination = Attendance::getPageByStudent($studentId, $filter, $page, 20);
            $stats = Attendance::getStudentStats($studentId);
            $heatmapRecords = Attendance::getYearlyHeatmap($studentId, $calendarYear);
        } catch (\Throwable $e) {
            Logger::error('attendance.load_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $response->setStatusCode(503);
            $pagination = ['items' => [], 'total' => 0, 'per_page' => 20, 'page' => 1, 'total_pages' => 1, 'has_prev' => false, 'has_next' => false, 'from' => 0, 'to' => 0];
            $stats = ['total' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'late_excused' => 0, 'percentage' => 0];
            $heatmapRecords = [];
            $dbError = 'Attendance records are temporarily unavailable because the student database could not be reached.';
        }

        View::render('student.attendance', [
            'title'             => 'Attendance - Kalavanta Edutech',
            'headerTitle'       => 'Attendance',
            'headerSubtitle'    => 'Track your daily class attendance and session archives',
            'headerIcon'        => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
            'searchPlaceholder' => 'Search sessions, classes...',
            'student'           => $student,
            'records'           => $pagination['items'],
            'pagination'        => $pagination,
            'allRecords'        => $heatmapRecords,
            'stats'             => $stats,
            'filter'            => $filter,
            'calendarYear'      => $calendarYear,
            'dbUnavailableMsg'  => $dbError,
        ], 'student');
    }
}
