<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Attendance;
use App\Models\ContentCatalog;
use App\Models\Fee;
use App\Models\Mark;
use App\Models\OnlineExam;
use App\Models\Student;
use App\Services\Logger;

class DashboardController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }

        $studentId = (int)$student['id'];
        $classId = (int)$student['class_id'];
        $db = Database::getConnection();
        $dbWarnings = [];

        try {
            $attendanceStats = Attendance::getStudentStats($studentId);
        } catch (\Throwable $e) {
            Logger::error('dashboard.attendance_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $attendanceStats = ['total' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'late_excused' => 0, 'percentage' => 0];
            $dbWarnings[] = 'attendance';
        }

        try {
            $recentMarks = Mark::getSummaryByStudent($studentId);
        } catch (\Throwable $e) {
            Logger::error('dashboard.marks_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $recentMarks = [];
            $dbWarnings[] = 'exam grades';
        }

        try {
            $fees = Fee::getByStudent($studentId);
        } catch (\Throwable $e) {
            Logger::error('dashboard.fees_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $fees = [];
            $dbWarnings[] = 'fees';
        }

        // Enrolled courses joined with content.curricula metadata & lesson counts
        try {
            $enrollStmt = $db->prepare("
                SELECT se.subject_id, se.status, se.progress_pct, se.enrolled_at, se.last_accessed_at,
                       s.code, s.name, s.credits, s.instructor_name
                FROM student_enrollments se
                JOIN subjects s ON s.id = se.subject_id
                WHERE se.student_id = :sid AND se.status != 'dropped'
                ORDER BY COALESCE(se.last_accessed_at, se.enrolled_at) ASC, s.code ASC
            ");
            $enrollStmt->execute(['sid' => $studentId]);
            $enrolledRows = $enrollStmt->fetchAll();
        } catch (\Throwable $e) {
            Logger::error('dashboard.enrollments_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $enrolledRows = [];
            $dbWarnings[] = 'enrolled courses';
        }

        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        try {
            $lessonStmt = $db->prepare('SELECT subject_code, lesson_code, status, time_spent_seconds, updated_at FROM student_lesson_progress WHERE student_id = :sid');
            $lessonStmt->execute(['sid' => $studentId]);
            $lessonRows = $lessonStmt->fetchAll();
        } catch (\Throwable $e) {
            Logger::error('dashboard.lesson_progress_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $lessonRows = [];
            $dbWarnings[] = 'lesson progress';
        }

        $doneByCourse = [];
        $lessonStatusMap = [];
        $lastUpdatedByCourse = [];
        $completedLessonsTotal = 0;
        $totalStudySeconds = 0;
        foreach ($lessonRows as $lp) {
            $cc = strtoupper((string)$lp['subject_code']);
            $lc = (string)$lp['lesson_code'];
            $lessonStatusMap[$cc][$lc] = (string)$lp['status'];
            $totalStudySeconds += max(0, (int)($lp['time_spent_seconds'] ?? 0));
            if ($lp['status'] === 'completed') {
                $doneByCourse[$cc] = ($doneByCourse[$cc] ?? 0) + 1;
                $completedLessonsTotal++;
            }
            if (!isset($lastUpdatedByCourse[$cc]) || strtotime((string)$lp['updated_at']) > strtotime($lastUpdatedByCourse[$cc])) {
                $lastUpdatedByCourse[$cc] = (string)$lp['updated_at'];
            }
        }

        $enrolledCourses = [];
        foreach ($enrolledRows as $row) {
            $code = strtoupper((string)$row['code']);
            $cms = $cmsCurricula[$code] ?? null;
            $totalLessons = 0;
            $upNext = null;

            if ($cms) {
                $mods = $cms['modules'] ?? [];
                foreach ($mods as $mIdx => $m) {
                    $modNum = (int)($m['display_order'] ?: ($mIdx + 1));
                    $modLessons = $m['lessons'] ?? [];
                    foreach ($modLessons as $lIdx => $l) {
                        $totalLessons++;
                        $lCode = (string)$l['id'];
                        $st = $lessonStatusMap[$code][$lCode] ?? 'not_started';
                        if ($upNext === null && $st !== 'completed') {
                            $rawTitle = (string)($l['title'] ?? $m['title'] ?? 'Next Lesson');
                            $cleanTitle = preg_replace('/^Week\s+\d+\s*[·\-:]\s*Day\s+\d+\s*:\s*/i', '', $rawTitle) ?: $rawTitle;
                            $rawDur = trim((string)($l['duration'] ?? ''));
                            $upNext = [
                                'title'      => $cleanTitle,
                                'module_num' => $modNum,
                                'lesson_num' => $lIdx + 1,
                                'duration'   => $rawDur !== '' ? $rawDur : 'Unspecified',
                                'url'        => '/student/curriculum/module?course=' . rawurlencode($code) . '&module=' . $modNum . '&lesson=' . rawurlencode($lCode),
                            ];
                        }
                    }
                }
                if ($upNext === null && !empty($mods)) {
                    $lastMod = end($mods);
                    $lastModNum = (int)($lastMod['display_order'] ?: count($mods));
                    $upNext = [
                        'title'      => 'All Lessons Completed',
                        'module_num' => $lastModNum,
                        'lesson_num' => count($lastMod['lessons'] ?? []),
                        'duration'   => 'Completed',
                        'url'        => '/student/curriculum/module?course=' . rawurlencode($code) . '&module=' . $lastModNum,
                    ];
                }
            }

            if ($upNext === null) {
                $upNext = [
                    'title'      => (string)$row['name'],
                    'module_num' => 1,
                    'lesson_num' => 1,
                    'duration'   => ($row['credits'] ?? 3) . ' Credits',
                    'url'        => '/student/curriculum/module?course=' . rawurlencode($code) . '&module=1',
                ];
            }

            $done = $doneByCourse[$code] ?? 0;
            $pct = $totalLessons > 0 ? (int)round(($done / $totalLessons) * 100) : (int)$row['progress_pct'];
            $accessCandidates = array_filter([
                !empty($lastUpdatedByCourse[$code]) ? strtotime((string)$lastUpdatedByCourse[$code] . ' UTC') : false,
                !empty($row['last_accessed_at']) ? strtotime((string)$row['last_accessed_at'] . ' UTC') : false,
                !empty($row['enrolled_at']) ? strtotime((string)$row['enrolled_at'] . ' UTC') : false,
            ]);
            $lastAccessedTs = !empty($accessCandidates) ? max($accessCandidates) : 0;
            $lastAccessed = $lastAccessedTs > 0 ? gmdate('Y-m-d H:i:s', $lastAccessedTs) : (string)$row['enrolled_at'];
            $cmsThumb = $cms ? Validator::safeMediaUrl($cms['thumbnail_url'] ?? '') : '';

            $enrolledCourses[] = [
                'code'          => $code,
                'name'          => $cms ? (string)$cms['title'] : (string)$row['name'],
                'progress_pct'  => $pct,
                'done_lessons'  => $done,
                'total_lessons' => $totalLessons,
                'image'         => ($cmsThumb !== null && $cmsThumb !== '') ? $cmsThumb : null,
                'updated_at'    => $lastAccessed,
                'updated_ts'    => $lastAccessedTs,
                'is_cms'        => (bool)$cms,
                'up_next'       => $upNext,
            ];
        }

        // Determine the single featured Active Course for "Continue Learning":
        // pick the enrolled course with the farthest (oldest / least recent) last access date/time.
        $activeCourse = null;
        if (!empty($enrolledCourses)) {
            $candidates = $enrolledCourses;
            usort($candidates, static function (array $a, array $b): int {
                $aDone = ((int)$a['progress_pct'] >= 100) ? 1 : 0;
                $bDone = ((int)$b['progress_pct'] >= 100) ? 1 : 0;
                if ($aDone !== $bDone) {
                    return $aDone <=> $bDone;
                }
                $cmsCmp = ($b['is_cms'] ? 1 : 0) <=> ($a['is_cms'] ? 1 : 0);
                if ($cmsCmp !== 0) {
                    return $cmsCmp;
                }
                if ($a['updated_ts'] !== $b['updated_ts']) {
                    return $a['updated_ts'] <=> $b['updated_ts'];
                }
                return strcmp((string)$a['code'], (string)$b['code']);
            });
            $activeCourse = $candidates[0];
        }

        // Batch & subject-scoped live or next upcoming session
        $activeLiveClass = null;
        $nextLiveClass = null;
        try {
            $subIds = array_map(static fn(array $r): int => (int)$r['subject_id'], $enrolledRows);
            $subSql = $subIds ? '(subject_id IS NULL OR subject_id IN (' . implode(',', $subIds) . '))' : 'subject_id IS NULL';
            $scopeSql = "(class_id IS NULL OR class_id = :cid) AND {$subSql}";

            $stmtLive = $db->prepare("SELECT * FROM live_classes WHERE status = 'live' AND {$scopeSql} ORDER BY scheduled_at DESC LIMIT 1");
            $stmtLive->execute(['cid' => $classId]);
            $activeLiveClass = $stmtLive->fetch() ?: null;

            if (!$activeLiveClass) {
                $stmtNext = $db->prepare("SELECT * FROM live_classes WHERE status = 'scheduled' AND {$scopeSql} ORDER BY scheduled_at ASC LIMIT 1");
                $stmtNext->execute(['cid' => $classId]);
                $nextLiveClass = $stmtNext->fetch() ?: null;
            }
        } catch (\Throwable $e) {
            Logger::error('dashboard.live_classes_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $activeLiveClass = null;
            $nextLiveClass = null;
            $dbWarnings[] = 'live classes';
        }

        // Merged & sorted Campus Bulletins
        $notices = [];
        try {
            $stmtNotices = $db->query("
                SELECT a.*, u.full_name as author_name
                FROM announcements a
                LEFT JOIN users u ON a.author_id = u.id
                WHERE a.audience IN ('all', 'students')
                ORDER BY a.created_at DESC
                LIMIT 10
            ");
            $merged = array_merge(ContentCatalog::getPortalNotices(), $stmtNotices->fetchAll());
            usort($merged, static fn(array $a, array $b): int => strtotime((string)($b['created_at'] ?? '')) <=> strtotime((string)($a['created_at'] ?? '')));
            $notices = array_slice($merged, 0, 4);
        } catch (\Throwable $e) {
            Logger::error('dashboard.announcements_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $notices = array_slice(ContentCatalog::getPortalNotices(), 0, 4);
            $dbWarnings[] = 'announcements';
        }

        // Dynamic Recent Activity from student DB
        $recentActivity = $this->buildRecentActivity($db, $studentId, $dbWarnings);
        $dbUnavailableMsg = !empty($dbWarnings)
            ? 'Some dashboard data (' . implode(', ', array_unique($dbWarnings)) . ') could not be loaded from the student database.'
            : null;
        if ($dbUnavailableMsg !== null) {
            $response->setStatusCode(503);
        }

        View::render('student.dashboard', [
            'title'                 => 'Student Dashboard',
            'student'               => $student,
            'attendanceStats'       => $attendanceStats,
            'recentMarks'           => $recentMarks,
            'fees'                  => $fees,
            'enrolledCourses'       => $enrolledCourses,
            'activeCourse'          => $activeCourse,
            'completedLessonsTotal' => $completedLessonsTotal,
            'totalStudySeconds'     => $totalStudySeconds,
            'studyHoursDisplay'     => number_format(round($totalStudySeconds / 3600, 1), 1),
            'activeLiveClass'       => $activeLiveClass,
            'nextLiveClass'         => $nextLiveClass,
            'notices'               => $notices,
            'recentActivity'        => $recentActivity,
            'contentAvailable'      => ContentCatalog::isAvailable(),
            'dbUnavailableMsg'      => $dbUnavailableMsg,
        ], 'student');
    }

    private function buildRecentActivity(\PDO $db, int $studentId, array &$dbWarnings = []): array
    {
        $events = [];

        try {
            $stSub = $db->prepare(
                'SELECT assignment_id, assignment_title_snapshot, status, score, grade, feedback, updated_at
                 FROM assessment_submissions
                 WHERE student_id = :sid
                 ORDER BY updated_at DESC LIMIT 5'
            );
            $stSub->execute(['sid' => $studentId]);
            foreach ($stSub->fetchAll() as $r) {
                $isGraded = ($r['status'] ?? '') === 'graded';
                $label = (string)($r['assignment_title_snapshot'] ?: $r['assignment_id']);
                $events[] = [
                    'stream' => 'learning',
                    'type'   => $isGraded ? 'Faculty Evaluation' : 'Assignment Submitted',
                    'title'  => $isGraded
                        ? $label . ' graded' . ($r['score'] !== null ? " ({$r['score']} pts)" : '')
                        : 'Submitted ' . $label,
                    'meta'   => (string)($r['feedback'] ?: ($r['grade'] ? 'Grade: ' . $r['grade'] : 'Pending review')),
                    'ts'     => strtotime((string)$r['updated_at']) ?: time(),
                    'badge'  => $isGraded ? '#e8f5e9|#1e4620' : '#e0f2fe|#0369a1',
                ];
            }
        } catch (\Throwable $e) {
            Logger::error('dashboard.recent_submissions_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $dbWarnings[] = 'recent submissions';
        }

        try {
            $stLes = $db->prepare(
                "SELECT subject_code, lesson_code, updated_at
                 FROM student_lesson_progress
                 WHERE student_id = :sid AND status = 'completed'
                 ORDER BY updated_at DESC LIMIT 5"
            );
            $stLes->execute(['sid' => $studentId]);
            foreach ($stLes->fetchAll() as $r) {
                $events[] = [
                    'stream' => 'learning',
                    'type'   => 'Lesson Completed',
                    'title'  => "Completed {$r['subject_code']} · {$r['lesson_code']}",
                    'meta'   => 'Curriculum progress updated',
                    'ts'     => strtotime((string)$r['updated_at']) ?: time(),
                    'badge'  => '#eaf5ee|#1c4b32',
                ];
            }
        } catch (\Throwable $e) {
            Logger::error('dashboard.recent_lessons_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $dbWarnings[] = 'lesson history';
        }

        try {
            $stCert = $db->prepare(
                "SELECT title, cert_code, issued_on
                 FROM certificates
                 WHERE student_id = :sid AND status = 'active'
                 ORDER BY issued_on DESC LIMIT 3"
            );
            $stCert->execute(['sid' => $studentId]);
            foreach ($stCert->fetchAll() as $r) {
                $events[] = [
                    'stream' => 'credential',
                    'type'   => 'Credential Issued',
                    'title'  => (string)$r['title'],
                    'meta'   => (string)$r['cert_code'],
                    'ts'     => strtotime((string)$r['issued_on']) ?: time(),
                    'badge'  => '#fef3c7|#92400e',
                ];
            }
        } catch (\Throwable $e) {
            Logger::error('dashboard.recent_certs_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $dbWarnings[] = 'certificates';
        }

        try {
            $stMk = $db->prepare(
                'SELECT m.marks_obtained, m.max_marks, s.code, e.name AS exam_name, COALESCE(e.exam_date, CURDATE()) AS dt
                 FROM marks m
                 JOIN exams e ON e.id = m.exam_id
                 JOIN subjects s ON s.id = m.subject_id
                 WHERE m.student_id = :sid
                 ORDER BY dt DESC, m.id DESC LIMIT 3'
            );
            $stMk->execute(['sid' => $studentId]);
            foreach ($stMk->fetchAll() as $r) {
                $events[] = [
                    'stream' => 'marks',
                    'type'   => 'Exam Result',
                    'title'  => "{$r['exam_name']} · {$r['code']}",
                    'meta'   => "Score: {$r['marks_obtained']} / {$r['max_marks']}",
                    'ts'     => strtotime((string)$r['dt']) ?: time(),
                    'badge'  => '#eef2ff|#3730a3',
                ];
            }
        } catch (\Throwable $e) {
            Logger::error('dashboard.recent_marks_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $dbWarnings[] = 'recent exam results';
        }

        try {
            $stOe = $db->prepare(
                "SELECT exam_id, exam_title_snapshot, course_code_snapshot, score, total_marks, COALESCE(submitted_at, started_at) AS dt
                 FROM online_exam_attempts
                 WHERE student_id = :sid AND status IN ('submitted', 'timed_out')
                 ORDER BY dt DESC LIMIT 3"
            );
            $stOe->execute(['sid' => $studentId]);
            $oeRows = $stOe->fetchAll();
            if (!empty($oeRows)) {
                $examMap = OnlineExam::getMapByIds(array_column($oeRows, 'exam_id'));
                foreach ($oeRows as $r) {
                    $meta = $examMap[(int)$r['exam_id']] ?? [];
                    $exTitle = (string)($meta['title'] ?? $r['exam_title_snapshot'] ?? ('Online Exam #' . $r['exam_id']));
                    $exCode = (string)($meta['course_code'] ?? $r['course_code_snapshot'] ?? '');
                    $events[] = [
                        'stream' => 'learning',
                        'type'   => 'Online Exam',
                        'title'  => $exTitle . ($exCode !== '' ? " · {$exCode}" : ''),
                        'meta'   => "Score: {$r['score']} / {$r['total_marks']}",
                        'ts'     => strtotime((string)$r['dt']) ?: time(),
                        'badge'  => '#dcfce7|#15803d',
                    ];
                }
            }
        } catch (\Throwable $e) {
            Logger::error('dashboard.recent_online_exams_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $dbWarnings[] = 'online exam attempts';
        }

        usort($events, static fn(array $a, array $b): int => $b['ts'] <=> $a['ts']);
        return array_slice($events, 0, 4);
    }
}
