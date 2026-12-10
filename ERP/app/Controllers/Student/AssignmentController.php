<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\ContentCatalog;
use App\Models\Student;
use App\Services\AuditService;

class AssignmentController
{
    public function index(Request $request, Response $response): void
    {
        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $response->setStatusCode(403);
            View::render('errors.403', [
                'title'   => 'Profile Not Provisioned',
                'message' => 'Your student academic profile is not provisioned yet. Please contact administration.',
            ]);
            return;
        }
        $studentId = (int)$student['id'];
        $db = Database::getConnection();

        $enrollStmt = $db->prepare("
            SELECT se.subject_id, se.status AS enrollment_status, s.code AS subject_code, s.name AS subject_name
            FROM student_enrollments se
            JOIN subjects s ON se.subject_id = s.id
            WHERE se.student_id = :sid AND se.status != 'dropped'
        ");
        $enrollStmt->execute(['sid' => $studentId]);
        $enrolledCourses = [];
        foreach ($enrollStmt->fetchAll() as $er) {
            $enrolledCourses[strtoupper(trim((string)$er['subject_code']))] = $er;
        }

        $submissionMap = [];
        try {
            $subStmt = $db->prepare('SELECT * FROM assessment_submissions WHERE student_id = :sid');
            $subStmt->execute(['sid' => (string)$studentId]);
            foreach ($subStmt->fetchAll() as $sub) {
                $submissionMap[(string)$sub['assignment_id']] = $sub;
            }
        } catch (\Throwable $e) {
            error_log('AssignmentController submissions fetch failed: ' . $e->getMessage());
        }

        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        $contentAvailable = ContentCatalog::isAvailable();

        $assignments = [];
        $courseOptions = [];
        $pendingCount = 0;
        $submittedCount = 0;
        $gradedCount = 0;
        $gradedPctSum = 0.0;
        $todayStart = strtotime(date('Y-m-d'));

        foreach ($cmsCurricula as $code => $cur) {
            if (!isset($enrolledCourses[$code])) {
                continue;
            }

            $courseName = (string)($cur['title'] ?: ($enrolledCourses[$code]['subject_name'] ?? $code));

            foreach (($cur['assignments'] ?? []) as $a) {
                $aId = (string)$a['id'];
                $sub = $submissionMap[$aId] ?? null;
                $rawStatus = $sub ? strtolower(trim((string)($sub['status'] ?? 'submitted'))) : 'pending';
                if (!in_array($rawStatus, ['pending', 'submitted', 'graded'], true)) {
                    $rawStatus = 'submitted';
                }

                $maxScore = (int)($a['max_score'] ?? 100);
                if ($maxScore <= 0) {
                    $maxScore = 100;
                }

                $dueRaw = trim((string)($a['due_date'] ?? ''));
                $dueTs = $dueRaw !== '' ? strtotime($dueRaw) : false;
                $dueFormatted = $dueTs ? date('M d, Y', $dueTs) : 'No due date';
                $isOverdue = ($rawStatus === 'pending' && $dueTs !== false && $dueTs < $todayStart);

                if ($rawStatus === 'graded') {
                    $gradedCount++;
                    if (isset($sub['score']) && $sub['score'] !== null) {
                        $gradedPctSum += (((float)$sub['score']) / $maxScore) * 100.0;
                    }
                } elseif ($rawStatus === 'submitted') {
                    $submittedCount++;
                } else {
                    $pendingCount++;
                }

                $subAtFormatted = '';
                if (!empty($sub['submitted_at'])) {
                    $stTs = strtotime((string)$sub['submitted_at']);
                    $subAtFormatted = $stTs ? date('M d, Y · g:i A', $stTs) : (string)$sub['submitted_at'];
                }

                $courseOptions[$code] = $courseName;

                $assignments[] = [
                    'id'                    => $aId,
                    'title'                 => (string)($a['title'] ?? 'Untitled Assignment'),
                    'course_code'           => $code,
                    'course_name'           => $courseName,
                    'module_title'          => (string)($a['module_title'] ?? 'Coursework'),
                    'instructions'          => (string)($a['instructions'] ?? ''),
                    'due_date'              => $dueRaw,
                    'due_ts'                => $dueTs ? (int)$dueTs : PHP_INT_MAX,
                    'due_formatted'         => $dueFormatted,
                    'is_overdue'            => $isOverdue,
                    'max_score'             => $maxScore,
                    'status'                => $rawStatus,
                    'github_url'            => (string)($sub['github_url'] ?? ''),
                    'comments'              => (string)($sub['comments'] ?? ''),
                    'score'                 => isset($sub['score']) && $sub['score'] !== null ? (int)$sub['score'] : null,
                    'grade'                 => (string)($sub['grade'] ?? ''),
                    'feedback'              => (string)($sub['feedback'] ?? ''),
                    'graded_by'             => (string)($sub['graded_by'] ?? ''),
                    'submitted_at_formatted'=> $subAtFormatted,
                ];
            }
        }

        usort($assignments, static function (array $x, array $y): int {
            if ($x['due_ts'] !== $y['due_ts']) {
                return $x['due_ts'] <=> $y['due_ts'];
            }
            return strcmp($x['title'], $y['title']);
        });

        $avgGradedPct = $gradedCount > 0 ? round($gradedPctSum / $gradedCount, 1) : null;

        View::render('student.assignments', [
            'title'             => 'Assignments - Kalavanta Edutech',
            'headerTitle'       => 'Assignments',
            'headerSubtitle'    => 'Track coursework deadlines, submit work, and review feedback',
            'headerIcon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 14l2 2 4-4"/></svg>',
            'searchPlaceholder' => 'Search assignments...',
            'student'           => $student,
            'assignments'       => $assignments,
            'courseOptions'     => $courseOptions,
            'totalAssignments'  => count($assignments),
            'pendingCount'      => $pendingCount,
            'submittedCount'    => $submittedCount,
            'gradedCount'       => $gradedCount,
            'avgGradedPct'      => $avgGradedPct,
            'contentAvailable'  => $contentAvailable,
        ], 'student');
    }

