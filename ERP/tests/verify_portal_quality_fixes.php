#!/usr/bin/env php
<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/app/Core/Env.php';
\App\Core\Env::load(ROOT_PATH . '/.env');
putenv('DB_TARGET=local');
$_ENV['DB_TARGET'] = 'local';
$_SERVER['DB_TARGET'] = 'local';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    $baseDir = ROOT_PATH . '/app/';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }
    $file = $baseDir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Core\Database;
use App\Core\Validator;
use App\Models\ContentCatalog;
use App\Models\Mark;
use App\Services\CertificatePdfService;
use App\Services\PortalPolicyService;

$passed = 0;
$failed = 0;
function ok(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        fwrite(STDOUT, "  [PASS] {$label}\n");
    } else {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$label}\n");
    }
}

$studentDb = Database::student();
$contentDb = Database::content();

// Snapshot settings we'll temporarily customize and restore on shutdown
$origPolicies = $contentDb->query("SELECT setting_value FROM portal_settings WHERE setting_key = 'achievement_policies'")->fetchColumn();
$origGrading  = $contentDb->query("SELECT setting_value FROM portal_settings WHERE setting_key = 'grading_scheme'")->fetchColumn();

$suffix = bin2hex(random_bytes(4));
$tempEmail = "quality_{$suffix}@test.local";
$tempEmail2 = "quality2_{$suffix}@test.local";
$tempRoll = 'QUAL-' . strtoupper($suffix);
$tempRoll2 = 'QUAL2-' . strtoupper($suffix);
$tempUserIds = [];
$tempStudentIds = [];
$tempSubjectIds = [];
$tempExamId = 0;
$tempNoticeId = 0;
$tempOpeningId = 0;
$tempProjectId = 0;
$tempCertId = 0;
$tempCurId = 'cur-qual-' . $suffix;
$tempModId = 'mod-qual-' . $suffix;
$tempLesId = 'les-qual-' . $suffix;
$tempCourseCode = 'QAL901';
$serverProc = null;

register_shutdown_function(static function () use (
    $studentDb,
    $contentDb,
    $origPolicies,
    $origGrading,
    &$tempUserIds,
    &$tempStudentIds,
    &$tempSubjectIds,
    &$tempExamId,
    &$tempNoticeId,
    &$tempOpeningId,
    &$tempProjectId,
    &$tempCertId,
    $tempCurId,
    $tempModId,
    $tempLesId,
    &$serverProc
): void {
    if (is_resource($serverProc)) {
        @proc_terminate($serverProc);
        @proc_close($serverProc);
    }
    try {
        if ($origPolicies !== false) {
            $contentDb->prepare("UPDATE portal_settings SET setting_value = :v WHERE setting_key = 'achievement_policies'")->execute(['v' => $origPolicies]);
        }
        if ($origGrading !== false) {
            $contentDb->prepare("UPDATE portal_settings SET setting_value = :v WHERE setting_key = 'grading_scheme'")->execute(['v' => $origGrading]);
        }
        if ($tempNoticeId > 0) {
            $contentDb->prepare('DELETE FROM portal_notices WHERE id = :id')->execute(['id' => $tempNoticeId]);
        }
        if ($tempOpeningId > 0) {
            $contentDb->prepare('DELETE FROM career_openings WHERE id = :id')->execute(['id' => $tempOpeningId]);
        }
        if ($tempProjectId > 0) {
            $contentDb->prepare('DELETE FROM company_projects WHERE id = :id')->execute(['id' => $tempProjectId]);
        }
        $contentDb->prepare('DELETE FROM curriculum_lessons WHERE id = :id')->execute(['id' => $tempLesId]);
        $contentDb->prepare('DELETE FROM curriculum_modules WHERE id = :id')->execute(['id' => $tempModId]);
        $contentDb->prepare('DELETE FROM curricula WHERE id = :id')->execute(['id' => $tempCurId]);
        ContentCatalog::clearCache();

        if ($tempCertId > 0) {
            $studentDb->prepare('DELETE FROM certificates WHERE id = :id')->execute(['id' => $tempCertId]);
        }
        if ($tempExamId > 0) {
            $studentDb->prepare('DELETE FROM marks WHERE exam_id = :eid')->execute(['eid' => $tempExamId]);
            $studentDb->prepare('DELETE FROM exams WHERE id = :eid')->execute(['eid' => $tempExamId]);
        }
        foreach ($tempStudentIds as $sid) {
            $studentDb->prepare('DELETE FROM student_lesson_progress WHERE student_id = :sid')->execute(['sid' => $sid]);
            $studentDb->prepare('DELETE FROM student_enrollments WHERE student_id = :sid')->execute(['sid' => $sid]);
            $studentDb->prepare('DELETE FROM fee_payments WHERE fee_id IN (SELECT id FROM fees WHERE student_id = :sid)')->execute(['sid' => $sid]);
            $studentDb->prepare('DELETE FROM fees WHERE student_id = :sid')->execute(['sid' => $sid]);
            $studentDb->prepare('DELETE FROM attendance WHERE student_id = :sid')->execute(['sid' => $sid]);
            $studentDb->prepare('DELETE FROM students WHERE id = :sid')->execute(['sid' => $sid]);
        }
        foreach ($tempUserIds as $uid) {
            $studentDb->prepare('DELETE FROM audit_logs WHERE user_id = :uid')->execute(['uid' => $uid]);
            $studentDb->prepare('DELETE FROM sessions WHERE user_id = :uid')->execute(['uid' => $uid]);
            $studentDb->prepare('DELETE FROM users WHERE id = :uid')->execute(['uid' => $uid]);
        }
        foreach ($tempSubjectIds as $subId) {
            $studentDb->prepare('DELETE FROM subjects WHERE id = :id')->execute(['id' => $subId]);
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, "Cleanup warning: " . $e->getMessage() . "\n");
    }
});

