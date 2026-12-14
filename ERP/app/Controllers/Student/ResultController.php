<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\Mark;
use App\Models\Student;
use App\Services\Logger;
use App\Services\PortalPolicyService;

class ResultController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $page = max(1, (int)$request->input('page', 1));

        $gradingScheme = PortalPolicyService::getGradingScheme();
        $dbError = null;
        $summaryRows = [];
        $pageSlice = ['items' => [], 'total' => 0, 'per_page' => 15, 'page' => 1, 'total_pages' => 1, 'has_prev' => false, 'has_next' => false, 'from' => 0, 'to' => 0];

        try {
            $summaryRows = Mark::getSummaryByStudent($studentId);
            $pageSlice = Mark::getPageByStudent($studentId, $page, 15);
        } catch (\Throwable $e) {
            Logger::error('results.load_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $response->setStatusCode(503);
            $dbError = 'Exam grades and assessment summaries are temporarily unavailable because the student database could not be reached.';
        }

        $totalObtained = 0.0;
        $totalMax = 0.0;
        $highest = null;
        $lowest = null;
        $distinctExamIds = [];
        $dist = [];
        $bucketMeta = [];
        foreach ($gradingScheme['buckets'] as $b) {
            $bKey = (string)$b['key'];
            $dist[$bKey] = 0;
            $bucketMeta[$bKey] = [
                'key'   => $bKey,
                'label' => (string)$b['label'],
                'color' => (string)$b['color'],
                'count' => 0,
            ];
        }

        $byMonth = [];
        $byExam = [];

        foreach ($summaryRows as $m) {
            $obtained = (float)$m['marks_obtained'];
            $max = (float)($m['max_marks'] ?: 100);
            $pct = $max > 0 ? round(($obtained / $max) * 100, 1) : 0.0;

            $totalObtained += $obtained;
            $totalMax += $max;
            $distinctExamIds[(int)$m['exam_id']] = true;

            $code = (string)($m['subject_code'] ?? '');
            $evaluated = PortalPolicyService::evaluateScore($pct, $gradingScheme);
            $bucketKey = $evaluated['bucket'];
            if (!isset($dist[$bucketKey])) {
                $dist[$bucketKey] = 0;
            }
            $dist[$bucketKey]++;
            if (isset($bucketMeta[$bucketKey])) {
                $bucketMeta[$bucketKey]['count']++;
            }

            $subShort = (string)($m['subject_name'] ?? 'Assessment');
            if ($highest === null || $pct > $highest['score']) {
                $highest = [
                    'score'        => $pct,
                    'subject'      => $subShort,
                    'full_subject' => $m['subject_name'],
                    'code'         => $code,
                ];
            }
            if ($lowest === null || $pct < $lowest['score']) {
                $lowest = [
                    'score'        => $pct,
                    'subject'      => $subShort,
                    'full_subject' => $m['subject_name'],
                    'code'         => $code,
                ];
            }

            $rawDate = (string)($m['exam_date'] ?? '');
            $dateTs = $rawDate !== '' ? strtotime($rawDate) : false;
            if ($dateTs) {
                $ym = date('Y-m', $dateTs);
                $byMonth[$ym]['label'] = date('M y', $dateTs);
                $byMonth[$ym]['scores'][] = $pct;
            }

            $examKey = ($rawDate !== '' ? $rawDate : '0000-00-00') . '|' . (string)($m['exam_name'] ?? 'Exam');
            $byExam[$examKey]['label'] = (string)($m['exam_name'] ?? 'Exam');
            $byExam[$examKey]['scores'][] = $pct;
        }

        // Format only SQL-paginated rows (`LIMIT`/`OFFSET`) for table rendering
        $processedMarks = [];
        foreach ($pageSlice['items'] as $m) {
            $obtained = (float)$m['marks_obtained'];
            $max = (float)($m['max_marks'] ?: 100);
            $pct = $max > 0 ? round(($obtained / $max) * 100, 1) : 0.0;
            $code = (string)($m['subject_code'] ?? '');
            $dept = (string)($m['department_name'] ?: ($student['department_name'] ?? 'Academic'));

            $evaluated = PortalPolicyService::evaluateScore($pct, $gradingScheme);
            $rawDate = (string)($m['exam_date'] ?? '');
            $dateTs = $rawDate !== '' ? strtotime($rawDate) : false;
            $formattedDate = $dateTs ? date('M d, Y', $dateTs) : 'Recent';

            $cohortTotal = (int)($m['cohort_total'] ?? 1);
            $cohortRank = (int)($m['cohort_rank'] ?? 1);
            if ($cohortTotal > 1) {
                $topPct = max(1, (int)ceil(($cohortRank / $cohortTotal) * 100));
                $percentileLabel = "Rank #{$cohortRank} of {$cohortTotal} (Top {$topPct}%)";
            } else {
                $percentileLabel = number_format($pct, 1) . '% Score Achieved';
            }

            $processedMarks[] = [
                'id'               => $m['id'],
                'date'             => $formattedDate,
                'raw_date'         => $rawDate,
                'exam_name'        => ($m['subject_name'] ?? 'Assessment') . ($code !== '' ? " ({$code})" : ''),
                'clean_name'       => $m['subject_name'] ?? 'Class Assessment',
                'subject'          => $dept,
                'subject_code'     => $code,
                'score'            => $pct,
                'obtained'         => $obtained,
                'max'              => $max,
                'grade'            => $evaluated['grade'],
                'status'           => $evaluated['status'],
                'assessment_type'  => $m['exam_name'] ?? 'Assessment',
                'instructor_name'  => (string)($m['instructor_name'] ?: 'Faculty Lead'),
                'instructor_title' => (string)($m['instructor_title'] ?: 'Instructor'),
                'cohort_label'     => $percentileLabel,
            ];
        }

        $pageSlice['items'] = $processedMarks;
        $totalExams = count($distinctExamIds);
        $totalSubjectRecords = count($summaryRows);
        $overallPercentage = $totalMax > 0 ? round(($totalObtained / $totalMax) * 100, 1) : 0.0;

        if ($highest === null) {
            $highest = ['score' => 0.0, 'subject' => 'No exams graded yet'];
        }
        if ($lowest === null) {
            $lowest = ['score' => 0.0, 'subject' => 'No exams graded yet'];
        }

        ksort($byMonth);
        $monthSeries = [];
        foreach ($byMonth as $entry) {
            $monthSeries[] = [
                'month' => $entry['label'],
                'score' => round(array_sum($entry['scores']) / count($entry['scores']), 1),
            ];
        }

        ksort($byExam);
        $examSeries = [];
        foreach ($byExam as $entry) {
            $examSeries[] = [
                'month' => mb_strimwidth($entry['label'], 0, 12, '…'),
                'score' => round(array_sum($entry['scores']) / count($entry['scores']), 1),
            ];
        }

        $trendMonths = [
            '6m'  => array_slice($monthSeries ?: $examSeries, -6),
            '1y'  => array_slice($monthSeries ?: $examSeries, -12),
            'all' => $examSeries ?: $monthSeries,
        ];

        $termDelta = null;
        if (count($examSeries) >= 2) {
            $n = count($examSeries);
            $termDelta = round($examSeries[$n - 1]['score'] - $examSeries[$n - 2]['score'], 1);
        }

        View::render('student.results', [
            'title'               => 'Exam Grades - Kalavanta Edutech',
            'headerTitle'         => 'Exam Grades',
            'headerSubtitle'      => 'Track your performance across all assessments',
            'headerIcon'          => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10" /><path d="M12 20V4" /><path d="M6 20v-6" /></svg>',
            'searchPlaceholder'   => 'Search exams...',
            'student'             => $student,
            'marks'               => $pageSlice['items'],
            'pagination'          => $pageSlice,
            'totalExams'          => $totalExams,
            'totalSubjectRecords' => $totalSubjectRecords,
            'overallPercentage'   => $overallPercentage,
            'highestScore'        => $highest,
            'lowestScore'         => $lowest,
            'distribution'        => $dist,
            'distributionBuckets' => array_values($bucketMeta),
            'trendMonths'         => $trendMonths,
            'termDelta'           => $termDelta,
            'dbUnavailableMsg'    => $dbError,
        ], 'student');
    }
}