    public function submit(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired.'], 419);
            return;
        }

        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $response->json(['success' => false, 'message' => 'Student profile not found.'], 403);
            return;
        }
        $studentId = (int)$student['id'];

        $assignmentId = trim((string)$request->input('assignment_id', ''));
        $githubRaw = trim((string)$request->input('github_url', ''));
        $comments = trim((string)$request->input('comments', ''));

        if ($assignmentId === '' || ($githubRaw === '' && $comments === '')) {
            $response->json(['success' => false, 'message' => 'Provide a repository/submission URL or submission notes.'], 422);
            return;
        }

        $githubUrl = Validator::safeHttpUrl($githubRaw);
        if ($githubRaw !== '' && $githubUrl === null) {
            $response->json(['success' => false, 'message' => 'Submission URL must be a valid http:// or https:// link.'], 422);
            return;
        }

        $cdb = Database::getContentConnection();
        if (!$cdb) {
            $response->json(['success' => false, 'message' => 'Content catalog unavailable.'], 503);
            return;
        }

        $aStmt = $cdb->prepare(
            "SELECT a.id, a.title, c.code AS course_code
             FROM assignments a
             JOIN curricula c ON c.id = a.course_id
             WHERE a.id = :id AND a.status = 'published'
             LIMIT 1"
        );
        $aStmt->execute(['id' => $assignmentId]);
        $assignment = $aStmt->fetch();
        if (!$assignment) {
            $response->json(['success' => false, 'message' => 'Assignment not found or unpublished.'], 404);
            return;
        }

        $db = Database::getConnection();
        $enrStmt = $db->prepare(
            "SELECT se.id FROM student_enrollments se
             JOIN subjects s ON s.id = se.subject_id
             WHERE se.student_id = :sid AND UPPER(s.code) = UPPER(:code) AND se.status != 'dropped'
             LIMIT 1"
        );
        $enrStmt->execute(['sid' => $studentId, 'code' => (string)$assignment['course_code']]);
        if (!$enrStmt->fetch()) {
            $response->json(['success' => false, 'message' => 'You must be enrolled in this course to submit assignments.'], 403);
            return;
        }

        $existingStmt = $db->prepare('SELECT id, status FROM assessment_submissions WHERE assignment_id = :aid AND student_id = :sid LIMIT 1');
        $existingStmt->execute(['aid' => $assignmentId, 'sid' => (string)$studentId]);
        $existing = $existingStmt->fetch();

        if ($existing) {
            if (($existing['status'] ?? '') === 'graded') {
                $response->json(['success' => false, 'message' => 'This assignment has already been graded.'], 409);
                return;
            }
            $db->prepare(
                "UPDATE assessment_submissions
                 SET github_url = :url, comments = :comm, submitted_at = UTC_TIMESTAMP(), status = 'submitted'
                 WHERE id = :id"
            )->execute([
                'url'  => $githubUrl !== '' ? mb_substr((string)$githubUrl, 0, 512) : null,
                'comm' => $comments !== '' ? $comments : null,
                'id'   => (int)$existing['id'],
            ]);
            $subId = (int)$existing['id'];
        } else {
            $db->prepare(
                "INSERT INTO assessment_submissions (assignment_id, student_id, github_url, comments, submitted_at, status)
                 VALUES (:aid, :sid, :url, :comm, UTC_TIMESTAMP(), 'submitted')"
            )->execute([
                'aid'  => $assignmentId,
                'sid'  => (string)$studentId,
                'url'  => $githubUrl !== '' ? mb_substr((string)$githubUrl, 0, 512) : null,
                'comm' => $comments !== '' ? $comments : null,
            ]);
            $subId = (int)$db->lastInsertId();
        }

        AuditService::log($userId, 'assignment.submitted', 'assessment_submission', $subId, ['assignment_id' => $assignmentId]);

        $response->json([
            'success'       => true,
            'message'       => "Submitted \"{$assignment['title']}\" for faculty evaluation.",
            'submission_id' => $subId,
            'status'        => 'submitted',
        ]);
    }
}