fwrite(STDOUT, "=== Running Portal Quality & Completion Fixes Suite ===\n");

// ------------------------------------------------------------------
// 1. Seed isolated test students, subjects, exam, notice, opening, project, cert, curriculum
// ------------------------------------------------------------------
$classRow = $studentDb->query('SELECT c.id AS class_id, c.department_id FROM classes c ORDER BY c.id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$classId = (int)$classRow['class_id'];
$deptId = (int)$classRow['department_id'];
$pwHash = password_hash('admin123', PASSWORD_DEFAULT);

$insUser = $studentDb->prepare("INSERT INTO users (email, username, full_name, password_hash, status) VALUES (:e, :u, :n, :p, 'active')");
$insStu  = $studentDb->prepare("INSERT INTO students (user_id, roll_no, class_id, track_enrolled, admitted_on) VALUES (:uid, :r, :cid, 'Quality Audit', CURDATE())");

$insUser->execute(['e' => $tempEmail, 'u' => 'qual_' . $suffix, 'n' => 'Quality Test Student', 'p' => $pwHash]);
$u1 = (int)$studentDb->lastInsertId();
$tempUserIds[] = $u1;
$insStu->execute(['uid' => $u1, 'r' => $tempRoll, 'cid' => $classId]);
$s1 = (int)$studentDb->lastInsertId();
$tempStudentIds[] = $s1;

$insUser->execute(['e' => $tempEmail2, 'u' => 'qual2_' . $suffix, 'n' => 'Quality Peer Student', 'p' => $pwHash]);
$u2 = (int)$studentDb->lastInsertId();
$tempUserIds[] = $u2;
$insStu->execute(['uid' => $u2, 'r' => $tempRoll2, 'cid' => $classId]);
$s2 = (int)$studentDb->lastInsertId();
$tempStudentIds[] = $s2;

// Two temporary subjects
$insSub = $studentDb->prepare('INSERT INTO subjects (department_id, code, name, credits) VALUES (:d, :c, :n, 3)');
$insSub->execute(['d' => $deptId, 'c' => $tempCourseCode, 'n' => 'Quality Test Track A']);
$sub1 = (int)$studentDb->lastInsertId();
$tempSubjectIds[] = $sub1;

$insSub->execute(['d' => $deptId, 'c' => $tempCourseCode . 'B', 'n' => 'Quality Test Track B']);
$sub2 = (int)$studentDb->lastInsertId();
$tempSubjectIds[] = $sub2;

// Enrolled course with CMS curriculum + custom thumbnail + lesson with empty duration
$contentDb->prepare(
    "INSERT INTO curricula (id, external_uid, code, title, description, thumbnail_url, level, duration_weeks, status)
     VALUES (:id, UUID(), :code, 'Quality Custom Course', 'Thumbnail & duration test', '/assets/img/course-crypto.png', 'Beginner', 2, 'published')"
)->execute(['id' => $tempCurId, 'code' => $tempCourseCode]);

$contentDb->prepare(
    "INSERT INTO curriculum_modules (id, external_uid, curriculum_id, title, subtitle, description, display_order, status)
     VALUES (:id, UUID(), :cid, 'Module One', 'Schedule A', 'Desc', 1, 'published')"
)->execute(['id' => $tempModId, 'cid' => $tempCurId]);

$contentDb->prepare(
    "INSERT INTO curriculum_lessons (id, external_uid, module_id, title, duration, notes_file, display_order, status)
     VALUES (:id, UUID(), :mid, 'Unspecified Duration Lesson', '', '', 1, 'published')"
)->execute(['id' => $tempLesId, 'mid' => $tempModId]);

// Paid fee + enrollment for s1 on QAL901
$studentDb->prepare("INSERT INTO fees (student_id, subject_id, title, amount, due_date, status) VALUES (:sid, :sub, 'Course Fee QAL901', 100.00, CURDATE(), 'paid')")
    ->execute(['sid' => $s1, 'sub' => $sub1]);
$feeId = (int)$studentDb->lastInsertId();
$studentDb->prepare("INSERT INTO student_enrollments (student_id, subject_id, verified_fee_id, status, progress_pct) VALUES (:sid, :sub, :fid, 'enrolled', 0)")
    ->execute(['sid' => $s1, 'sub' => $sub1, 'fid' => $feeId]);

// One distinct exam with TWO subject rows for s1 + normalized comparison against s2
$studentDb->prepare("INSERT INTO exams (class_id, name, exam_date) VALUES (:cid, 'Midterm Normalized Assessment', CURDATE())")
    ->execute(['cid' => $classId]);
$tempExamId = (int)$studentDb->lastInsertId();

// s1 gets 45/50 (90.0%) on sub1 and 82/100 (82.0%) on sub2; s2 gets 80/100 (80.0%) on sub1
$insMark = $studentDb->prepare('INSERT INTO marks (exam_id, student_id, subject_id, marks_obtained, max_marks) VALUES (:eid, :sid, :sub, :obt, :max)');
$insMark->execute(['eid' => $tempExamId, 'sid' => $s1, 'sub' => $sub1, 'obt' => 45.00, 'max' => 50.00]);
$insMark->execute(['eid' => $tempExamId, 'sid' => $s1, 'sub' => $sub2, 'obt' => 82.00, 'max' => 100.00]);
$insMark->execute(['eid' => $tempExamId, 'sid' => $s2, 'sub' => $sub1, 'obt' => 80.00, 'max' => 100.00]);

// Attendance: 100% present (1 session) so consistent_scholar can trigger based on policy
$studentDb->prepare("INSERT INTO attendance (student_id, subject_id, date, status) VALUES (:sid, :sub, CURDATE(), 'present')")
    ->execute(['sid' => $s1, 'sub' => $sub1]);

// Content notice containing "exam", "maintenance", "hackathon", "review" with explicit category='Academic', is_urgent=0
$contentDb->prepare(
    "INSERT INTO portal_notices (external_uid, title, category, content, is_urgent, published_by)
     VALUES (UUID(), 'Annual Exam Maintenance Hackathon Guidelines Review', 'Academic', 'Explicitly Academic non-urgent body', 0, 'Registrar')"
)->execute();
$tempNoticeId = (int)$contentDb->lastInsertId();

// Content opening & project WITHOUT email addresses
$contentDb->prepare(
    "INSERT INTO career_openings (external_uid, company_name, title, employment_type, location, description, application_email, status)
     VALUES (UUID(), 'NoMail Corp', 'Systems Intern Without Email', 'Internship', 'Remote', 'Apply via portal.', NULL, 'open')"
)->execute();
$tempOpeningId = (int)$contentDb->lastInsertId();

$contentDb->prepare(
    "INSERT INTO company_projects (external_uid, company_name, title, project_type, location, description, contact_email, status)
     VALUES (UUID(), 'NoMail Lab', 'Open Source Project Without Email', 'Capstone', 'Remote', 'Collaborate via portal.', NULL, 'open')"
)->execute();
$tempProjectId = (int)$contentDb->lastInsertId();

// Active certificate with EMPTY issued_by and NULL subject_id (no instructor)
$tempCertCode = 'CERT-NOISSUER-' . strtoupper($suffix);
$studentDb->prepare(
    "INSERT INTO certificates (student_id, subject_id, title, description, category, cert_code, issued_on, issued_by, status)
     VALUES (:sid, NULL, 'Unattributed Workshop Credential', 'No placeholder issuer check', 'others', :code, CURDATE(), '', 'active')"
)->execute(['sid' => $s1, 'code' => $tempCertCode]);
$tempCertId = (int)$studentDb->lastInsertId();

// ------------------------------------------------------------------
// 2. Unit & Model checks
// ------------------------------------------------------------------
ok(Validator::safeMediaUrl('/assets/img/course-network.png') === '/assets/img/course-network.png', 'Validator::safeMediaUrl allows valid local asset path');
ok(Validator::safeMediaUrl('https://cdn.example.com/thumb.png') === 'https://cdn.example.com/thumb.png', 'Validator::safeMediaUrl allows HTTPS media URL');
ok(Validator::safeMediaUrl('javascript:alert(1)') === null, 'Validator::safeMediaUrl rejects javascript: URL');
ok(Validator::safeMediaUrl('/assets/../.env') === null, 'Validator::safeMediaUrl rejects path traversal');

// Normalized cohort ranking check
$s1Marks = Mark::getByStudent($s1);
$sub1Row = null;
foreach ($s1Marks as $mr) {
    if ((int)$mr['subject_id'] === $sub1) {
        $sub1Row = $mr;
        break;
    }
}
ok($sub1Row !== null && (int)$sub1Row['cohort_total'] === 2 && (int)$sub1Row['cohort_rank'] === 1, 'Cohort rank compares normalized percentages (45/50 = 90% outranks 80/100 = 80%)');

// Certificate PDF omits unverified placeholder strings
$pdfNoPlaceholders = CertificatePdfService::render([
    'student_name' => 'Quality Test Student',
    'title'        => 'Unattributed Workshop Credential',
    'description'  => 'No placeholder check',
    'cert_code'    => $tempCertCode,
    'issued_on'    => 'Dec 14, 2026',
    'issued_by'    => '',
    'instructor'   => '',
    'verify_url'   => 'http://127.0.0.1:18090/verify-certificate/' . $tempCertCode,
]);
ok(!str_contains($pdfNoPlaceholders, 'Academic Dean') && !str_contains($pdfNoPlaceholders, 'Faculty Lead'), 'CertificatePdfService omits placeholder Academic Dean / Faculty Lead when absent');

// ------------------------------------------------------------------
// 3. Configure custom CMS policies before clearing cache & booting HTTP server
// ------------------------------------------------------------------
$customGrading = json_encode([
    'grades' => [
        ['min' => 88, 'grade' => 'O+', 'status' => 'Custom Honor', 'bucket' => 'high_band'],
        ['min' => 75, 'grade' => 'B+', 'status' => 'Passed',       'bucket' => 'mid_band'],
        ['min' => 0,  'grade' => 'F',  'status' => 'Review',       'bucket' => 'low_band'],
    ],
    'buckets' => [
        ['key' => 'high_band', 'label' => '88% – 100%', 'color' => '#2d6a4f'],
        ['key' => 'mid_band',  'label' => '75% – 88%',  'color' => '#52b788'],
        ['key' => 'low_band',  'label' => '< 75%',      'color' => '#dc2626'],
    ],
], JSON_UNESCAPED_UNICODE);

$customPolicies = json_encode([
    'consistent_scholar' => [
        'enabled' => true, 'min_attendance_pct' => 75, 'title' => 'Policy Attendance Star',
        'category' => 'Attendance', 'icon' => 'shield', 'badge_color' => '#1c4b32', 'badge_bg' => '#d7e8db', 'status' => 'Verified',
    ],
    'honor_roll' => [
        'enabled' => true, 'min_avg_pct' => 99.9, 'title' => "Custom Impossible Honor",
        'category' => 'Excellence', 'icon' => 'trophy', 'badge_color' => '#744210', 'badge_bg' => '#fef3c7', 'status' => 'Award',
    ],
    'track_specialist' => [
        'enabled' => false, 'min_enrolled_courses' => 1, 'title' => 'Track Specialist',
    ],
    'subject_distinction' => [
        'enabled' => true, 'min_score_pct' => 89.5, 'icon' => 'target', 'badge_color' => '#1b4332', 'badge_bg' => '#d8f3dc', 'status' => 'Verified Score',
    ],
], JSON_UNESCAPED_UNICODE);

$contentDb->prepare("INSERT INTO portal_settings (setting_key, setting_value) VALUES ('grading_scheme', :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute(['v' => $customGrading]);
$contentDb->prepare("INSERT INTO portal_settings (setting_key, setting_value) VALUES ('achievement_policies', :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute(['v' => $customPolicies]);
ContentCatalog::clearCache();

$host = '127.0.0.1';
$port = 18090;
$baseUrl = "http://{$host}:{$port}";
$cmd = sprintf('php -S %s:%d -t %s', $host, $port, escapeshellarg(ROOT_PATH . '/public'));
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', sys_get_temp_dir() . "/erp_qual_out_{$suffix}.log", 'w'],
    2 => ['file', sys_get_temp_dir() . "/erp_qual_err_{$suffix}.log", 'w'],
];
$serverProc = proc_open($cmd, $descriptors, $pipes, ROOT_PATH);

$ready = false;
for ($i = 0; $i < 30; $i++) {
    $sock = @fsockopen($host, $port, $errno, $errstr, 0.2);
    if (is_resource($sock)) {
        fclose($sock);
        $ready = true;
        break;
    }
    usleep(100000);
}
ok($ready, "HTTP server starts cleanly on {$baseUrl}");
if (!$ready) exit(1);

$cookies = [];
$http = static function (string $method, string $path, array $postData = [], array $headers = []) use ($baseUrl, &$cookies): array {
    $allHeaders = $headers;
    if ($cookies !== []) {
        $pairs = [];
        foreach ($cookies as $k => $v) $pairs[] = "{$k}={$v}";
        $allHeaders[] = 'Cookie: ' . implode('; ', $pairs);
    }
    $opts = ['http' => ['method' => $method, 'follow_location' => 0, 'max_redirects' => 0, 'ignore_errors' => true, 'timeout' => 15, 'header' => implode("\r\n", $allHeaders)]];
    if ($method === 'POST') {
        $opts['http']['header'] = trim($opts['http']['header'] . "\r\nContent-Type: application/x-www-form-urlencoded");
        $opts['http']['content'] = http_build_query($postData);
    }
    $body = @file_get_contents($baseUrl . $path, false, stream_context_create($opts));
    $status = 0;
    $respHeaders = [];
    foreach (($http_response_header ?? []) as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $line, $m)) { $status = (int)$m[1]; continue; }
        $parts = explode(':', $line, 2);
        if (count($parts) === 2) {
            $name = strtolower(trim($parts[0]));
            $val = trim($parts[1]);
            $respHeaders[$name] = $val;
            if ($name === 'set-cookie') {
                $kv = explode('=', explode(';', $val, 2)[0], 2);
                if (count($kv) === 2) $cookies[trim($kv[0])] = trim($kv[1]);
            }
        }
    }
    return ['status' => $status, 'headers' => $respHeaders, 'body' => $body === false ? '' : $body];
};

