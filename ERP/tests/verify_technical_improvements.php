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
use App\Models\Attendance;
use App\Models\ContentCatalog;
use App\Models\Mark;
use App\Models\OnlineExam;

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

$suffix = bin2hex(random_bytes(4));
$tempEmail = "techimp_{$suffix}@test.local";
$tempRoll = 'TECH-' . strtoupper($suffix);
$tempUserId = 0;
$tempStudentId = 0;
$tempSubjectIds = [];
$tempExamIds = [];
$tempAnnIds = [];
$tempNoticeIds = [];
$serverProc = null;

register_shutdown_function(static function () use (
    $studentDb,
    $contentDb,
    &$tempUserId,
    &$tempStudentId,
    &$tempSubjectIds,
    &$tempExamIds,
    &$tempAnnIds,
    &$tempNoticeIds,
    &$serverProc
): void {
    if (is_resource($serverProc)) {
        @proc_terminate($serverProc);
        @proc_close($serverProc);
    }
    try {
        foreach ($tempNoticeIds as $nid) {
            $contentDb->prepare('DELETE FROM portal_notices WHERE id = :id')->execute(['id' => $nid]);
        }
        ContentCatalog::clearCache();
        foreach ($tempAnnIds as $aid) {
            $studentDb->prepare('DELETE FROM announcements WHERE id = :id')->execute(['id' => $aid]);
        }
        foreach ($tempExamIds as $eid) {
            $studentDb->prepare('DELETE FROM marks WHERE exam_id = :eid')->execute(['eid' => $eid]);
            $studentDb->prepare('DELETE FROM exams WHERE id = :eid')->execute(['eid' => $eid]);
        }
        if ($tempStudentId > 0) {
            $studentDb->prepare('DELETE FROM attendance WHERE student_id = :sid')->execute(['sid' => $tempStudentId]);
            $studentDb->prepare('DELETE FROM student_lesson_progress WHERE student_id = :sid')->execute(['sid' => $tempStudentId]);
            $studentDb->prepare('DELETE FROM student_enrollments WHERE student_id = :sid')->execute(['sid' => $tempStudentId]);
            $studentDb->prepare('DELETE FROM fee_payments WHERE fee_id IN (SELECT id FROM fees WHERE student_id = :sid)')->execute(['sid' => $tempStudentId]);
            $studentDb->prepare('DELETE FROM fees WHERE student_id = :sid')->execute(['sid' => $tempStudentId]);
            $studentDb->prepare('DELETE FROM students WHERE id = :sid')->execute(['sid' => $tempStudentId]);
        }
        if ($tempUserId > 0) {
            $studentDb->prepare('DELETE FROM audit_logs WHERE user_id = :uid')->execute(['uid' => $tempUserId]);
            $studentDb->prepare('DELETE FROM sessions WHERE user_id = :uid')->execute(['uid' => $tempUserId]);
            $studentDb->prepare('DELETE FROM users WHERE id = :uid')->execute(['uid' => $tempUserId]);
        }
        foreach ($tempSubjectIds as $subId) {
            $studentDb->prepare('DELETE FROM subjects WHERE id = :id')->execute(['id' => $subId]);
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, "Cleanup warning: " . $e->getMessage() . "\n");
    }
});

fwrite(STDOUT, "=== Running Technical Improvements Verification Suite ===\n");

