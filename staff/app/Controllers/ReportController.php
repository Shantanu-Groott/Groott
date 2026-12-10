<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\Student\AttendanceRepository;
use App\Repositories\Student\ExamMarkRepository;
use App\Services\AuditService;

class ReportController
{
    public function index(Request $request, Response $response): void
    {
        $canAtt = Gate::allows('reports.attendance');
        $canAcad = Gate::allows('reports.academic');
        if (!$canAtt && !$canAcad) {
            Gate::authorize('reports.attendance', [], false);
        }

        $fromDate = Validator::dateYmd($request->get('from')) ?? '';
        $toDate = Validator::dateYmd($request->get('to')) ?? '';

        $attendanceSummary = $canAtt
            ? (new AttendanceRepository())->summaryScoped(Gate::scopeFor('reports.attendance'), $fromDate ?: null, $toDate ?: null)
            : [];
        $marksSummary = $canAcad
            ? (new ExamMarkRepository())->summaryScoped(Gate::scopeFor('reports.academic'))
            : [];

        View::render('reports.index', [
            'title'             => 'Reports & Analytics',
            'active'            => 'reports',
            'subtitle'          => 'Scoped attendance compliance and assessment performance summaries.',
            'fromDate'          => $fromDate,
            'toDate'            => $toDate,
            'canAtt'            => $canAtt,
            'canAcad'           => $canAcad,
            'attendanceSummary' => $attendanceSummary,
            'marksSummary'      => $marksSummary,
            'canExport'         => Gate::allows('reports.export'),
        ], 'app');
    }

    public function exportAttendance(Request $request, Response $response): void
    {
        Gate::authorize('reports.export', [], false);
        $fromDate = Validator::dateYmd($request->get('from')) ?? '';
        $toDate = Validator::dateYmd($request->get('to')) ?? '';
        $rows = (new AttendanceRepository())->summaryScoped(Gate::scopeFor('reports.export'), $fromDate ?: null, $toDate ?: null);

        AuditService::log('reports.export', 'student', 'attendance_summary', null, null, null, [
            'from' => $fromDate,
            'to' => $toDate,
            'rows' => count($rows),
        ]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="attendance-report-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Subject Code', 'Subject Name', 'Batch', 'Total Records', 'Present', 'Absent', 'Late/Excused', 'Attendance %']);
        foreach ($rows as $r) {
            $tot = max(1, (int)$r['total_records']);
            $pct = round(((int)$r['present_count'] / $tot) * 100, 1);
            fputcsv($out, [
                Validator::csvSafeCell((string)$r['subject_code']),
                Validator::csvSafeCell((string)$r['subject_name']),
                Validator::csvSafeCell((string)($r['class_name'] ?? 'All')),
                (string)$r['total_records'],
                (string)$r['present_count'],
                (string)$r['absent_count'],
                (string)$r['other_count'],
                (string)$pct,
            ]);
        }
        fclose($out);
        exit;
    }

    public function exportMarks(Request $request, Response $response): void
    {
        Gate::authorize('reports.export', [], false);
        $rows = (new ExamMarkRepository())->summaryScoped(Gate::scopeFor('reports.export'));

        AuditService::log('reports.export', 'student', 'marks_summary', null, null, null, ['rows' => count($rows)]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="marks-report-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Subject Code', 'Subject Name', 'Exam', 'Graded Students', 'Average %']);
        foreach ($rows as $r) {
            fputcsv($out, [
                Validator::csvSafeCell((string)$r['subject_code']),
                Validator::csvSafeCell((string)$r['subject_name']),
                Validator::csvSafeCell((string)$r['exam_name']),
                (string)$r['graded_count'],
                (string)($r['avg_pct'] ?? '0'),
            ]);
        }
        fclose($out);
        exit;
    }
}