// Login as Quality Test Student
$lp = $http('GET', '/login');
preg_match('/name="_csrf"\s+value="([^"]+)"/', $lp['body'], $cm);
$loginRes = $http('POST', '/login', ['_csrf' => $cm[1] ?? '', 'identifier' => $tempEmail, 'password' => 'admin123']);
ok($loginRes['status'] === 302 && str_contains($loginRes['headers']['location'] ?? '', '/student/'), 'Quality test student authenticates cleanly');

// Profile before study time: Completed Lessons must be 0 (not 2 marks), Study Time must be 0.0 hrs, custom policies enforced!
$profBefore = $http('GET', '/student/profile');
ok(
    $profBefore['status'] === 200
    && preg_match('/>\s*0\s*<\/span>\s*<span[^>]*>\s*Completed Lessons/s', $profBefore['body']) === 1
    && str_contains($profBefore['body'], '0.0 hrs'),
    'Profile shows 0 Completed Lessons (no marks fallback) and 0.0 hrs tracked study time'
);
ok(
    str_contains($profBefore['body'], 'Policy Attendance Star')
    && !str_contains($profBefore['body'], 'Custom Impossible Honor')
    && !str_contains($profBefore['body'], 'Track Specialist')
    && str_contains($profBefore['body'], 'Quality Test Track A Distinction')
    && !str_contains($profBefore['body'], 'Undefined array key')
    && !str_contains($profBefore['body'], 'Warning:'),
    'Profile achievement badges follow CMS portal_settings policies & normalized percentage distinction (no PHP warnings)'
);

