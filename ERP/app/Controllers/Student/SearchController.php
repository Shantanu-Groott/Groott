<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\ContentCatalog;
use App\Models\OnlineExam;
use App\Models\Student;
use App\Services\Logger;

class SearchController
{
    /**
     * Global authenticated student portal search (`GET /student/search?q=...`).
     * Searches portal sections, subsections, features, CMS catalog items, and the student's own records.
     */
    public function query(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response, true);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $classId   = (int)($student['class_id'] ?? 0);

        $rawQuery = trim((string)$request->input('q', ''));
        $q = mb_substr($rawQuery, 0, 100);
        $qLower = mb_strtolower($q);

        // 1. Always search portal sections, subsections & features
        $sections = self::searchDirectory($qLower);

        if ($q === '') {
            $response->json([
                'success' => true,
                'query'   => '',
                'results' => array_slice($sections, 0, 12),
                'counts'  => ['total' => count($sections)],
            ]);
            return;
        }

        $records = [];
        $enrolledCodes = [];
        $enrolledSubIds = [];
        $dbError = false;

        try {
            $db = Database::getConnection();

            $enrStmt = $db->prepare("
                SELECT s.id, s.code
                FROM student_enrollments se
                JOIN subjects s ON s.id = se.subject_id
                WHERE se.student_id = :sid AND se.status != 'dropped'
            ");
            $enrStmt->execute(['sid' => $studentId]);
            foreach ($enrStmt->fetchAll() as $er) {
                $enrolledCodes[strtoupper(trim((string)$er['code']))] = true;
                $enrolledSubIds[] = (int)$er['id'];
            }

            $like = '%' . $q . '%';

            // Student Announcements
            $annStmt = $db->prepare("
                SELECT id, title, category, created_at
                FROM announcements
                WHERE audience IN ('all', 'students')
                  AND (title LIKE :s1 OR body LIKE :s2 OR category LIKE :s3)
                ORDER BY created_at DESC
                LIMIT 4
            ");
            $annStmt->execute(['s1' => $like, 's2' => $like, 's3' => $like]);
            foreach ($annStmt->fetchAll() as $a) {
                $catSlug = strtolower(trim((string)($a['category'] ?? 'academic')));
                $records[] = [
                    'group'    => 'Notices',
                    'title'    => (string)$a['title'],
                    'subtitle' => ($a['category'] ?: 'Academic') . ' Announcement',
                    'url'      => '/student/notices',
                    'badge'    => (string)($a['category'] ?: 'Notice'),
                    'score'    => str_starts_with(mb_strtolower((string)$a['title']), $qLower) ? 85 : 65,
                ];
            }

            // Student Certificates
            $certStmt = $db->prepare("
                SELECT title, cert_code, category
                FROM certificates
                WHERE student_id = :sid AND status = 'active'
                  AND (title LIKE :s1 OR cert_code LIKE :s2 OR description LIKE :s3)
                ORDER BY issued_on DESC
                LIMIT 4
            ");
            $certStmt->execute(['sid' => $studentId, 's1' => $like, 's2' => $like, 's3' => $like]);
            foreach ($certStmt->fetchAll() as $c) {
                $records[] = [
                    'group'    => 'Certificates',
                    'title'    => (string)$c['title'],
                    'subtitle' => 'Code: ' . (string)$c['cert_code'],
                    'url'      => '/student/certificate',
                    'badge'    => 'Certificate',
                    'score'    => 78,
                ];
            }

            // Student Fees
            $feeStmt = $db->prepare("
                SELECT title, amount, status
                FROM fees
                WHERE student_id = :sid AND (title LIKE :s1 OR status LIKE :s2)
                ORDER BY due_date ASC
                LIMIT 4
            ");
            $feeStmt->execute(['sid' => $studentId, 's1' => $like, 's2' => $like]);
            foreach ($feeStmt->fetchAll() as $f) {
                $records[] = [
                    'group'    => 'Fees',
                    'title'    => (string)$f['title'],
                    'subtitle' => '₹' . number_format((float)$f['amount'], 2) . ' · ' . ucfirst((string)$f['status']),
                    'url'      => '/student/fees',
                    'badge'    => 'Fee',
                    'score'    => 72,
                ];
            }

            // Student Exam Marks
            $mkStmt = $db->prepare("
                SELECT e.name AS exam_name, s.name AS subject_name, s.code AS subject_code, m.marks_obtained, m.max_marks
                FROM marks m
                JOIN exams e ON e.id = m.exam_id
                JOIN subjects s ON s.id = m.subject_id
                WHERE m.student_id = :sid
                  AND (e.name LIKE :s1 OR s.name LIKE :s2 OR s.code LIKE :s3)
                ORDER BY e.exam_date DESC
                LIMIT 4
            ");
            $mkStmt->execute(['sid' => $studentId, 's1' => $like, 's2' => $like, 's3' => $like]);
            foreach ($mkStmt->fetchAll() as $m) {
                $records[] = [
                    'group'    => 'Results',
                    'title'    => (string)$m['subject_name'] . ' (' . (string)$m['subject_code'] . ')',
                    'subtitle' => (string)$m['exam_name'] . ' · ' . (float)$m['marks_obtained'] . '/' . (float)$m['max_marks'],
                    'url'      => '/student/results',
                    'badge'    => 'Grade',
                    'score'    => 74,
                ];
            }

            // Live Classes
            $subSql = $enrolledSubIds
                ? '(lc.subject_id IS NULL OR lc.subject_id IN (' . implode(',', $enrolledSubIds) . '))'
                : 'lc.subject_id IS NULL';
            $lcStmt = $db->prepare("
                SELECT lc.title, lc.room_code, lc.status
                FROM live_classes lc
                WHERE (lc.class_id IS NULL OR lc.class_id = :cid) AND {$subSql}
                  AND (lc.title LIKE :s1 OR lc.room_code LIKE :s2 OR lc.presenter_name LIKE :s3)
                ORDER BY lc.scheduled_at DESC
                LIMIT 3
            ");
            $lcStmt->execute(['cid' => $classId, 's1' => $like, 's2' => $like, 's3' => $like]);
            foreach ($lcStmt->fetchAll() as $lc) {
                $records[] = [
                    'group'    => 'Live Lab',
                    'title'    => (string)$lc['title'],
                    'subtitle' => 'Room ' . (string)$lc['room_code'] . ' · ' . ucfirst((string)$lc['status']),
                    'url'      => '/student/live-class',
                    'badge'    => 'Live Lab',
                    'score'    => 75,
                ];
            }
        } catch (\Throwable $e) {
            Logger::error('search.student_db_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $dbError = true;
        }

        // 2. Content DB Records (Courses, Modules, Lessons, Assignments, Exams, Openings, Projects, CMS Notices)
        $curricula = ContentCatalog::getCurriculaByCode();
        $lessonMatches = 0;
        foreach ($curricula as $code => $cur) {
            $curTitle = (string)($cur['title'] ?? $code);
            $curDesc  = (string)($cur['description'] ?? '');
            $isEnrolled = isset($enrolledCodes[$code]);

            if (str_contains(mb_strtolower($curTitle . ' ' . $code . ' ' . $curDesc), $qLower)) {
                $records[] = [
                    'group'    => 'Courses',
                    'title'    => "{$curTitle} ({$code})",
                    'subtitle' => $isEnrolled ? 'Enrolled Track · Open Modules' : 'Curriculum Track Overview',
                    'url'      => '/student/curriculum?course=' . rawurlencode($code),
                    'badge'    => 'Course',
                    'score'    => str_contains(mb_strtolower($curTitle . ' ' . $code), $qLower) ? 92 : 70,
                ];
            }

            foreach (($cur['modules'] ?? []) as $mIdx => $mod) {
                $modNum = (int)($mod['display_order'] ?: ($mIdx + 1));
                $modTitle = (string)($mod['title'] ?? '');
                if (str_contains(mb_strtolower($modTitle), $qLower)) {
                    $records[] = [
                        'group'    => 'Modules',
                        'title'    => $modTitle,
                        'subtitle' => "{$curTitle} ({$code}) · Module {$modNum}",
                        'url'      => $isEnrolled
                            ? '/student/curriculum/module?course=' . rawurlencode($code) . '&module=' . $modNum
                            : '/student/curriculum?course=' . rawurlencode($code),
                        'badge'    => 'Module',
                        'score'    => 80,
                    ];
                }

                if ($lessonMatches < 6) {
                    foreach (($mod['lessons'] ?? []) as $l) {
                        $lTitle = (string)($l['title'] ?? '');
                        $lCode  = (string)($l['id'] ?? '');
                        if (str_contains(mb_strtolower($lTitle . ' ' . $lCode), $qLower)) {
                            $records[] = [
                                'group'    => 'Lessons',
                                'title'    => $lTitle,
                                'subtitle' => "{$code} · Module {$modNum}" . (!empty($l['duration']) ? ' · ' . $l['duration'] : ''),
                                'url'      => $isEnrolled
                                    ? '/student/curriculum/module?course=' . rawurlencode($code) . '&module=' . $modNum . '&lesson=' . rawurlencode($lCode)
                                    : '/student/curriculum?course=' . rawurlencode($code),
                                'badge'    => 'Lesson',
                                'score'    => 76,
                            ];
                            $lessonMatches++;
                            if ($lessonMatches >= 6) {
                                break;
                            }
                        }
                    }
                }
            }

            if ($isEnrolled) {
                foreach (($cur['assignments'] ?? []) as $a) {
                    $aTitle = (string)($a['title'] ?? '');
                    if (str_contains(mb_strtolower($aTitle . ' ' . ($a['module_title'] ?? '')), $qLower)) {
                        $records[] = [
                            'group'    => 'Assignments',
                            'title'    => $aTitle,
                            'subtitle' => "{$curTitle} · Max {$a['max_score']} pts",
                            'url'      => '/student/assignments',
                            'badge'    => 'Assignment',
                            'score'    => 79,
                        ];
                    }
                }
            }
        }

        // Online Exams matching query
        try {
            foreach (OnlineExam::getForStudent($studentId) as $ex) {
                $exTitle = (string)($ex['title'] ?? '');
                $exCode  = (string)($ex['code'] ?? '');
                $exSub   = (string)($ex['subject_name'] ?? $ex['course_code'] ?? '');
                if (str_contains(mb_strtolower($exTitle . ' ' . $exCode . ' ' . $exSub), $qLower)) {
                    $records[] = [
                        'group'    => 'Online Exams',
                        'title'    => $exTitle,
                        'subtitle' => "{$exSub} · {$ex['duration_minutes']} mins · {$ex['total_marks']} marks",
                        'url'      => '/student/online-exams/view?id=' . (int)$ex['id'],
                        'badge'    => 'Online Exam',
                        'score'    => 82,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Logger::error('search.online_exams_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
        }

        // Career Openings
        foreach (array_slice(ContentCatalog::getCareerOpenings($q), 0, 4) as $op) {
            $records[] = [
                'group'    => 'Openings',
                'title'    => (string)$op['title'],
                'subtitle' => (string)$op['company_name'] . (!empty($op['location']) ? ' · ' . $op['location'] : ''),
                'url'      => '/student/openings?q=' . rawurlencode($q),
                'badge'    => 'Opening',
                'score'    => 77,
            ];
        }

        // Company Projects
        foreach (array_slice(ContentCatalog::getCompanyProjects($q), 0, 4) as $pr) {
            $records[] = [
                'group'    => 'Projects',
                'title'    => (string)$pr['title'],
                'subtitle' => (string)$pr['company_name'] . (!empty($pr['project_type']) ? ' · ' . $pr['project_type'] : ''),
                'url'      => '/student/projects?q=' . rawurlencode($q),
                'badge'    => 'Project',
                'score'    => 77,
            ];
        }

        // Portal Notices (Content DB)
        foreach (ContentCatalog::getPortalNotices() as $pn) {
            if (str_contains(mb_strtolower(($pn['title'] ?? '') . ' ' . ($pn['body'] ?? '') . ' ' . ($pn['category_override'] ?? '')), $qLower)) {
                $records[] = [
                    'group'    => 'Notices',
                    'title'    => (string)$pn['title'],
                    'subtitle' => ($pn['category_override'] ?: 'Notice') . ' · ' . ($pn['author_name'] ?? 'Administration'),
                    'url'      => '/student/notices',
                    'badge'    => (string)($pn['category_override'] ?: 'Notice'),
                    'score'    => 73,
                ];
            }
        }

        $combined = array_merge($sections, $records);
        usort($combined, static fn (array $a, array $b): int => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));

        // Deduplicate by URL + title
        $seen = [];
        $unique = [];
        foreach ($combined as $item) {
            $key = $item['url'] . '|' . $item['title'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            unset($item['score']);
            $unique[] = $item;
            if (count($unique) >= 20) {
                break;
            }
        }

        $response->json([
            'success'  => true,
            'query'    => $q,
            'degraded' => $dbError || !ContentCatalog::isAvailable() || !OnlineExam::isContentAvailable(),
            'results'  => $unique,
            'counts'   => ['total' => count($unique)],
        ]);
    }

    /**
     * Complete searchable index of all Student Portal sections, subsections & features.
     */
    private static function searchDirectory(string $qLower): array
    {
        $entries = [
            ['group' => 'Section', 'title' => 'Dashboard', 'subtitle' => 'Overview, quick stats, study time & bulletins', 'url' => '/student/dashboard', 'badge' => 'Section', 'keywords' => 'home overview stats continue learning bulletins recent activity study time'],
            ['group' => 'Subsection', 'title' => 'Continue Learning', 'subtitle' => 'Dashboard · Resume active course module', 'url' => '/student/dashboard', 'badge' => 'Dashboard', 'keywords' => 'resume active course progress'],
            ['group' => 'Section', 'title' => 'Curriculum & Courses', 'subtitle' => 'Explore tracks, progress, modules & study labs', 'url' => '/student/curriculum', 'badge' => 'Section', 'keywords' => 'courses syllabus tracks study lab modules lessons resources'],
            ['group' => 'Subsection', 'title' => 'New Study Lab', 'subtitle' => 'Curriculum · Launch interactive module workspace', 'url' => '/student/curriculum', 'badge' => 'Curriculum', 'keywords' => 'lab workspace notes exercise study guide'],
            ['group' => 'Section', 'title' => 'Attendance Log', 'subtitle' => 'Daily attendance %, heatmap & session archive', 'url' => '/student/attendance', 'badge' => 'Section', 'keywords' => 'present absent late excused calendar heatmap sessions'],
            ['group' => 'Subsection', 'title' => 'Attendance: Absent Records', 'subtitle' => 'Attendance Log · Filter missed sessions', 'url' => '/student/attendance?filter=absent', 'badge' => 'Attendance', 'keywords' => 'absent missed leave'],
            ['group' => 'Subsection', 'title' => 'Attendance: Late & Excused', 'subtitle' => 'Attendance Log · Late & excused session records', 'url' => '/student/attendance?filter=late', 'badge' => 'Attendance', 'keywords' => 'late excused'],
            ['group' => 'Section', 'title' => 'Exam Grades & Results', 'subtitle' => 'Overall average, performance trend & cohort rank', 'url' => '/student/results', 'badge' => 'Section', 'keywords' => 'marks scores cgpa grades transcripts rank trend report'],
            ['group' => 'Section', 'title' => 'Assignments & Submissions', 'subtitle' => 'Pending coursework, uploads & faculty feedback', 'url' => '/student/assignments', 'badge' => 'Section', 'keywords' => 'homework upload submit github deadline grade'],
            ['group' => 'Section', 'title' => 'Online Exams', 'subtitle' => 'Timed MCQ tests, exam rules & evaluation history', 'url' => '/student/online-exams', 'badge' => 'Section', 'keywords' => 'mcq quiz test timed examination assessment start'],
            ['group' => 'Section', 'title' => 'Fees & Payments', 'subtitle' => 'Tuition invoices, balance & verified receipts', 'url' => '/student/fees', 'badge' => 'Section', 'keywords' => 'tuition billing pay invoice transaction receipt payment balance'],
            ['group' => 'Section', 'title' => 'Notices & Circulars', 'subtitle' => 'Campus bulletins, exams, events & system alerts', 'url' => '/student/notices', 'badge' => 'Section', 'keywords' => 'announcements circulars bulletins updates alerts'],
            ['group' => 'Subsection', 'title' => 'Urgent Notices', 'subtitle' => 'Notices · High-priority campus alerts', 'url' => '/student/notices?filter=urgent', 'badge' => 'Notices', 'keywords' => 'urgent critical deadline notice'],
            ['group' => 'Subsection', 'title' => 'Examination Notices', 'subtitle' => 'Notices · Exam timetables & assessment alerts', 'url' => '/student/notices?filter=exam', 'badge' => 'Notices', 'keywords' => 'exam hall ticket timetable notice'],
            ['group' => 'Subsection', 'title' => 'System Maintenance Notices', 'subtitle' => 'Notices · Sandbox & platform maintenance updates', 'url' => '/student/notices?filter=system', 'badge' => 'Notices', 'keywords' => 'system maintenance downtime sandbox'],
            ['group' => 'Section', 'title' => 'Certificates & Credentials', 'subtitle' => 'Download verified PDF certificates & QR links', 'url' => '/student/certificate', 'badge' => 'Section', 'keywords' => 'pdf qr verify credential diploma award'],
            ['group' => 'Subsection', 'title' => 'Verify Certificate Registry', 'subtitle' => 'Public credential lookup by code', 'url' => '/verify-certificate', 'badge' => 'Verification', 'keywords' => 'verify qr certificate authenticity revoke check'],
            ['group' => 'Section', 'title' => 'Career Openings', 'subtitle' => 'Internships, full-time roles & job applications', 'url' => '/student/openings', 'badge' => 'Section', 'keywords' => 'jobs internships careers placement volunteer apply resume'],
            ['group' => 'Section', 'title' => 'Industry Projects', 'subtitle' => 'Current & past capstone projects', 'url' => '/student/projects', 'badge' => 'Section', 'keywords' => 'capstone team collaboration repo sponsor'],
            ['group' => 'Section', 'title' => 'Live Lab & Live Classes', 'subtitle' => 'Active live rooms, upcoming schedule & recordings', 'url' => '/student/live-class', 'badge' => 'Section', 'keywords' => 'live video webinar room code lecture'],
            ['group' => 'Section', 'title' => 'Student Profile & Settings', 'subtitle' => 'Personal info, bio, GitHub/LinkedIn, streams & badges', 'url' => '/student/profile', 'badge' => 'Section', 'keywords' => 'profile settings bio github linkedin roll number guardian badges'],
            ['group' => 'Subsection', 'title' => 'Learning Activity & Badges', 'subtitle' => 'Student Profile · Activity streams & achievement badges', 'url' => '/student/profile', 'badge' => 'Profile', 'keywords' => 'activity stream heatmap achievements honor roll scholar'],
            ['group' => 'Subsection', 'title' => 'Change Account Password', 'subtitle' => 'Security · Update your portal sign-in password', 'url' => '/change-password', 'badge' => 'Settings', 'keywords' => 'password security reset credentials login'],
        ];

        $out = [];
        foreach ($entries as $idx => $e) {
            if ($qLower === '') {
                $e['score'] = 100 - $idx;
                unset($e['keywords']);
                $out[] = $e;
                continue;
            }
            $tLower = mb_strtolower($e['title']);
            $sLower = mb_strtolower($e['subtitle']);
            $kLower = mb_strtolower($e['keywords']);

            $score = 0;
            if ($tLower === $qLower) {
                $score = 120;
            } elseif (str_starts_with($tLower, $qLower)) {
                $score = 105;
            } elseif (str_contains($tLower, $qLower)) {
                $score = 95;
            } elseif (str_contains($sLower, $qLower)) {
                $score = 84;
            } elseif (str_contains($kLower, $qLower)) {
                $score = 78;
            }

            if ($score > 0) {
                $e['score'] = $score;
                unset($e['keywords']);
                $out[] = $e;
            }
        }
        return $out;
    }
}
