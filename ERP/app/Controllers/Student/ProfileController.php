<?php

namespace App\Controllers\Student;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Attendance;
use App\Models\Mark;
use App\Models\Student;
use App\Models\User;
use App\Core\Database;
use App\Services\AuditService;
use App\Services\PortalPolicyService;

class ProfileController
{
    /**
     * Display the student profile page with database-backed profile information,
     * academic credentials, metrics, achievement badges, and activity calendar.
     */
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));
        $user = User::findById((int)$student['user_id']);

        $studentDbId = (int)($student['id'] ?? 1);

        // Fetch profile attributes directly from database
        $fullName = $user['full_name'] ?? $student['name'] ?? Session::get('user_name', '');
        $email = $user['email'] ?? $student['email'] ?? '';
        $phone = $user['phone'] ?? '';
        $rollNo = $student['roll_no'] ?? '';
        $studentId = 'KE-STU-' . str_pad((string)$studentDbId, 3, '0', STR_PAD_LEFT);
        $trackEnrolled = $student['track_enrolled'] ?? '';
        $className = $student['class_name'] ?? '';
        $division = $student['division'] ?? '';
        $departmentName = $student['department_name'] ?? '';
        $academicYearLabel = trim((string)($student['academic_year_label'] ?? '')) ?: Student::getCurrentAcademicYearLabel();
        $academicYearDisplay = $academicYearLabel . ($className !== '' ? (' · ' . $className . ($division !== '' ? " (Div {$division})" : '')) : '');
        $admittedOn = $student['admitted_on'] ?? '';
        $dob = $student['dob'] ?? '';
        $guardianName = $student['guardian_name'] ?? '';
        $guardianPhone = $student['guardian_phone'] ?? '';

        $bio = $student['bio'] ?? '';
        $githubUrl = $student['github_url'] ?? '';
        $linkedinUrl = $student['linkedin_url'] ?? '';

        $db = Database::getConnection();

        // Academic & Activity stats derived from DB
        $attStats = Attendance::getStudentStats($studentDbId);
        $marks = Mark::getByStudent($studentDbId);

        $totalObt = 0.0;
        $totalMax = 0.0;
        foreach ($marks as $m) {
            $totalObt += (float)$m['marks_obtained'];
            $totalMax += (float)($m['max_marks'] ?: 100);
        }
        $avgPct = $totalMax > 0 ? ($totalObt / $totalMax) * 100 : 0.0;
        $cgpa = $totalMax > 0 ? number_format(round($avgPct / 10, 2), 2) : '0.00';

        $enrolledCount = 0;
        $completedLessons = 0;
        $totalStudySeconds = 0;
        try {
            $stmtEnr = $db->prepare("SELECT COUNT(*) FROM student_enrollments WHERE student_id = :sid AND status != 'dropped'");
            $stmtEnr->execute(['sid' => $studentDbId]);
            $enrolledCount = (int)$stmtEnr->fetchColumn();

            $stmtLes = $db->prepare("SELECT COUNT(*) FROM student_lesson_progress WHERE student_id = :sid AND status = 'completed'");
            $stmtLes->execute(['sid' => $studentDbId]);
            $completedLessons = (int)$stmtLes->fetchColumn();

            $stmtTime = $db->prepare("SELECT COALESCE(SUM(time_spent_seconds), 0) FROM student_lesson_progress WHERE student_id = :sid");
            $stmtTime->execute(['sid' => $studentDbId]);
            $totalStudySeconds = (int)$stmtTime->fetchColumn();
        } catch (\Throwable $e) {
            // Tables might not exist during isolated runs
        }

        // Real contribution history from DB (attendance, exams/marks, lesson progress, audit logs)
        $activityData = $this->generateContributionHistory($db, $studentDbId, (int)($student['user_id'] ?? $userId));

        $stats = [
            'cgpa'                => $cgpa,
            'attendance_rate'     => ($attStats['percentage'] ?? 0) . '%',
            'completed_labs'      => $completedLessons,
            'enrolled_courses'    => $enrolledCount,
            'study_hours'         => number_format(round($totalStudySeconds / 3600, 1), 1),
            'total_contributions' => $activityData['total'],
        ];

        // Dynamic academic standing & earned badges governed by CMS achievement policies
        $policies = PortalPolicyService::getAchievementPolicies();
        $badges = [];

        $attPol = $policies['consistent_scholar'] ?? [];
        $minAtt = (float)($attPol['min_attendance_pct'] ?? 75);
        if (!empty($attPol['enabled']) && (float)($attStats['percentage'] ?? 0) >= $minAtt) {
            $badges[] = [
                'id'          => 'attendance_regular',
                'title'       => (string)($attPol['title'] ?? 'Consistent Scholar'),
                'category'    => (string)($attPol['category'] ?? 'Attendance'),
                'description' => 'Maintained ' . ($attStats['percentage'] ?? 0) . '% verified class attendance (threshold: ' . rtrim(rtrim(number_format($minAtt, 1), '0'), '.') . '%).',
                'icon'        => (string)($attPol['icon'] ?? 'shield'),
                'earned_date' => date('M Y'),
                'badge_color' => (string)($attPol['badge_color'] ?? '#1c4b32'),
                'badge_bg'    => (string)($attPol['badge_bg'] ?? '#d7e8db'),
                'status'      => (string)($attPol['status'] ?? 'Verified Record'),
            ];
        }

        $honorPol = $policies['honor_roll'] ?? [];
        $minAvg = (float)($honorPol['min_avg_pct'] ?? 85);
        if (!empty($honorPol['enabled']) && $avgPct >= $minAvg && count($marks) > 0) {
            $badges[] = [
                'id'          => 'honor_roll',
                'title'       => (string)($honorPol['title'] ?? "Dean's Honor Roll"),
                'category'    => (string)($honorPol['category'] ?? 'Academic Excellence'),
                'description' => 'Achieved ' . number_format($avgPct, 1) . '% overall examination average (threshold: ' . rtrim(rtrim(number_format($minAvg, 1), '0'), '.') . '%).',
                'icon'        => (string)($honorPol['icon'] ?? 'trophy'),
                'earned_date' => date('M Y'),
                'badge_color' => (string)($honorPol['badge_color'] ?? '#744210'),
                'badge_bg'    => (string)($honorPol['badge_bg'] ?? '#fef3c7'),
                'status'      => (string)($honorPol['status'] ?? 'Academic Award'),
            ];
        }

        $trackPol = $policies['track_specialist'] ?? [];
        $minEnr = (int)($trackPol['min_enrolled_courses'] ?? 1);
        if (!empty($trackPol['enabled']) && $enrolledCount >= $minEnr) {
            $badges[] = [
                'id'          => 'curriculum_explorer',
                'title'       => (string)($trackPol['title'] ?? 'Track Specialist'),
                'category'    => $trackEnrolled,
                'description' => "Actively enrolled in {$enrolledCount} technical curriculum course(s).",
                'icon'        => (string)($trackPol['icon'] ?? 'key'),
                'earned_date' => !empty($admittedOn) ? date('M Y', strtotime($admittedOn)) : date('M Y'),
                'badge_color' => (string)($trackPol['badge_color'] ?? '#2d6a4f'),
                'badge_bg'    => (string)($trackPol['badge_bg'] ?? '#e2ece4'),
                'status'      => (string)($trackPol['status'] ?? 'Active Enrollment'),
            ];
        }

        $distPol = $policies['subject_distinction'] ?? [];
        $minDistPct = (float)($distPol['min_score_pct'] ?? 90);
        if (!empty($distPol['enabled'])) {
            foreach ($marks as $mk) {
                $mkMax = (float)($mk['max_marks'] ?: 100);
                $mkPct = $mkMax > 0 ? (((float)$mk['marks_obtained'] / $mkMax) * 100.0) : 0.0;
                if ($mkPct >= $minDistPct) {
                    $badges[] = [
                        'id'          => 'distinction_' . (int)$mk['id'],
                        'title'       => ($mk['subject_name'] ?? 'Subject') . ' Distinction',
                        'category'    => $mk['subject_code'] ?? 'Assessment',
                        'description' => 'Scored ' . number_format($mkPct, 1) . '% (' . (float)$mk['marks_obtained'] . '/' . $mkMax . ') in ' . ($mk['exam_name'] ?? 'Exam') . '.',
                        'icon'        => (string)($distPol['icon'] ?? 'target'),
                        'earned_date' => !empty($mk['exam_date']) ? date('M d, Y', strtotime($mk['exam_date'])) : date('M Y'),
                        'badge_color' => (string)($distPol['badge_color'] ?? '#1b4332'),
                        'badge_bg'    => (string)($distPol['badge_bg'] ?? '#d8f3dc'),
                        'status'      => (string)($distPol['status'] ?? 'Verified Score'),
                    ];
                }
            }
        }

        View::render('student.profile', [
            'title' => 'Student Profile',
            'headerTitle' => 'Student Profile',
            'headerSubtitle' => 'View and manage your academic profile, bio, social links, and learning history',
            'backUrl' => '/student/dashboard',
            'fullName' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'studentId' => $studentId,
            'trackEnrolled' => $trackEnrolled,
            'rollNo' => $rollNo,
            'className' => $className,
            'division' => $division,
            'departmentName' => $departmentName,
            'academicYearDisplay' => $academicYearDisplay,
            'admittedOn' => $admittedOn,
            'dob' => $dob,
            'guardianName' => $guardianName,
            'guardianPhone' => $guardianPhone,
            'bio' => $bio,
            'githubUrl' => $githubUrl,
            'linkedinUrl' => $linkedinUrl,
            'stats' => $stats,
            'badges' => $badges,
            'activityData' => $activityData,
            'error' => Session::getFlash('error'),
        ], 'student');
    }

    /**
     * Handle Profile Updates (Name, Email, Phone in users + Bio, Links, Guardian, DOB, Track in students)
     */
    public function update(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            Session::flash('error', 'Security token expired. Please try updating again.');
            $response->redirect('/student/profile');
            return;
        }

        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));

        $fullName = trim((string)$request->input('full_name', ''));
        $email = trim((string)$request->input('email', ''));
        $phone = trim((string)$request->input('phone', ''));
        $trackEnrolled = trim((string)$request->input('track_enrolled', ''));
        $dob = trim((string)$request->input('dob', ''));
        $guardianName = trim((string)$request->input('guardian_name', ''));
        $guardianPhone = trim((string)$request->input('guardian_phone', ''));
        $bio = trim((string)$request->input('bio', ''));
        $githubUrl = trim((string)$request->input('github_url', ''));
        $linkedinUrl = trim((string)$request->input('linkedin_url', ''));

        // Update users table
        $userFields = [];
        if ($fullName !== '') {
            $userFields['full_name'] = mb_substr($fullName, 0, 120);
            Session::set('user_name', $userFields['full_name']);
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $normEmail = mb_strtolower($email);
            $db = Database::getConnection();
            $chkEmail = $db->prepare('SELECT id FROM users WHERE email = :email AND id != :uid LIMIT 1');
            $chkEmail->execute(['email' => $normEmail, 'uid' => $userId]);
            if ($chkEmail->fetch()) {
                Session::flash('error', 'That email address is already associated with another account.');
                $response->redirect('/student/profile');
                return;
            }
            $userFields['email'] = $normEmail;
            Session::set('user_email', $normEmail);
        }
        $userFields['phone'] = $phone !== '' ? mb_substr($phone, 0, 20) : null;

        if (!empty($userFields)) {
            User::update($userId, $userFields);
        }

        // Update students table
        if ($student) {
            $safeGithub = \App\Core\Validator::safeHttpUrl($githubUrl);
            $safeLinkedin = \App\Core\Validator::safeHttpUrl($linkedinUrl);
            if (($githubUrl !== '' && $safeGithub === null) || ($linkedinUrl !== '' && $safeLinkedin === null)) {
                Session::flash('error', 'Portfolio links must be valid http:// or https:// URLs.');
                $response->redirect('/student/profile');
                return;
            }

            $studentFields = [
                'bio' => $bio !== '' ? $bio : null,
                'github_url' => $githubUrl === '' ? null : $safeGithub,
                'linkedin_url' => $linkedinUrl === '' ? null : $safeLinkedin,
                'track_enrolled' => $trackEnrolled !== '' ? mb_substr($trackEnrolled, 0, 100) : ($student['track_enrolled'] ?? null),
                'guardian_name' => $guardianName !== '' ? mb_substr($guardianName, 0, 120) : null,
                'guardian_phone' => $guardianPhone !== '' ? mb_substr($guardianPhone, 0, 20) : null,
            ];
            if ($dob !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
                $studentFields['dob'] = $dob;
            } elseif ($dob === '') {
                $studentFields['dob'] = null;
            }

            Student::updateProfile((int)$student['id'], $studentFields);
            AuditService::log($userId, 'profile.updated', 'student', (int)$student['id']);
        }

        $response->redirect('/student/profile?updated=1');
    }

    /**
     * Build 52-week contribution activity calendar strictly from real database records.
     */
    private function generateContributionHistory(Database|\PDO $db, int $studentId, int $userId): array
    {
        $countsByDate = [];

        // 1. Attendance dates
        try {
            $stAtt = $db->prepare("SELECT date, COUNT(*) as cnt FROM attendance WHERE student_id = :sid AND status IN ('present','late') GROUP BY date");
            $stAtt->execute(['sid' => $studentId]);
            foreach ($stAtt->fetchAll() as $r) {
                $countsByDate[$r['date']] = ($countsByDate[$r['date']] ?? 0) + (int)$r['cnt'];
            }
        } catch (\Throwable $e) {}

        // 2. Lesson progress updates
        try {
            $stLes = $db->prepare("SELECT DATE(updated_at) as d, COUNT(*) as cnt FROM student_lesson_progress WHERE student_id = :sid GROUP BY DATE(updated_at)");
            $stLes->execute(['sid' => $studentId]);
            foreach ($stLes->fetchAll() as $r) {
                $countsByDate[$r['d']] = ($countsByDate[$r['d']] ?? 0) + (int)$r['cnt'];
            }
        } catch (\Throwable $e) {}

        // 3. Exam submissions
        try {
            $stEx = $db->prepare("SELECT e.exam_date as d, COUNT(*) as cnt FROM marks m JOIN exams e ON m.exam_id = e.id WHERE m.student_id = :sid AND e.exam_date IS NOT NULL GROUP BY e.exam_date");
            $stEx->execute(['sid' => $studentId]);
            foreach ($stEx->fetchAll() as $r) {
                $countsByDate[$r['d']] = ($countsByDate[$r['d']] ?? 0) + (int)$r['cnt'];
            }
        } catch (\Throwable $e) {}

        // 4. Audit activity dates
        try {
            $stAud = $db->prepare("SELECT DATE(created_at) as d, COUNT(*) as cnt FROM audit_logs WHERE user_id = :uid GROUP BY DATE(created_at)");
            $stAud->execute(['uid' => $userId]);
            foreach ($stAud->fetchAll() as $r) {
                $countsByDate[$r['d']] = ($countsByDate[$r['d']] ?? 0) + (int)$r['cnt'];
            }
        } catch (\Throwable $e) {}

        $weeks = [];
        $today = new \DateTime('today');
        $startDate = (clone $today)->modify('-51 weeks')->modify('monday this week');
        if ($startDate > $today) {
            $startDate->modify('-1 week');
        }
        $currentDate = clone $startDate;

        $totalContributions = 0;
        $monthLabels = [];
        $lastMonth = '';

        for ($w = 0; $w < 52; $w++) {
            $weekDays = [];
            $weekMonth = $currentDate->format('M');

            if ($weekMonth !== $lastMonth) {
                $monthLabels[$w] = $weekMonth;
                $lastMonth = $weekMonth;
            }

            for ($d = 0; $d < 7; $d++) {
                $dateStr = $currentDate->format('Y-m-d');
                $displayDate = $currentDate->format('M j, Y');
                $count = (int)($countsByDate[$dateStr] ?? 0);

                if ($count >= 5) $level = 4;
                elseif ($count >= 3) $level = 3;
                elseif ($count >= 2) $level = 2;
                elseif ($count >= 1) $level = 1;
                else $level = 0;

                $totalContributions += $count;

                $weekDays[] = [
                    'date' => $dateStr,
                    'display_date' => $displayDate,
                    'count' => $count,
                    'level' => $level,
                ];

                $currentDate->modify('+1 day');
            }

            $weeks[] = $weekDays;
        }

        // Collect all years dynamically from DB records + calendar span + current year
        $yearSet = [(string)date('Y') => true];
        foreach (array_keys($countsByDate) as $dKey) {
            if (preg_match('/^(\d{4})-/', (string)$dKey, $ym)) {
                $yearSet[$ym[1]] = true;
            }
        }
        foreach ($weeks as $wk) {
            foreach ($wk as $day) {
                $yearSet[substr((string)$day['date'], 0, 4)] = true;
            }
        }
        $years = array_keys($yearSet);
        rsort($years, SORT_STRING);

        return [
            'weeks'        => $weeks,
            'months'       => $monthLabels,
            'total'        => $totalContributions,
            'years'        => $years,
            'default_year' => (string)date('Y'),
        ];
    }
}