// Dashboard before study time: 0.0 hrs + CMS thumbnail
$dashBefore = $http('GET', '/student/dashboard');
ok(
    $dashBefore['status'] === 200
    && str_contains($dashBefore['body'], 'Study Time')
    && str_contains($dashBefore['body'], '0.0 hrs')
    && str_contains($dashBefore['body'], '/assets/img/course-crypto.png')
    && str_contains($dashBefore['body'], 'Unspecified')
    && !str_contains($dashBefore['body'], '2 hours'),
    'Dashboard shows real Study Time (0.0 hrs), CMS thumbnail URL, and Unspecified lesson duration'
);

// Study-time heartbeat POST (requested 999s, server caps delta at 120s per ping!)
preg_match('/name="csrf-token"\s+content="([^"]+)"/', $dashBefore['body'], $mc);
$csrf = $mc[1] ?? '';
if ($csrf === '') {
    $curInit = $http('GET', '/student/curriculum');
    preg_match('/name="_csrf"\s+value="([^"]+)"/', $curInit['body'], $mc2);
    $csrf = $mc2[1] ?? '';
}
$trackRes = $http('POST', '/student/curriculum/track-time', [
    '_csrf' => $csrf,
    'course_code' => $tempCourseCode,
    'lesson_code' => $tempLesId,
    'seconds' => '999',
], ['Accept: application/json']);
$trackJson = json_decode($trackRes['body'], true);
ok(
    $trackRes['status'] === 200
    && ($trackJson['success'] ?? false) === true
    && ($trackJson['recorded_seconds'] ?? 0) === 120,
    "POST /student/curriculum/track-time persists actual seconds and clamps heartbeat spike to 120s (csrfLen=" . strlen($csrf) . ", status={$trackRes['status']}: " . substr($trackRes['body'], 0, 120) . ")"
);

