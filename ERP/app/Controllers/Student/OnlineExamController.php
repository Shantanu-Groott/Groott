<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\OnlineExam;
use App\Models\Student;
use App\Services\AuditService;

class OnlineExamController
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

        $exams = OnlineExam::getForStudent((int)$student['id']);

        $availableCount = 0;
        $upcomingCount = 0;
        $completedCount = 0;
        $scorePctSum = 0.0;

        foreach ($exams as $e) {
            $avail = $e['availability'] ?? 'available';
            if ($avail === 'available' || $avail === 'in_progress') {
                $availableCount++;
            } elseif ($avail === 'upcoming') {
                $upcomingCount++;
            }
            if (!empty($e['completed_attempt'])) {
                $completedCount++;
                $tm = (float)($e['completed_attempt']['total_marks'] ?: $e['total_marks'] ?: 100);
                $sc = (float)($e['completed_attempt']['score'] ?? 0);
                if ($tm > 0) {
                    $scorePctSum += ($sc / $tm) * 100.0;
                }
            }
        }

        $avgScorePct = $completedCount > 0 ? round($scorePctSum / $completedCount, 1) : null;

        View::render('student.online_exams', [
            'title'             => 'Online Exam - Kalavanta Edutech',
            'headerTitle'       => 'Online Exam',
            'headerSubtitle'    => 'Review exam rules, total marks, schedules, and launch timed assessments',
            'headerIcon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>',
            'searchPlaceholder' => 'Search online exams...',
            'student'           => $student,
            'exams'             => $exams,
            'totalExams'        => count($exams),
            'availableCount'    => $availableCount,
            'upcomingCount'     => $upcomingCount,
            'completedCount'    => $completedCount,
            'avgScorePct'       => $avgScorePct,
        ], 'student');
    }

    public function view(Request $request, Response $response): void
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

        $examId = (int)$request->input('id', 0);
        $exam = $examId > 0 ? OnlineExam::findById($examId) : null;
        if (!$exam) {
            $response->redirect('/student/online-exams');
            return;
        }

        $attempts = OnlineExam::getAttemptsForStudent($examId, $studentId);
        $activeAttempt = null;
        $completedAttempt = null;

        foreach ($attempts as $idx => $att) {
            if ($att['status'] === 'in_progress') {
                $expTs = strtotime((string)$att['expires_at'] . ' UTC');
                if ($expTs !== false && time() >= $expTs) {
                    $savedAns = json_decode((string)($att['answers_json'] ?? '{}'), true);
                    if (!is_array($savedAns)) {
                        $savedAns = [];
                    }
                    $att = OnlineExam::finalizeAttempt($exam, $att, $savedAns, 'timed_out');
                    $attempts[$idx] = $att;
                } else {
                    $activeAttempt = $att;
                    break;
                }
            }
            if (in_array($att['status'], ['submitted', 'timed_out'], true) && $completedAttempt === null) {
                $completedAttempt = $att;
            }
        }

        $startsTs = !empty($exam['starts_at']) ? strtotime((string)$exam['starts_at']) : false;
        $endsTs = !empty($exam['ends_at']) ? strtotime((string)$exam['ends_at']) : false;
        $now = time();

        $isUpcoming = ($startsTs !== false && $startsTs > $now);
        $isClosed = ($endsTs !== false && $endsTs < $now);
        $attemptsUsed = count($attempts);
        $maxAttempts = max(1, (int)$exam['max_attempts']);

        $phase = 'details';
        $questions = [];
        $remainingSeconds = 0;
        $savedAnswers = [];

        if ($activeAttempt !== null) {
            $phase = 'runner';
            $questions = OnlineExam::getQuestions($examId, false);
            $expTs = strtotime((string)$activeAttempt['expires_at'] . ' UTC');
            $remainingSeconds = max(1, ($expTs !== false ? $expTs : ($now + ((int)$exam['duration_minutes'] * 60))) - $now);
            $decodedAns = json_decode((string)($activeAttempt['answers_json'] ?? '{}'), true);
            $savedAnswers = is_array($decodedAns) ? $decodedAns : [];
        } elseif ($completedAttempt !== null && ($attemptsUsed >= $maxAttempts || $request->input('mode') === 'result')) {
            $phase = 'result';
            $questions = OnlineExam::getQuestions($examId, true);
            $decodedAns = json_decode((string)($completedAttempt['answers_json'] ?? '{}'), true);
            $savedAnswers = is_array($decodedAns) ? $decodedAns : [];
        } else {
            $questions = OnlineExam::getQuestions($examId, false);
        }

        View::render('student.online_exam_window', [
            'title'            => $exam['title'] . ' - Online Exam',
            'student'          => $student,
            'exam'             => $exam,
            'phase'            => $phase,
            'questions'        => $questions,
            'questionCount'    => count($questions),
            'activeAttempt'    => $activeAttempt,
            'completedAttempt' => $completedAttempt,
            'savedAnswers'     => $savedAnswers,
            'remainingSeconds' => $remainingSeconds,
            'isUpcoming'       => $isUpcoming,
            'isClosed'         => $isClosed,
            'attemptsUsed'     => $attemptsUsed,
            'maxAttempts'      => $maxAttempts,
        ], null);
    }

    public function start(Request $request, Response $response): void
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

        $examId = (int)$request->input('exam_id', 0);
        $acceptedRules = (string)$request->input('accepted_rules', '0');
        if ($acceptedRules !== '1') {
            $response->json(['success' => false, 'message' => 'Please confirm that you have read and agreed to the exam rules.'], 422);
            return;
        }

        $exam = $examId > 0 ? OnlineExam::findById($examId) : null;
        if (!$exam) {
            $response->json(['success' => false, 'message' => 'Online exam not found.'], 404);
            return;
        }

        $now = time();
        $startsTs = !empty($exam['starts_at']) ? strtotime((string)$exam['starts_at']) : false;
        $endsTs = !empty($exam['ends_at']) ? strtotime((string)$exam['ends_at']) : false;
        if ($startsTs !== false && $startsTs > $now) {
            $response->json(['success' => false, 'message' => 'This exam has not started yet.'], 403);
            return;
        }
        if ($endsTs !== false && $endsTs < $now) {
            $response->json(['success' => false, 'message' => 'The exam submission window has closed.'], 403);
            return;
        }

        $attempts = OnlineExam::getAttemptsForStudent($examId, $studentId);
        foreach ($attempts as $att) {
            if ($att['status'] === 'in_progress') {
                $expTs = strtotime((string)$att['expires_at'] . ' UTC');
                if ($expTs !== false && $now < $expTs) {
                    $response->json(['success' => true, 'attempt_id' => (int)$att['id']]);
                    return;
                }
            }
        }

        $maxAttempts = max(1, (int)$exam['max_attempts']);
        if (count($attempts) >= $maxAttempts) {
            $response->json(['success' => false, 'message' => 'You have already completed your maximum allowed attempt(s) for this exam.'], 409);
            return;
        }

        $questions = OnlineExam::getQuestions($examId, false);
        if (empty($questions)) {
            $response->json(['success' => false, 'message' => 'This exam has no published questions yet.'], 422);
            return;
        }

        $attempt = OnlineExam::startAttempt($exam, $studentId);
        AuditService::log($userId, 'online_exam.started', 'online_exam_attempt', (int)$attempt['id'], ['exam_id' => $examId]);

        $response->json([
            'success'    => true,
            'attempt_id' => (int)$attempt['id'],
            'expires_at' => $attempt['expires_at'],
        ]);
    }

    public function saveAnswer(Request $request, Response $response): void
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

        $attemptId = (int)$request->input('attempt_id', 0);
        $attempt = $attemptId > 0 ? OnlineExam::findAttemptForStudent($attemptId, $studentId) : null;
        if (!$attempt || $attempt['status'] !== 'in_progress') {
            $response->json(['success' => false, 'message' => 'Exam attempt is no longer active.'], 409);
            return;
        }

        $answersRaw = (string)$request->input('answers_json', '{}');
        $answers = json_decode($answersRaw, true);
        if (!is_array($answers)) {
            $answers = [];
        }
        $tabSwitches = (int)$request->input('tab_switches', 0);

        $expTs = strtotime((string)$attempt['expires_at'] . ' UTC');
        if ($expTs !== false && time() >= $expTs) {
            $exam = OnlineExam::findById((int)$attempt['exam_id']);
            if ($exam) {
                OnlineExam::finalizeAttempt($exam, $attempt, $answers, 'timed_out', $tabSwitches);
            }
            $response->json(['success' => false, 'timed_out' => true, 'message' => 'Exam time expired and was auto-submitted.']);
            return;
        }

        OnlineExam::saveAnswers($attemptId, $studentId, $answers, $tabSwitches);
        $response->json(['success' => true]);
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

        $attemptId = (int)$request->input('attempt_id', 0);
        $attempt = $attemptId > 0 ? OnlineExam::findAttemptForStudent($attemptId, $studentId) : null;
        if (!$attempt) {
            $response->json(['success' => false, 'message' => 'Exam attempt not found.'], 404);
            return;
        }

        $exam = OnlineExam::findById((int)$attempt['exam_id']);
        if (!$exam) {
            $response->json(['success' => false, 'message' => 'Exam not found.'], 404);
            return;
        }

        if ($attempt['status'] !== 'in_progress') {
            $response->json([
                'success'  => true,
                'redirect' => '/student/online-exams/view?id=' . (int)$exam['id'],
            ]);
            return;
        }

        $answersRaw = (string)$request->input('answers_json', '{}');
        $answers = json_decode($answersRaw, true);
        if (!is_array($answers)) {
            $answers = [];
        }
        $reason = (string)$request->input('reason', 'submitted');
        $finalStatus = ($reason === 'timed_out') ? 'timed_out' : 'submitted';
        $tabSwitches = (int)$request->input('tab_switches', 0);

        $finalAttempt = OnlineExam::finalizeAttempt($exam, $attempt, $answers, $finalStatus, $tabSwitches);
        AuditService::log($userId, 'online_exam.submitted', 'online_exam_attempt', (int)$finalAttempt['id'], [
            'exam_id' => (int)$exam['id'],
            'score'   => $finalAttempt['score'],
        ]);

        $response->json([
            'success'  => true,
            'redirect' => '/student/online-exams/view?id=' . (int)$exam['id'],
        ]);
    }
}