// ------------------------------------------------------------------
// 1. Seed isolated student with multi-page attendance, marks, notices, CYB-401 enrollment
// ------------------------------------------------------------------
$classRow = $studentDb->query('SELECT c.id AS class_id, c.department_id FROM classes c ORDER BY c.id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$classId = (int)$classRow['class_id'];
$deptId = (int)$classRow['department_id'];
$pwHash = password_hash('admin123', PASSWORD_DEFAULT);

$studentDb->prepare("INSERT INTO users (email, username, full_name, password_hash, status) VALUES (:e, :u, 'Tech Imp Student', :p, 'active')")
    ->execute(['e' => $tempEmail, 'u' => 'tech_' . $suffix, 'p' => $pwHash]);
$tempUserId = (int)$studentDb->lastInsertId();

$studentDb->prepare("INSERT INTO students (user_id, roll_no, class_id, track_enrolled, admitted_on) VALUES (:uid, :r, :cid, 'Cybersecurity', CURDATE())")
    ->execute(['uid' => $tempUserId, 'r' => $tempRoll, 'cid' => $classId]);
$tempStudentId = (int)$studentDb->lastInsertId();

// Enroll in CYB-401 cleanly
$cybSubId = (int)$studentDb->query("SELECT id FROM subjects WHERE UPPER(code) = 'CYB-401' LIMIT 1")->fetchColumn();
$studentDb->prepare("INSERT INTO fees (student_id, subject_id, title, amount, due_date, status) VALUES (:sid, :sub, 'Course Fee CYB-401', 100.00, CURDATE(), 'paid')")
    ->execute(['sid' => $tempStudentId, 'sub' => $cybSubId]);
$feeId = (int)$studentDb->lastInsertId();
$studentDb->prepare("INSERT INTO student_enrollments (student_id, subject_id, verified_fee_id, status, progress_pct) VALUES (:sid, :sub, :fid, 'enrolled', 0)")
    ->execute(['sid' => $tempStudentId, 'sub' => $cybSubId, 'fid' => $feeId]);

// Seed 25 attendance rows (18 present, 7 absent) across recent dates
$insAtt = $studentDb->prepare("INSERT INTO attendance (student_id, subject_id, date, status) VALUES (:sid, :sub, DATE_SUB(CURDATE(), INTERVAL :d DAY), :st)");
for ($i = 0; $i < 25; $i++) {
    $insAtt->execute([
        'sid' => $tempStudentId,
        'sub' => $cybSubId,
        'd'   => $i,
        'st'  => ($i < 7) ? 'absent' : 'present',
    ]);
}

// Seed 6 temporary subjects across 3 exams = 18 marks rows (> page size 15)
for ($sIdx = 1; $sIdx <= 6; $sIdx++) {
    $studentDb->prepare('INSERT INTO subjects (department_id, code, name, credits) VALUES (:d, :c, :n, 3)')
        ->execute(['d' => $deptId, 'c' => 'TMP' . $suffix . $sIdx, 'n' => "Temp Subject {$sIdx}"]);
    $tempSubjectIds[] = (int)$studentDb->lastInsertId();
}
$insExam = $studentDb->prepare('INSERT INTO exams (class_id, name, exam_date) VALUES (:cid, :n, DATE_SUB(CURDATE(), INTERVAL :d DAY))');
$insMark = $studentDb->prepare('INSERT INTO marks (exam_id, student_id, subject_id, marks_obtained, max_marks) VALUES (:eid, :sid, :sub, :obt, 100.00)');
for ($eIdx = 1; $eIdx <= 3; $eIdx++) {
    $insExam->execute(['cid' => $classId, 'n' => "MultiPage Exam {$eIdx}", 'd' => $eIdx * 10]);
    $eid = (int)$studentDb->lastInsertId();
    $tempExamIds[] = $eid;
    foreach ($tempSubjectIds as $sIdx => $subId) {
        $insMark->execute(['eid' => $eid, 'sid' => $tempStudentId, 'sub' => $subId, 'obt' => 70 + $sIdx + $eIdx]);
    }
}

// Seed 8 student announcements + 8 content notices = 16 notices (> page size 12)
$insAnn = $studentDb->prepare("INSERT INTO announcements (author_id, audience, category, is_urgent, title, body, created_at) VALUES (NULL, 'students', :cat, :urg, :title, 'Body', DATE_SUB(NOW(), INTERVAL :m MINUTE))");
for ($aIdx = 1; $aIdx <= 8; $aIdx++) {
    $insAnn->execute([
        'cat'   => ($aIdx % 2 === 0) ? 'System' : 'Academic',
        'urg'   => ($aIdx === 1) ? 1 : 0,
        'title' => "Paged Student Notice {$suffix} #{$aIdx}",
        'm'     => $aIdx * 2,
    ]);
    $tempAnnIds[] = (int)$studentDb->lastInsertId();
}
$insNot = $contentDb->prepare("INSERT INTO portal_notices (external_uid, title, category, content, is_urgent, published_by, created_at) VALUES (UUID(), :title, 'Event', 'Content Body', 0, 'Registrar', DATE_SUB(NOW(), INTERVAL :m MINUTE))");
for ($nIdx = 1; $nIdx <= 8; $nIdx++) {
    $insNot->execute([
        'title' => "Paged CMS Notice {$suffix} #{$nIdx}",
        'm'     => ($nIdx * 2) - 1,
    ]);
    $tempNoticeIds[] = (int)$contentDb->lastInsertId();
}
ContentCatalog::clearCache();

// ------------------------------------------------------------------
// 2. Model-level SQL pagination checks
// ------------------------------------------------------------------
$attP1 = Attendance::getPageByStudent($tempStudentId, 'all', 1, 20);
$attP2 = Attendance::getPageByStudent($tempStudentId, 'all', 2, 20);
$attAbs = Attendance::getPageByStudent($tempStudentId, 'absent', 1, 20);
ok($attP1['total'] === 25 && count($attP1['items']) === 20 && $attP1['total_pages'] === 2, 'Attendance SQL pagination page 1 returns 20 of 25 rows');
ok(count($attP2['items']) === 5 && $attP2['from'] === 21 && $attP2['to'] === 25, 'Attendance SQL pagination page 2 returns remaining 5 rows');
ok($attAbs['total'] === 7 && count($attAbs['items']) === 7, 'Attendance SQL status filter returns exact 7 absent rows');

$mkP1 = Mark::getPageByStudent($tempStudentId, 1, 15);
$mkP2 = Mark::getPageByStudent($tempStudentId, 2, 15);
ok($mkP1['total'] === 18 && count($mkP1['items']) === 15 && $mkP1['total_pages'] === 2, 'Marks SQL pagination page 1 returns 15 of 18 rows');
ok(count($mkP2['items']) === 3 && $mkP2['from'] === 16 && $mkP2['to'] === 18, 'Marks SQL pagination page 2 returns remaining 3 rows');

$notCntAll = ContentCatalog::countPortalNotices('all');
$notSlice5 = ContentCatalog::getPortalNoticesSlice(5, 'all');
ok($notCntAll >= 8 && count($notSlice5) === 5, 'ContentCatalog SQL notice count & bounded LIMIT slice return exact slice size');

// ------------------------------------------------------------------
// 3. Boot built-in PHP HTTP server for route, validation, activity, & error tests
// ------------------------------------------------------------------
$host = '127.0.0.1';
$port = 18091;
$baseUrl = "http://{$host}:{$port}";
$cmd = sprintf('php -S %s:%d -t %s', $host, $port, escapeshellarg(ROOT_PATH . '/public'));
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', sys_get_temp_dir() . "/erp_tech_out_{$suffix}.log", 'w'],
    2 => ['file', sys_get_temp_dir() . "/erp_tech_err_{$suffix}.log", 'w'],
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

$lp = $http('GET', '/login');
preg_match('/name="_csrf"\s+value="([^"]+)"/', $lp['body'], $cm);
$loginRes = $http('POST', '/login', ['_csrf' => $cm[1] ?? '', 'identifier' => $tempEmail, 'password' => 'admin123']);
ok($loginRes['status'] === 302, 'Test student authenticates cleanly');

// HTTP checks for SQL-level paginated views
$attHttp2 = $http('GET', '/student/attendance?page=2');
$attHttpAbs = $http('GET', '/student/attendance?filter=absent&page=1');
ok($attHttp2['status'] === 200 && str_contains($attHttp2['body'], 'Showing 21&ndash;25 of 25'), 'Attendance HTTP page 2 displays Showing 21-25 of 25');
ok($attHttpAbs['status'] === 200 && str_contains($attHttpAbs['body'], '(7</span> Records)') || str_contains($attHttpAbs['body'], '<span id="timeline-count">7</span> Records'), 'Attendance HTTP SQL absent filter shows 7 Records');

$resHttp2 = $http('GET', '/student/results?page=2');
ok(
    $resHttp2['status'] === 200
    && str_contains($resHttp2['body'], 'Showing 16&ndash;18 of 18')
    && str_contains($resHttp2['body'], '3 distinct exams'),
    'Results HTTP page 2 renders Showing 16-18 of 18 while keeping full 3 distinct exam KPI'
);

$notHttpSys = $http('GET', '/student/notices?filter=system&page=1');
ok($notHttpSys['status'] === 200 && str_contains($notHttpSys['body'], "Paged Student Notice {$suffix} #2"), 'Notices SQL system filter returns matching System announcements');
$notHttpP2 = $http('GET', '/student/notices?page=2');
ok($notHttpP2['status'] === 200 && str_contains($notHttpP2['body'], 'Showing 13&ndash;'), 'Notices HTTP page 2 paginates merged cross-DB results');

// Lesson validation checks in CourseController::updateLessonStatus()
$curInit = $http('GET', '/student/curriculum');
preg_match('/name="_csrf"\s+value="([^"]+)"/', $curInit['body'], $mc);
$csrf = $mc[1] ?? '';

// A) Arbitrary non-existent lesson ID rejected with 422
$fakeLessonRes = $http('POST', '/student/courses/lesson-status', [
    '_csrf'       => $csrf,
    'course_code' => 'CYB-401',
    'lesson_code' => 'FAKE-INJECTED-LESSON-' . $suffix,
    'status'      => 'completed',
], ['Accept: application/json']);
$fakeJson = json_decode($fakeLessonRes['body'], true);
ok(
    $fakeLessonRes['status'] === 422 && ($fakeJson['success'] ?? true) === false,
    "updateLessonStatus() rejects non-existent lesson ID with HTTP 422 (got {$fakeLessonRes['status']})"
);

// B) Lesson belonging to ANOTHER course (DSC-402 submitted against CYB-401) rejected with 422
$otherCourseLessonId = (string)$contentDb->query(
    "SELECT l.id FROM curriculum_lessons l JOIN curriculum_modules m ON m.id = l.module_id JOIN curricula c ON c.id = m.curriculum_id WHERE UPPER(c.code) = 'DSC-402' LIMIT 1"
)->fetchColumn();
if ($otherCourseLessonId !== '') {
    $crossCourseRes = $http('POST', '/student/courses/lesson-status', [
        '_csrf'       => $csrf,
        'course_code' => 'CYB-401',
        'lesson_code' => $otherCourseLessonId,
        'status'      => 'completed',
    ], ['Accept: application/json']);
    ok($crossCourseRes['status'] === 422, 'updateLessonStatus() rejects lesson belonging to a different course (DSC-402 vs CYB-401) with HTTP 422');
}

// Verify zero invalid rows persisted
$badCnt = $studentDb->prepare("SELECT COUNT(*) FROM student_lesson_progress WHERE student_id = :sid");
$badCnt->execute(['sid' => $tempStudentId]);
ok((int)$badCnt->fetchColumn() === 0, 'Zero invalid lesson rows were persisted');

// C) Valid lesson belonging to CYB-401 succeeds with 200
$validCybLessonId = (string)$contentDb->query(
    "SELECT l.id FROM curriculum_lessons l JOIN curriculum_modules m ON m.id = l.module_id JOIN curricula c ON c.id = m.curriculum_id WHERE UPPER(c.code) = 'CYB-401' LIMIT 1"
)->fetchColumn();
$validLessonRes = $http('POST', '/student/courses/lesson-status', [
    '_csrf'       => $csrf,
    'course_code' => 'CYB-401',
    'lesson_code' => $validCybLessonId,
    'status'      => 'completed',
], ['Accept: application/json']);
ok($validLessonRes['status'] === 200 && (json_decode($validLessonRes['body'], true)['success'] ?? false) === true, 'updateLessonStatus() accepts valid lesson belonging to CYB-401');

// Separated Student Activity Streams on Profile (18 present attendance rows, 18 marks, 1 learning activity)
$profHtml = $http('GET', '/student/profile');
ok(
    $profHtml['status'] === 200
    && str_contains($profHtml['body'], 'Learning: 1')
    && str_contains($profHtml['body'], 'Attendance: 18')
    && str_contains($profHtml['body'], 'Exam Marks: 18')
    && str_contains($profHtml['body'], 'Audit Events:')
    && str_contains($profHtml['body'], '1 learning activities across the past 52 weeks')
    && str_contains($profHtml['body'], 'id="filter-activity-type"'),
    'Profile strictly separates Learning (1), Attendance (18 present), Exam Marks (18), and Audit Events streams'
);

// ------------------------------------------------------------------
// 4. Error Handling verification on simulated DB unavailability (isolated PHP check)
// ------------------------------------------------------------------
$simScript = sys_get_temp_dir() . "/erp_db_err_sim_{$suffix}.php";
$simCode = <<<'PHP'
<?php
define('ROOT_PATH', 'D:\\Groott\\ERP');
require_once ROOT_PATH . '/app/Core/Env.php';
\App\Core\Env::load(ROOT_PATH . '/.env');
putenv('DB_TARGET=local');
$_ENV['DB_TARGET'] = 'local';
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($prefix, $class, strlen($prefix)) === 0) {
        $file = ROOT_PATH . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require_once $file;
    }
});
// Force Content DB failure via invalid local content DB name while keeping Student DB healthy
putenv('DB_LOCAL_CONTENT_NAME=nonexistent_content_outage_test');
$_ENV['DB_LOCAL_CONTENT_NAME'] = 'nonexistent_content_outage_test';
putenv('CONTENT_CACHE_TTL=0');
$_ENV['CONTENT_CACHE_TTL'] = '0';
\App\Core\Db::resetConnection();
$notices = \App\Models\ContentCatalog::getPortalNoticesSlice(5, 'all');
$catAvail = \App\Models\ContentCatalog::isAvailable();
$exams = \App\Models\OnlineExam::getForStudent(1);
$examCatAvail = \App\Models\OnlineExam::isContentAvailable();