// Simulate 1800s (0.5 hrs) total stored in DB -> verify Dashboard & Profile display 0.5 hrs
$studentDb->prepare('UPDATE student_lesson_progress SET time_spent_seconds = 1800 WHERE student_id = :sid AND lesson_code = :lc')
    ->execute(['sid' => $s1, 'lc' => $tempLesId]);

$dashAfter = $http('GET', '/student/dashboard');
$profAfter = $http('GET', '/student/profile');
ok(str_contains($dashAfter['body'], '0.5 hrs') && str_contains($profAfter['body'], '0.5 hrs'), 'Dashboard and Profile both display tracked 0.5 hrs from DB');

// Curriculum & Module Workspace: duration is Unspecified, no "2 hours" default
$curPage = $http('GET', '/student/curriculum?course=' . $tempCourseCode);
$wsPage = $http('GET', '/student/curriculum/module?course=' . $tempCourseCode . '&module=1&lesson=' . $tempLesId);
ok(str_contains($wsPage['body'], 'Unspecified') && !str_contains($wsPage['body'], '2 hours'), 'Module workspace shows Unspecified instead of 2 hours fallback');

// Results: custom grading scheme O+ / Custom Honor + distribution buckets + Distinct Total Exams = 1 (with 2 subject records)
$resPage = $http('GET', '/student/results');
ok(
    $resPage['status'] === 200
    && str_contains($resPage['body'], 'O+')
    && str_contains($resPage['body'], 'Custom Honor')
    && str_contains($resPage['body'], '88% – 100%'),
    'Results uses configurable CMS grading scheme and distribution buckets'
);
ok(
    str_contains($resPage['body'], '1 distinct exam')
    && str_contains($resPage['body'], '2 scores')
    && str_contains($resPage['body'], 'Rank #1 of 2'),
    'Results counts 1 distinct exam across 2 subject scores and displays normalized Rank #1 of 2'
);

