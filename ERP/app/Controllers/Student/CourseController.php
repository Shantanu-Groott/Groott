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

class CourseController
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

        View::render('student.module_workspace', [
            'title'             => ($activeModule['title'] ?? 'Module') . ' - ' . ($course['name'] ?? 'Curriculum'),
            'student'           => $student,
            'course'            => $course,
            'modules'           => $modules,
            'activeModule'      => $activeModule,
            'initialLessonCode' => $lessonCode,
        ], null);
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

        // Load student's assignment submissions keyed by assignment_id
        $submissionMap = [];
        try {
            $subStmt = $db->prepare('SELECT * FROM assessment_submissions WHERE student_id = :sid');
            $subStmt->execute(['sid' => (string)$studentId]);
            foreach ($subStmt->fetchAll() as $sub) {
                $submissionMap[(string)$sub['assignment_id']] = $sub;
            }
        } catch (\Throwable $e) {
            error_log('CourseController submissions fetch failed: ' . $e->getMessage());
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

            $assignments = [];
            foreach (($cmsItem['assignments'] ?? []) as $a) {
                $aId = (string)$a['id'];
                $a['submission'] = $submissionMap[$aId] ?? null;
                $assignments[] = $a;
            }

            $subtitle = $cmsItem && !empty($cmsItem['description'])
                ? mb_strimwidth((string)$cmsItem['description'], 0, 95, '...')
                : ($s['department_name'] . ' · ' . (int)$s['credits'] . ' Credits');

            $trackItem = [
                'subject_id'       => (int)$s['id'],
                'code'             => $c,
                'name'             => $cmsItem ? (string)$cmsItem['title'] : (string)$s['name'],
                'subtitle'         => $subtitle,
                'description'      => $cmsItem['description'] ?? $subtitle,
                'progress'         => $computedProg,
                'display_progress' => $computedProg,
                'status'           => $courseStatus,
                'icon'             => $this->iconForCourse($c),
                'price'            => 'Included',
                'is_enrolled'      => $isCurEnrolled,
                'is_cms'           => (bool)$cmsItem,
                'department_name'  => $s['department_name'] ?? 'Academic',
                'credits'          => (int)($s['credits'] ?? 3),
                'instructor_name'  => ($cmsItem['instructor_name'] ?? '') ?: ($s['instructor_name'] ?? 'Faculty Lead'),
                'instructor_title' => ($cmsItem['instructor_title'] ?? '') ?: ($s['instructor_title'] ?? 'Instructor'),
                'modules'          => $modules,
                'assignments'      => $assignments,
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

        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $response->json(['success' => false, 'message' => 'Student profile not found.'], 403);
            return;
        }

        $codeToBuy = strtoupper(trim((string)$request->input('code', $request->input('track', ''))));
        $db = Database::getConnection();

        $subStmt = $db->prepare('SELECT id, code, name FROM subjects WHERE code = :code LIMIT 1');
        $subStmt->execute(['code' => $codeToBuy]);
        $subject = $subStmt->fetch();

        if (!$subject) {
            $response->json(['success' => false, 'message' => 'Course not found.'], 404);
            return;
        }

        $ins = $db->prepare("
            INSERT INTO student_enrollments (student_id, subject_id, status, progress_pct)
            VALUES (:sid, :subid, 'enrolled', 0)
            ON DUPLICATE KEY UPDATE status = IF(status = 'dropped', 'enrolled', status)
        ");
        $ins->execute([
            'sid'   => (int)$student['id'],
            'subid' => (int)$subject['id'],
        ]);

        AuditService::log($userId, 'course.enrolled', 'subject', (int)$subject['id'], ['code' => $subject['code']]);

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

        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $response->json(['success' => false, 'message' => 'Student profile not found.'], 403);
            return;
        }
        $studentId = (int)$student['id'];

        $courseCode = strtoupper(trim((string)$request->input('course_code', '')));
        $lessonCode = trim((string)$request->input('lesson_code', ''));
        $status = trim((string)$request->input('status', 'in_progress'));

        if (!in_array($status, ['not_started', 'in_progress', 'completed'], true)) {
            $status = 'in_progress';
        }

        $db = Database::getConnection();
        $subStmt = $db->prepare('SELECT id FROM subjects WHERE code = :code LIMIT 1');
        $subStmt->execute(['code' => $courseCode]);
        $subject = $subStmt->fetch();

        if (!$subject || $lessonCode === '') {
            $response->json(['success' => false, 'message' => 'Invalid course or lesson identifier.'], 422);
            return;
        }

        $enrCheck = $db->prepare("SELECT id FROM student_enrollments WHERE student_id = :sid AND subject_id = :subid AND status != 'dropped' LIMIT 1");
        $enrCheck->execute(['sid' => $studentId, 'subid' => (int)$subject['id']]);
        if (!$enrCheck->fetch()) {
            $response->json(['success' => false, 'message' => 'Please enroll in this course before saving progress.'], 403);
            return;
        }

        $up = $db->prepare("
            INSERT INTO student_lesson_progress (student_id, subject_code, lesson_code, status)
            VALUES (:sid, :cc, :lc, :st)
            ON DUPLICATE KEY UPDATE status = VALUES(status)
        ");
        $up->execute([
            'sid' => $studentId,
            'cc'  => $courseCode,
            'lc'  => $lessonCode,
            'st'  => $status,
        ]);

        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        $trackMods = isset($cmsCurricula[$courseCode]) ? $this->buildCmsModules($cmsCurricula[$courseCode]) : [];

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

        $db->prepare('UPDATE student_enrollments SET progress_pct = :pct, status = :st WHERE student_id = :sid AND subject_id = :subid')
           ->execute([
               'pct'   => $newPct,
               'st'    => $newEnrollStatus,
               'sid'   => $studentId,
               'subid' => (int)$subject['id'],
           ]);

        $response->json([
            'success'         => true,
            'course_code'     => $courseCode,
            'lesson_code'     => $lessonCode,
            'lesson_status'   => $status,
            'course_progress' => $newPct,
        ]);
    }

    public function submitAssignment(Request $request, Response $response): void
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

                $modLessons[] = [
                    'code'             => (string)$l['id'],
                    'display_code'     => $shortCode,
                    'title'            => (string)$l['title'],
                    'status'           => 'not_started',
                    'duration'         => (string)($l['duration'] ?: '2 hours'),
                    'notes_file'       => $l['notes_file'] ?? '',
                    'summary'          => (string)($m['description'] ?: 'Structured lecture session from ' . $m['title'] . '.'),
                    'key_points'       => array_values(array_filter([
                        !empty($m['subtitle']) ? 'Schedule: ' . $m['subtitle'] : '',
                        !empty($cmsCurriculum['batch_timing']) ? 'Format: ' . $cmsCurriculum['batch_timing'] : '',
                        !empty($l['notes_file']) ? 'Attached study notes: ' . $l['notes_file'] : 'Complete the session reading and hands-on lab check.',
                    ])),
                    'commands'         => '',
                    'lab_instructions' => !empty($assigns[$idx]['instructions'])
                        ? $assigns[$idx]['title'] . ': ' . $assigns[$idx]['instructions']
                        : 'Complete the practical exercises covered in this lecture.',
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
        if (str_contains($code, '302')) return 'hacker';
        if (str_contains($code, '303')) return 'key';
        if (str_contains($code, '304')) return 'forensics';
        if (str_starts_with($code, 'CS')) return 'database';
        return 'shield';
    }
}