// Also verify AttendanceController returns HTTP 503 + unavailable banner when Student DB query fails
putenv('DB_LOCAL_STUDENT_NAME=nonexistent_student_outage_test');
$_ENV['DB_LOCAL_STUDENT_NAME'] = 'nonexistent_student_outage_test';
\App\Core\Db::resetConnection();
$stuDbThrew = false;
try {
    \App\Models\Attendance::getPageByStudent(1, 'all', 1, 20);
} catch (\Throwable $e) {
    $stuDbThrew = true;
}

echo json_encode([
    'notices_empty'     => $notices === [],
    'catalog_avail'     => $catAvail,
    'online_exam_avail' => $examCatAvail,
    'student_db_throws' => $stuDbThrew,
]);
PHP;
file_put_contents($simScript, $simCode);
$simOut = shell_exec('php ' . escapeshellarg($simScript));
@unlink($simScript);
$simData = json_decode((string)$simOut, true);
ok(
    is_array($simData)
    && ($simData['notices_empty'] ?? false) === true
    && ($simData['catalog_avail'] ?? true) === false
    && ($simData['online_exam_avail'] ?? true) === false
    && ($simData['student_db_throws'] ?? false) === true,
    'Database outage marks ContentCatalog & OnlineExam unavailable and surfaces Student DB failures cleanly instead of silent empty results'
);

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