// Notices: explicit category='Academic', is_urgent=0 must NOT be overridden by "Exam/Maintenance/Hackathon/Review" in title
$notPage = $http('GET', '/student/notices');
ok(
    preg_match('/data-category="academic"\s+data-urgent="no"[^>]*>.*?Annual Exam Maintenance Hackathon Guidelines Review/s', $notPage['body']) === 1,
    'NoticeController respects CMS-managed category & is_urgent without title keyword inference'
);

// Openings & Projects: omit missing emails (no careers@kalavanta.edu / projects@kalavanta.edu)
$openPage = $http('GET', '/student/openings');
$projPage = $http('GET', '/student/projects');
ok(
    $openPage['status'] === 200
    && str_contains($openPage['body'], 'Systems Intern Without Email')
    && !str_contains($openPage['body'], 'careers@kalavanta.edu'),
    'Openings omits missing contact email instead of substituting careers@kalavanta.edu'
);
ok(
    $projPage['status'] === 200
    && str_contains($projPage['body'], 'Open Source Project Without Email')
    && !str_contains($projPage['body'], 'projects@kalavanta.edu'),
    'Projects omits missing contact email instead of substituting projects@kalavanta.edu'
);

// Certificates: no Academic Dean / Faculty Lead placeholders in portal view, JSON, HTML verification, or PDF
$certView = $http('GET', '/student/certificate');
$verifyView = $http('GET', '/verify-certificate/' . rawurlencode($tempCertCode));
ok(
    $certView['status'] === 200
    && str_contains($certView['body'], 'Unattributed Workshop Credential')
    && !str_contains($certView['body'], 'Academic Dean')
    && !str_contains($certView['body'], 'Faculty Lead'),
    'Certificate portal & preview omit placeholder Academic Dean / Faculty Lead names'
);
ok(
    $verifyView['status'] === 200
    && !str_contains($verifyView['body'], 'Authorized Signatory'),
    'Public verify page omits empty Authorized Signatory block when issuer is blank'
);

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
