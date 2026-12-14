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
use App\Services\Logger;

class CourseController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];

        $data = $this->loadTracksForStudent($studentId);
        $subjects = $data['subjects'];
        $allTracks = $data['allTracks'];
        $enrolledCourses = $data['enrolledCourses'];

        $defaultTrack = '';
        foreach ($allTracks as $tr) {
            if (!empty($tr['is_enrolled'])) {
                $defaultTrack = (string)$tr['code'];
                break;
            }
        }
        if ($defaultTrack === '') {
            $defaultTrack = (string)($allTracks[0]['code'] ?? ($enrolledCourses[0] ?? ''));
        }
        $track = strtoupper(trim((string)$request->input('course', $request->input('track', $defaultTrack))));
        $activeCode = isset($data['tracksByCode'][$track]) ? $track : $defaultTrack;

        $hasParam = ($request->input('course') !== null && trim((string)$request->input('course')) !== '')
                 || ($request->input('track') !== null && trim((string)$request->input('track')) !== '');
        $initialView = ($hasParam && $activeCode !== '') ? 'modules' : 'courses';

        if ($initialView === 'modules' && !empty($data['tracksByCode'][$activeCode]['is_enrolled'])) {
            $this->touchLastAccessed($studentId, (int)$data['tracksByCode'][$activeCode]['subject_id']);
        }

        View::render('student.curriculum', [
            'title'                => 'Curriculum',
            'headerTitle'          => 'Curriculum',
            'headerSubtitle'       => 'Explore your learning path and course progress',
            'backUrl'              => '/student/dashboard',
            'headerIcon'           => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
            'searchPlaceholder'    => 'Search modules...',
            'student'              => $student,
            'subjects'             => $subjects,
            'allTracks'            => $allTracks,
            'enrolledCourses'      => $enrolledCourses,
            'selectedTrack'        => $activeCode,
            'initialView'          => $initialView,
            'contentError'         => !ContentCatalog::isAvailable(),
            'overallProgress'      => $data['overallProgress'],
            'enrolledCoursesCount' => $data['enrolledCount'],
            'completedLabsCount'   => $data['completedLessonsTotal'],
            'pendingLabsCount'     => $data['pendingLessonsTotal'],
        ], 'student');
    }

    public function module(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];

        $data = $this->loadTracksForStudent($studentId);
        $defaultCode = '';
        foreach ($data['allTracks'] as $tr) {
            if (!empty($tr['is_enrolled'])) {
                $defaultCode = (string)$tr['code'];
                break;
            }
        }
        if ($defaultCode === '') {
            $defaultCode = (string)($data['allTracks'][0]['code'] ?? ($data['enrolledCourses'][0] ?? ''));
        }
        $courseCode = strtoupper(trim((string)$request->input('course', $request->input('track', $defaultCode))));
        $moduleNum = (int)$request->input('module', 1);
        $lessonCode = trim((string)$request->input('lesson', ''));

        $course = $data['tracksByCode'][$courseCode] ?? ($data['allTracks'][0] ?? null);
        if (!$course) {
            $response->redirect('/student/curriculum');
            return;
        }

        if (empty($course['is_enrolled'])) {
            $response->redirect('/student/curriculum?course=' . urlencode($course['code']));
            return;
        }

        $modules = $course['modules'] ?? [];
        $activeModule = $modules[0] ?? null;
        foreach ($modules as $m) {
            if ((int)($m['number'] ?? 0) === $moduleNum) {
                $activeModule = $m;
                break;
            }
        }

        if (!$activeModule) {
            $response->redirect('/student/curriculum?course=' . urlencode($course['code']));
            return;
        }

        $this->touchLastAccessed($studentId, (int)$course['subject_id']);

        View::render('student.module_workspace', [
            'title'             => ($activeModule['title'] ?? 'Module') . ' - ' . ($course['name'] ?? 'Curriculum'),
            'student'           => $student,
            'course'            => $course,
            'modules'           => $modules,
            'activeModule'      => $activeModule,
            'initialLessonCode' => $lessonCode,
        ], null);
    }

    private function touchLastAccessed(int $studentId, int $subjectId): void
    {
        if ($studentId <= 0 || $subjectId <= 0) {
            return;
        }
        try {
            Database::getConnection()
                ->prepare('UPDATE student_enrollments SET last_accessed_at = UTC_TIMESTAMP() WHERE student_id = :sid AND subject_id = :subid')
                ->execute(['sid' => $studentId, 'subid' => $subjectId]);
        } catch (\Throwable $e) {
            Logger::error('course.touch_last_accessed_failed', ['student_id' => $studentId, 'subject_id' => $subjectId, 'error' => $e->getMessage()]);
        }
    }

    private function loadTracksForStudent(int $studentId): array
    {
        $db = Database::getConnection();

        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        ContentCatalog::syncCurriculaToSubjects($db, $cmsCurricula);

        $subjects = $db->query("
            SELECT s.*, d.name AS department_name, d.code AS department_code
            FROM subjects s
            JOIN departments d ON s.department_id = d.id
            ORDER BY s.code ASC
        ")->fetchAll();

        $enrollStmt = $db->prepare("
            SELECT se.*, s.code AS subject_code
            FROM student_enrollments se
            JOIN subjects s ON se.subject_id = s.id
            WHERE se.student_id = :sid AND se.status != 'dropped'
        ");
        $enrollStmt->execute(['sid' => $studentId]);
        $enrollMap = [];
        foreach ($enrollStmt->fetchAll() as $er) {
            $enrollMap[strtoupper((string)$er['subject_code'])] = $er;
        }
        $enrolledCourses = array_keys($enrollMap);

        $studentFeeRows = $this->loadStudentFeeSummaries($db, $studentId);

        // Sort enrolled courses first, then by curriculum presence, then code
        usort($subjects, static function (array $a, array $b) use ($enrollMap, $cmsCurricula): int {
            $ca = strtoupper((string)$a['code']);
            $cb = strtoupper((string)$b['code']);
            $ea = isset($enrollMap[$ca]) ? 0 : 1;
            $eb = isset($enrollMap[$cb]) ? 0 : 1;
            if ($ea !== $eb) {
                return $ea <=> $eb;
            }
            $ha = isset($cmsCurricula[$ca]) ? 0 : 1;
            $hb = isset($cmsCurricula[$cb]) ? 0 : 1;
            if ($ha !== $hb) {
                return $ha <=> $hb;
            }
            return strcmp($ca, $cb);
        });

        $lessonStmt = $db->prepare('SELECT subject_code, lesson_code, status FROM student_lesson_progress WHERE student_id = :sid');
        $lessonStmt->execute(['sid' => $studentId]);
        $lessonProgressMap = [];
        foreach ($lessonStmt->fetchAll() as $lp) {
            $lessonProgressMap[strtoupper((string)$lp['subject_code'])][$lp['lesson_code']] = $lp['status'];
        }

        $allTracks = [];
        $tracksByCode = [];
        $enrolledProgressSum = 0;
        $completedLessonsTotal = 0;
        $pendingLessonsTotal = 0;

        foreach ($subjects as $s) {
            $c = strtoupper((string)$s['code']);
            $cmsItem = $cmsCurricula[$c] ?? null;

            $isCurEnrolled = isset($enrollMap[$c]);
            if (!empty($cmsCurricula) && !$cmsItem && !$isCurEnrolled) {
                continue;
            }
            $modules = $cmsItem ? $this->buildCmsModules($cmsItem) : [];
            $courseOverrides = $lessonProgressMap[$c] ?? [];

            $courseTotalLessons = 0;
            $courseCompletedLessons = 0;

            foreach ($modules as &$mod) {
                $modTotal = count($mod['lessons'] ?? []);
                $modDone = 0;

                foreach ($mod['lessons'] as &$lesson) {
                    $lCode = $lesson['code'];
                    $lesson['status'] = $courseOverrides[$lCode] ?? 'not_started';
                    if ($lesson['status'] === 'completed') {
                        $modDone++;
                        $courseCompletedLessons++;
                    }
                    $courseTotalLessons++;
                }
                unset($lesson);

                $mod['progress'] = $modTotal > 0 ? (int)round(($modDone / $modTotal) * 100) : 0;
                $mod['action_label'] = ($mod['progress'] === 100) ? 'Viewed' : (($mod['progress'] > 0) ? 'Continue' : 'Start Module');
            }
            unset($mod);

            if ($isCurEnrolled) {
                if ($courseTotalLessons > 0) {
                    $computedProg = (int)round(($courseCompletedLessons / $courseTotalLessons) * 100);
                } else {
                    $computedProg = (int)($enrollMap[$c]['progress_pct'] ?? 0);
                }
                $enrolledProgressSum += $computedProg;
                $completedLessonsTotal += $courseCompletedLessons;
                $pendingLessonsTotal += max(0, $courseTotalLessons - $courseCompletedLessons);
                $courseStatus = ($computedProg >= 100 || ($enrollMap[$c]['status'] ?? '') === 'completed') ? 'completed' : 'in_progress';
            } else {
                $computedProg = 0;
                $courseStatus = 'not_enrolled';
            }

            $subtitle = $cmsItem && !empty($cmsItem['description'])
                ? mb_strimwidth((string)$cmsItem['description'], 0, 95, '...')
                : ($s['department_name'] . ' · ' . (int)$s['credits'] . ' Credits');

            $trackName = $cmsItem ? (string)$cmsItem['title'] : (string)$s['name'];
            $feeApproval = $this->findMatchingFeeApproval($studentFeeRows, (int)$s['id'], $c, $trackName);

            $trackItem = [
                'subject_id'          => (int)$s['id'],
                'code'                => $c,
                'name'                => $trackName,
                'subtitle'            => $subtitle,
                'description'         => $cmsItem['description'] ?? $subtitle,
                'progress'            => $computedProg,
                'display_progress'    => $computedProg,
                'status'              => $courseStatus,
                'icon'                => $this->iconForCourse($c),
                'price'               => 'Included',
                'is_enrolled'         => $isCurEnrolled,
                'fee_approval_status' => $isCurEnrolled ? 'enrolled' : $feeApproval['status'],
                'verified_fee_id'     => $feeApproval['fee_id'],
                'is_cms'              => (bool)$cmsItem,
                'department_name'     => $s['department_name'] ?? 'Academic',
                'credits'             => (int)($s['credits'] ?? 3),
                'instructor_name'     => ($cmsItem['instructor_name'] ?? '') ?: ($s['instructor_name'] ?? 'Faculty Lead'),
                'instructor_title'    => ($cmsItem['instructor_title'] ?? '') ?: ($s['instructor_title'] ?? 'Instructor'),
                'modules'             => $modules,
            ];
            $allTracks[] = $trackItem;
            $tracksByCode[$c] = $trackItem;
        }

        $enrolledCount = count($enrolledCourses);
        $overallProgress = $enrolledCount > 0 ? (int)round($enrolledProgressSum / $enrolledCount) : 0;

        return [
            'subjects'              => $subjects,
            'allTracks'             => $allTracks,
            'tracksByCode'          => $tracksByCode,
            'enrolledCourses'       => $enrolledCourses,
            'enrolledCount'         => $enrolledCount,
            'overallProgress'       => $overallProgress,
            'completedLessonsTotal' => $completedLessonsTotal,
            'pendingLessonsTotal'   => $pendingLessonsTotal,
        ];
    }

    public function buy(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired. Please refresh the page.'], 419);
            return;
        }

        $student = Student::requireCurrent($response, true);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));

        $codeToBuy = strtoupper(trim((string)$request->input('code', $request->input('track', ''))));
        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        $cmsItem = $cmsCurricula[$codeToBuy] ?? null;
        $acceptsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $subStmt = $db->prepare('SELECT id, code, name FROM subjects WHERE code = :code LIMIT 1 FOR UPDATE');
            $subStmt->execute(['code' => $codeToBuy]);
            $subject = $subStmt->fetch();

            if (!$subject) {
                $db->rollBack();
                $response->json(['success' => false, 'message' => 'Course not found.'], 404);
                return;
            }
            $subjectId = (int)$subject['id'];
            $courseDisplayName = (string)($cmsItem['title'] ?? $subject['name']);

            // If already actively enrolled, return idempotent success without requiring another payment
            $existingStmt = $db->prepare("
                SELECT id, status, verified_fee_id FROM student_enrollments
                WHERE student_id = :sid AND subject_id = :subid
                LIMIT 1 FOR UPDATE
            ");
            $existingStmt->execute(['sid' => $studentId, 'subid' => $subjectId]);
            $existingEnroll = $existingStmt->fetch();
            if ($existingEnroll && in_array($existingEnroll['status'], ['enrolled', 'completed'], true)) {
                $db->commit();
                if ($acceptsJson) {
                    $response->json(['success' => true, 'message' => "Already enrolled in {$courseDisplayName}.", 'code' => $subject['code']]);
                } else {
                    $response->redirect('/student/curriculum?course=' . urlencode($codeToBuy));
                }
                return;
            }

            // Enforce approved enrollment policy: require verified full fee payment for this course
            $feeLockStmt = $db->prepare("
                SELECT id, subject_id, title, amount, status
                FROM fees
                WHERE student_id = :sid
                ORDER BY id ASC
                FOR UPDATE
            ");
            $feeLockStmt->execute(['sid' => $studentId]);
            $rawFees = $feeLockStmt->fetchAll();

            $feeRows = [];
            if (!empty($rawFees)) {
                $feeIds = array_map(static fn(array $r): int => (int)$r['id'], $rawFees);
                $ph = implode(',', array_fill(0, count($feeIds), '?'));
                $payStmt = $db->prepare("
                    SELECT fee_id,
                           COALESCE(SUM(CASE WHEN status = 'verified' THEN amount ELSE 0 END), 0) AS verified_paid,
                           COALESCE(SUM(CASE WHEN status = 'pending_verification' THEN amount ELSE 0 END), 0) AS pending_paid
                    FROM fee_payments
                    WHERE fee_id IN ({$ph})
                    GROUP BY fee_id
                ");
                $payStmt->execute($feeIds);
                $payMap = [];
                foreach ($payStmt->fetchAll() as $pm) {
                    $payMap[(int)$pm['fee_id']] = $pm;
                }
                foreach ($rawFees as $rf) {
                    $fid = (int)$rf['id'];
                    $rf['verified_paid'] = (float)($payMap[$fid]['verified_paid'] ?? 0);
                    $rf['pending_paid']  = (float)($payMap[$fid]['pending_paid'] ?? 0);
                    $feeRows[] = $rf;
                }
            }

            $approval = $this->findMatchingFeeApproval($feeRows, $subjectId, (string)$subject['code'], $courseDisplayName);
            if ($approval['status'] !== 'verified' || empty($approval['fee_id'])) {
                $db->rollBack();
                $denyMsg = $approval['status'] === 'pending_verification'
                    ? "Your fee payment for {$courseDisplayName} ({$subject['code']}) is still pending Accounts verification. Enrollment unlocks after approval."
                    : "Enrollment in {$courseDisplayName} ({$subject['code']}) requires a verified paid course fee invoice. Please submit payment on the Fees page first.";

                Logger::security('course.enroll_denied_unpaid', [
                    'student_id' => $studentId,
                    'course_code' => $codeToBuy,
                    'approval_status' => $approval['status'],
                ]);
                AuditService::log($userId, 'course.enroll_denied', 'subject', $subjectId, [
                    'code' => $subject['code'],
                    'reason' => $approval['status'],
                ]);

                if ($acceptsJson) {
                    $response->json([
                        'success'          => false,
                        'requires_payment' => true,
                        'approval_status'  => $approval['status'],
                        'redirect'         => '/student/fees',
                        'message'          => $denyMsg,
                    ], 402);
                } else {
                    Session::flash('error', $denyMsg);
                    $response->redirect('/student/fees');
                }
                return;
            }

            $verifiedFeeId = (int)$approval['fee_id'];
            $ins = $db->prepare("
                INSERT INTO student_enrollments (student_id, subject_id, verified_fee_id, content_uid, course_title_snapshot, status, progress_pct, last_accessed_at)
                VALUES (:sid, :subid, :fid, :cuid, :tsnap, 'enrolled', 0, UTC_TIMESTAMP())
                ON DUPLICATE KEY UPDATE
                    status = IF(status = 'dropped', 'enrolled', status),
                    verified_fee_id = COALESCE(VALUES(verified_fee_id), verified_fee_id),
                    content_uid = COALESCE(:cuid2, content_uid),
                    course_title_snapshot = COALESCE(:tsnap2, course_title_snapshot),
                    last_accessed_at = UTC_TIMESTAMP()
            ");
            $titleSnap = mb_substr($courseDisplayName, 0, 180);
            $cUid = $cmsItem['external_uid'] ?? null;
            $ins->execute([
                'sid'    => $studentId,
                'subid'  => $subjectId,
                'fid'    => $verifiedFeeId,
                'cuid'   => $cUid,
                'tsnap'  => $titleSnap,
                'cuid2'  => $cUid,
                'tsnap2' => $titleSnap,
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Logger::error('course.enroll_failed', ['student_id' => $studentId, 'code' => $codeToBuy, 'error' => $e->getMessage()]);
            $response->json(['success' => false, 'message' => 'Unable to enroll cleanly right now.'], 500);
            return;
        }

        AuditService::log($userId, 'course.enrolled', 'subject', $subjectId, [
            'code' => $subject['code'],
            'verified_fee_id' => $verifiedFeeId,
        ]);

        $acceptsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
                    || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

        if ($acceptsJson) {
            $response->json([
                'success' => true,
                'message' => "Enrolled in {$subject['name']} ({$subject['code']})!",
                'code'    => $subject['code'],
            ]);
            return;
        }

        $response->redirect('/student/curriculum?course=' . urlencode($codeToBuy) . '&enrolled=1');
    }

    public function updateLessonStatus(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired.'], 419);
            return;
        }

        $student = Student::requireCurrent($response, true);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];

        $courseCode = strtoupper(trim((string)$request->input('course_code', '')));
        $lessonCode = trim((string)$request->input('lesson_code', ''));
        $status = trim((string)$request->input('status', 'in_progress'));

        if (!in_array($status, ['not_started', 'in_progress', 'completed'], true)) {
            $status = 'in_progress';
        }

        if ($courseCode === '' || $lessonCode === '') {
            $response->json(['success' => false, 'message' => 'Course and lesson identifiers are required.'], 422);
            return;
        }

        // Validate course + lesson ownership against Content DB catalog BEFORE opening Student DB transaction
        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        if (!ContentCatalog::isAvailable() && empty($cmsCurricula)) {
            Logger::error('course.lesson_status_catalog_unavailable', ['student_id' => $studentId, 'course_code' => $courseCode, 'lesson_code' => $lessonCode]);
            $response->json(['success' => false, 'unavailable' => true, 'message' => 'Course catalog is temporarily unavailable to validate this lesson.'], 503);
            return;
        }
        if (!isset($cmsCurricula[$courseCode])) {
            Logger::warning('course.lesson_status_unknown_course', ['student_id' => $studentId, 'course_code' => $courseCode, 'lesson_code' => $lessonCode]);
            $response->json(['success' => false, 'message' => 'Course curriculum not found.'], 404);
            return;
        }

        $trackMods = $this->buildCmsModules($cmsCurricula[$courseCode]);
        $lessonContentUid = null;
        $lessonBelongsToCourse = false;
        foreach (($cmsCurricula[$courseCode]['modules'] ?? []) as $cm) {
            foreach (($cm['lessons'] ?? []) as $cl) {
                if ((string)$cl['id'] === $lessonCode) {
                    $lessonContentUid = $cl['external_uid'] ?? null;
                    $lessonBelongsToCourse = true;
                    break 2;
                }
            }
        }
        if (!$lessonBelongsToCourse) {
            Logger::warning('course.invalid_lesson_course_mismatch', ['student_id' => $studentId, 'course_code' => $courseCode, 'lesson_code' => $lessonCode]);
            $response->json(['success' => false, 'message' => 'The submitted lesson does not belong to the selected course.'], 422);
            return;
        }

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $subStmt = $db->prepare('SELECT id FROM subjects WHERE code = :code LIMIT 1');
            $subStmt->execute(['code' => $courseCode]);
            $subject = $subStmt->fetch();

            if (!$subject || $lessonCode === '') {
                $db->rollBack();
                $response->json(['success' => false, 'message' => 'Invalid course or lesson identifier.'], 422);
                return;
            }

            $enrCheck = $db->prepare("SELECT id FROM student_enrollments WHERE student_id = :sid AND subject_id = :subid AND status != 'dropped' LIMIT 1 FOR UPDATE");
            $enrCheck->execute(['sid' => $studentId, 'subid' => (int)$subject['id']]);
            if (!$enrCheck->fetch()) {
                $db->rollBack();
                $response->json(['success' => false, 'message' => 'Please enroll in this course before saving progress.'], 403);
                return;
            }

            $up = $db->prepare("
                INSERT INTO student_lesson_progress (student_id, subject_code, lesson_code, content_uid, status)
                VALUES (:sid, :cc, :lc, :cuid, :st)
                ON DUPLICATE KEY UPDATE
                    status = VALUES(status),
                    content_uid = COALESCE(VALUES(content_uid), content_uid)
            ");
            $up->execute([
                'sid'  => $studentId,
                'cc'   => $courseCode,
                'lc'   => $lessonCode,
                'cuid' => $lessonContentUid,
                'st'   => $status,
            ]);

            $lpStmt = $db->prepare('SELECT lesson_code, status FROM student_lesson_progress WHERE student_id = :sid AND subject_code = :cc');
            $lpStmt->execute(['sid' => $studentId, 'cc' => $courseCode]);
            $savedMap = [];
            foreach ($lpStmt->fetchAll() as $r) {
                $savedMap[$r['lesson_code']] = $r['status'];
            }

            $totalLessons = 0;
            $doneLessons = 0;
            foreach ($trackMods as $m) {
                foreach ($m['lessons'] as $l) {
                    $totalLessons++;
                    $st = $savedMap[$l['code']] ?? 'not_started';
                    if ($st === 'completed') {
                        $doneLessons++;
                    }
                }
            }

            $newPct = $totalLessons > 0 ? (int)round(($doneLessons / $totalLessons) * 100) : 0;
            $newEnrollStatus = ($totalLessons > 0 && $newPct >= 100) ? 'completed' : 'enrolled';

            $db->prepare('UPDATE student_enrollments SET progress_pct = :pct, status = :st, last_accessed_at = UTC_TIMESTAMP() WHERE student_id = :sid AND subject_id = :subid')
               ->execute([
                   'pct'   => $newPct,
                   'st'    => $newEnrollStatus,
                   'sid'   => $studentId,
                   'subid' => (int)$subject['id'],
               ]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Logger::error('course.lesson_status_save_failed', ['student_id' => $studentId, 'course_code' => $courseCode, 'lesson_code' => $lessonCode, 'error' => $e->getMessage()]);
            $response->json(['success' => false, 'unavailable' => true, 'message' => 'Failed to persist lesson progress cleanly.'], 503);
            return;
        }

        $response->json([
            'success'         => true,
            'course_code'     => $courseCode,
            'lesson_code'     => $lessonCode,
            'lesson_status'   => $status,
            'course_progress' => $newPct,
        ]);
    }

    /**
     * Records verified active study time spent in the lesson workspace (`POST /student/curriculum/track-time`).
     */
    public function trackTime(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired.'], 419);
            return;
        }

        $student = Student::requireCurrent($response, true);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];

        $courseCode = strtoupper(trim((string)$request->input('course_code', '')));
        $lessonCode = trim((string)$request->input('lesson_code', ''));
        $seconds = (int)$request->input('seconds', 0);

        if ($courseCode === '' || $lessonCode === '' || $seconds <= 0) {
            $response->json(['success' => false, 'message' => 'Invalid study time payload.'], 422);
            return;
        }

        // Bound each heartbeat delta to 120s so stale or hibernated tabs cannot artificially inflate hours
        $delta = min(120, max(1, $seconds));

        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        $lessonContentUid = null;
        $validLesson = false;
        if (isset($cmsCurricula[$courseCode]['modules'])) {
            foreach ($cmsCurricula[$courseCode]['modules'] as $cm) {
                foreach (($cm['lessons'] ?? []) as $cl) {
                    if ((string)$cl['id'] === $lessonCode) {
                        $lessonContentUid = $cl['external_uid'] ?? null;
                        $validLesson = true;
                        break 2;
                    }
                }
            }
        }
        if (!$validLesson) {
            $response->json(['success' => false, 'message' => 'Unknown course lesson.'], 404);
            return;
        }

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $subStmt = $db->prepare('SELECT id FROM subjects WHERE UPPER(code) = :code LIMIT 1');
            $subStmt->execute(['code' => $courseCode]);
            $subject = $subStmt->fetch();
            if (!$subject) {
                $db->rollBack();
                $response->json(['success' => false, 'message' => 'Course subject not found.'], 404);
                return;
            }

            $enrCheck = $db->prepare("SELECT id FROM student_enrollments WHERE student_id = :sid AND subject_id = :subid AND status != 'dropped' LIMIT 1");
            $enrCheck->execute(['sid' => $studentId, 'subid' => (int)$subject['id']]);
            if (!$enrCheck->fetch()) {
                $db->rollBack();
                $response->json(['success' => false, 'message' => 'Course enrollment required.'], 403);
                return;
            }

            $up = $db->prepare("
                INSERT INTO student_lesson_progress (student_id, subject_code, lesson_code, content_uid, status, time_spent_seconds, last_studied_at)
                VALUES (:sid, :cc, :lc, :cuid, 'in_progress', :delta, UTC_TIMESTAMP())
                ON DUPLICATE KEY UPDATE
                    time_spent_seconds = time_spent_seconds + :delta2,
                    last_studied_at = UTC_TIMESTAMP(),
                    content_uid = COALESCE(VALUES(content_uid), content_uid)
            ");
            $up->execute([
                'sid'    => $studentId,
                'cc'     => $courseCode,
                'lc'     => $lessonCode,
                'cuid'   => $lessonContentUid,
                'delta'  => $delta,
                'delta2' => $delta,
            ]);

            $db->prepare('UPDATE student_enrollments SET last_accessed_at = UTC_TIMESTAMP() WHERE student_id = :sid AND subject_id = :subid')
               ->execute(['sid' => $studentId, 'subid' => (int)$subject['id']]);

            $totStmt = $db->prepare('SELECT time_spent_seconds FROM student_lesson_progress WHERE student_id = :sid AND subject_code = :cc AND lesson_code = :lc LIMIT 1');
            $totStmt->execute(['sid' => $studentId, 'cc' => $courseCode, 'lc' => $lessonCode]);
            $lessonSeconds = (int)$totStmt->fetchColumn();

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Logger::error('course.track_time_failed', ['student_id' => $studentId, 'course_code' => $courseCode, 'lesson_code' => $lessonCode, 'error' => $e->getMessage()]);
            $response->json(['success' => false, 'unavailable' => true, 'message' => 'Unable to record study time right now.'], 503);
            return;
        }

        $response->json([
            'success'            => true,
            'recorded_seconds'   => $delta,
            'lesson_total_secs'  => $lessonSeconds,
        ]);
    }

    private function buildCmsModules(array $cmsCurriculum): array
    {
        $modules = [];
        $assigns = $cmsCurriculum['assignments'] ?? [];

        foreach (($cmsCurriculum['modules'] ?? []) as $idx => $m) {
            $modNum = (int)($m['display_order'] ?: ($idx + 1));
            $imgNum = (($modNum - 1) % 4) + 1;
            $modLessons = [];

            foreach (($m['lessons'] ?? []) as $lIdx => $l) {
                $shortCode = $l['id'];
                if (preg_match('/w(\d+)-d(\d+)/i', (string)$l['id'], $matches)) {
                    $shortCode = 'W' . ltrim($matches[1], '0') . '·D' . $matches[2];
                } else {
                    $shortCode = $modNum . '.' . ($lIdx + 1);
                }

                $rawNotesFile = trim((string)($l['notes_file'] ?? ''));
                $resolvedNotePath = $rawNotesFile !== '' ? self::resolveLessonResourcePath($rawNotesFile) : null;
                $notesAvailable = ($resolvedNotePath !== null);
                $courseCodeUpper = strtoupper(trim((string)($cmsCurriculum['code'] ?? '')));
                $labUrl = Validator::safeHttpUrl((string)($l['lab_url'] ?? ''));

                $modLessons[] = [
                    'code'               => (string)$l['id'],
                    'display_code'       => $shortCode,
                    'title'              => (string)$l['title'],
                    'status'             => 'not_started',
                    'duration'           => trim((string)($l['duration'] ?? '')) ?: 'Unspecified',
                    'notes_file'         => $rawNotesFile !== '' ? basename($rawNotesFile) : '',
                    'notes_available'    => $notesAvailable,
                    'notes_download_url' => $notesAvailable
                        ? ('/student/curriculum/resource?course=' . rawurlencode($courseCodeUpper) . '&lesson=' . rawurlencode((string)$l['id']))
                        : '',
                    'has_virtual_lab'    => ($labUrl !== null),
                    'lab_url'            => $labUrl ?? '',
                    'summary'            => (string)($m['description'] ?: 'Structured lecture session from ' . $m['title'] . '.'),
                    'key_points'         => array_values(array_filter([
                        !empty($m['subtitle']) ? 'Schedule: ' . $m['subtitle'] : '',
                        !empty($cmsCurriculum['batch_timing']) ? 'Format: ' . $cmsCurriculum['batch_timing'] : '',
                        $rawNotesFile !== ''
                            ? ($notesAvailable ? 'Study notes attached: ' . basename($rawNotesFile) : 'Study notes listed (pending upload): ' . basename($rawNotesFile))
                            : 'Complete the session reading and guided exercise check.',
                    ])),
                    'commands'           => (string)($l['commands'] ?? ''),
                    'lab_instructions'   => !empty($assigns[$idx]['instructions'])
                        ? $assigns[$idx]['title'] . ': ' . $assigns[$idx]['instructions']
                        : 'Complete the guided learning exercises covered in this lecture.',
                ];
            }

            // Match module assignment by module title prefix/containment before falling back to module order index
            $matchedAssignment = null;
            $modTitleLower = strtolower((string)$m['title']);
            foreach ($assigns as $a) {
                $aModLower = strtolower((string)($a['module_title'] ?? ''));
                if ($aModLower !== '' && ($modTitleLower !== '' && (str_contains($aModLower, $modTitleLower) || str_contains($modTitleLower, $aModLower)))) {
                    $matchedAssignment = $a;
                    break;
                }
            }
            if ($matchedAssignment === null) {
                $matchedAssignment = $assigns[$idx] ?? null;
            }

            $modules[] = [
                'id'           => $m['id'],
                'number'       => $modNum,
                'title'        => (string)$m['title'],
                'subtitle'     => (string)($m['subtitle'] ?? ''),
                'description'  => (string)($m['description'] ?? ''),
                'progress'     => 0,
                'image'        => '/assets/img/curriculum-mod' . $imgNum . '.png',
                'action_label' => 'Start Module',
                'assignment'   => $matchedAssignment,
                'lessons'      => $modLessons,
            ];
        }

        return $modules;
    }

    private function iconForCourse(string $code): string
    {
        $u = strtoupper($code);
        if (str_contains($u, 'DSC') || str_starts_with($u, 'DS') || str_starts_with($u, 'CS')) return 'database';
        if (str_contains($u, 'OPS') || str_contains($u, 'DEV')) return 'network';
        if (str_contains($u, 'FLT') || str_contains($u, 'MOB')) return 'theory';
        if (str_contains($u, '302')) return 'hacker';
        if (str_contains($u, '303')) return 'key';
        if (str_contains($u, '304')) return 'forensics';
        return 'shield';
    }

    /**
     * Serve lesson study notes securely (`GET /student/curriculum/resource?course=...&lesson=...`).
     * Enforces active course enrollment and restricts file lookup strictly to `storage/resources/lessons`.
     */
    public function downloadResource(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));

        $courseCode = strtoupper(trim((string)$request->input('course', '')));
        $lessonCode = trim((string)$request->input('lesson', ''));
        if ($courseCode === '' || $lessonCode === '') {
            $response->setStatusCode(400);
            echo 'Missing course or lesson parameter.';
            return;
        }

        $db = Database::getConnection();
        $enrStmt = $db->prepare("
            SELECT se.id FROM student_enrollments se
            JOIN subjects s ON s.id = se.subject_id
            WHERE se.student_id = :sid AND UPPER(s.code) = :code AND se.status != 'dropped'
            LIMIT 1
        ");
        $enrStmt->execute(['sid' => $studentId, 'code' => $courseCode]);
        if (!$enrStmt->fetch()) {
            Logger::security('curriculum.resource_denied_unenrolled', [
                'student_id' => $studentId,
                'course_code' => $courseCode,
                'lesson_code' => $lessonCode,
            ]);
            $response->setStatusCode(403);
            View::render('errors.403', [
                'title'   => 'Enrollment Required',
                'message' => 'You must be enrolled in this course to download lesson resources.',
            ]);
            return;
        }

        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        $cmsCourse = $cmsCurricula[$courseCode] ?? null;
        $notesFile = '';
        if ($cmsCourse) {
            foreach (($cmsCourse['modules'] ?? []) as $mod) {
                foreach (($mod['lessons'] ?? []) as $l) {
                    if ((string)$l['id'] === $lessonCode) {
                        $notesFile = trim((string)($l['notes_file'] ?? ''));
                        break 2;
                    }
                }
            }
        }

        if ($notesFile === '') {
            $response->setStatusCode(404);
            View::render('errors.404', ['title' => 'Lesson Resource Not Found']);
            return;
        }

        $resolved = self::resolveLessonResourcePath($notesFile);
        if ($resolved === null || !is_file($resolved)) {
            Logger::warning('curriculum.resource_file_missing', [
                'course_code' => $courseCode,
                'lesson_code' => $lessonCode,
                'notes_file'  => basename($notesFile),
            ]);
            $response->setStatusCode(404);
            View::render('errors.404', ['title' => 'Resource File Not Uploaded Yet']);
            return;
        }

        $safeDownloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($notesFile)) ?: 'study-notes';
        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = @finfo_file($finfo, $resolved);
                @finfo_close($finfo);
                if (is_string($detected) && in_array(strtolower($detected), [
                    'application/pdf', 'text/plain', 'text/markdown', 'text/csv',
                    'application/zip', 'image/png', 'image/jpeg', 'image/webp',
                ], true)) {
                    $mime = strtolower($detected);
                }
            }
        }

        AuditService::log($userId, 'lesson.resource_downloaded', 'curriculum_lesson', null, [
            'course_code' => $courseCode,
            'lesson_code' => $lessonCode,
            'file'        => $safeDownloadName,
        ]);

        if (!headers_sent()) {
            header('Content-Type: ' . $mime);
            header('Content-Disposition: attachment; filename="' . $safeDownloadName . '"');
            header('Content-Length: ' . (string)filesize($resolved));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store, max-age=0');
        }
        readfile($resolved);
    }

    public static function resolveLessonResourcePath(string $notesFile): ?string
    {
        $baseDir = ROOT_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'lessons';
        $realBase = realpath($baseDir);
        if ($realBase === false || !is_dir($realBase)) {
            return null;
        }

        $safeName = basename(str_replace('\\', '/', trim($notesFile)));
        if ($safeName === '' || $safeName === '.' || $safeName === '..' || str_contains($safeName, "\0")) {
            return null;
        }

        $candidate = $realBase . DIRECTORY_SEPARATOR . $safeName;
        $realCandidate = realpath($candidate);
        if ($realCandidate === false || !is_file($realCandidate)) {
            return null;
        }

        $prefix = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($realCandidate, $prefix)) {
            return null;
        }
        return $realCandidate;
    }

    private function loadStudentFeeSummaries(\PDO $db, int $studentId): array
    {
        $stmt = $db->prepare("
            SELECT f.id, f.subject_id, f.title, f.amount, f.status,
                   COALESCE(SUM(CASE WHEN fp.status = 'verified' THEN fp.amount ELSE 0 END), 0) AS verified_paid,
                   COALESCE(SUM(CASE WHEN fp.status = 'pending_verification' THEN fp.amount ELSE 0 END), 0) AS pending_paid
            FROM fees f
            LEFT JOIN fee_payments fp ON fp.fee_id = f.id
            WHERE f.student_id = :sid
            GROUP BY f.id
            ORDER BY f.id ASC
        ");
        $stmt->execute(['sid' => $studentId]);
        return $stmt->fetchAll();
    }

    /**
     * Evaluate whether a student has verified payment clearance for a specific course.
     * Returns ['status' => 'verified'|'pending_verification'|'payment_required', 'fee_id' => ?int].
     */
    private function findMatchingFeeApproval(array $feeRows, int $subjectId, string $code, string $name): array
    {
        $codeLower = strtolower(trim($code));
        $nameLower = strtolower(trim($name));
        $pendingFeeId = null;

        foreach ($feeRows as $f) {
            $fSubId = isset($f['subject_id']) && $f['subject_id'] !== null ? (int)$f['subject_id'] : 0;
            $titleLower = strtolower((string)($f['title'] ?? ''));
            $matchesCourse = ($fSubId === $subjectId)
                || ($fSubId === 0 && $codeLower !== '' && str_contains($titleLower, $codeLower))
                || ($fSubId === 0 && mb_strlen($nameLower) >= 4 && str_contains($titleLower, $nameLower));

            if (!$matchesCourse) {
                continue;
            }

            $amount = (float)($f['amount'] ?? 0);
            $verifiedPaid = (float)($f['verified_paid'] ?? 0);
            $pendingPaid = (float)($f['pending_paid'] ?? 0);

            if (($f['status'] ?? '') === 'paid' && ($verifiedPaid + 0.01) >= $amount && $amount > 0) {
                return ['status' => 'verified', 'fee_id' => (int)$f['id']];
            }
            if ($pendingPaid > 0 && $pendingFeeId === null) {
                $pendingFeeId = (int)$f['id'];
            }
        }

        if ($pendingFeeId !== null) {
            return ['status' => 'pending_verification', 'fee_id' => $pendingFeeId];
        }

        return ['status' => 'payment_required', 'fee_id' => null];
    }
}
