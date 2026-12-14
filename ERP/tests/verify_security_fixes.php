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

use App\Controllers\Student\CertificateController;
use App\Controllers\Student\CourseController;
use App\Core\Database;
use App\Models\ContentCatalog;
use App\Services\CertificatePdfService;
use App\Services\QrMatrix;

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

// Locate first active student & user for HTTP tests
$stuRow = $studentDb->query(
    "SELECT s.id AS student_id, u.full_name, u.id AS user_id, u.email, c.department_id
     FROM students s
     JOIN users u ON u.id = s.user_id
     JOIN classes c ON c.id = s.class_id
     WHERE u.status = 'active'
     ORDER BY s.id ASC
     LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);

if (!$stuRow) {
    fwrite(STDERR, "[ABORT] No active student found in local groott_o1_student.\n");
    exit(1);
}

$studentId = (int)$stuRow['student_id'];
$userId = (int)$stuRow['user_id'];
$studentName = (string)$stuRow['full_name'];
$studentEmail = (string)$stuRow['email'];
$deptId = (int)($stuRow['department_id'] ?: 1);

$suffix = bin2hex(random_bytes(4));
$activeCode = 'CERT-SEC-ACT-' . strtoupper($suffix);
$revokedCode = 'CERT-SEC-REV-' . strtoupper($suffix);
$testCourseCode = 'SEC999';
$testCurId = 'cur-sec-' . $suffix;
$testModId = 'mod-sec-' . $suffix;
$testLessonId = 'lesson-sec-' . $suffix;
$resourceRelPath = 'sec_test_notes_' . $suffix . '.txt';
$resourceDir = ROOT_PATH . '/storage/resources/lessons';
$resourceAbsPath = $resourceDir . '/' . $resourceRelPath;
$createdResourceDir = false;

$createdIds = [
    'cert_active' => 0,
    'cert_revoked' => 0,
    'subject_id' => 0,
    'fee_id' => 0,
];
$serverProc = null;
$cookieFile = sys_get_temp_dir() . '/erp_sec_cookies_' . $suffix . '.txt';

register_shutdown_function(static function () use (
    $studentDb,
    $contentDb,
    &$createdIds,
    $studentId,
    $userId,
    $testCurId,
    $testModId,
    $testLessonId,
    $resourceAbsPath,
    $resourceDir,
    &$createdResourceDir,
    &$serverProc,
    $cookieFile
): void {
    if (is_resource($serverProc)) {
        @proc_terminate($serverProc);
        @proc_close($serverProc);
    }
    if (is_file($cookieFile)) {
        @unlink($cookieFile);
    }
    if (is_file($resourceAbsPath)) {
        @unlink($resourceAbsPath);
    }
    if ($createdResourceDir && is_dir($resourceDir)) {
        @rmdir($resourceDir);
    }
    try {
        if ($createdIds['subject_id'] > 0) {
            $studentDb->prepare('DELETE FROM student_enrollments WHERE student_id = :sid AND subject_id = :sub')
                ->execute(['sid' => $studentId, 'sub' => $createdIds['subject_id']]);
        }
        if ($createdIds['fee_id'] > 0) {
            $studentDb->prepare('DELETE FROM fee_payments WHERE fee_id = :fid')->execute(['fid' => $createdIds['fee_id']]);
            $studentDb->prepare('DELETE FROM fees WHERE id = :fid')->execute(['fid' => $createdIds['fee_id']]);
        }
        if ($createdIds['subject_id'] > 0) {
            $studentDb->prepare('DELETE FROM subjects WHERE id = :sub')->execute(['sub' => $createdIds['subject_id']]);
        }
        foreach (['cert_active', 'cert_revoked'] as $k) {
            if ($createdIds[$k] > 0) {
                $studentDb->prepare('DELETE FROM certificates WHERE id = :id')->execute(['id' => $createdIds[$k]]);
            }
        }
        $contentDb->prepare('DELETE FROM curriculum_lessons WHERE id = :id')->execute(['id' => $testLessonId]);
        $contentDb->prepare('DELETE FROM curriculum_modules WHERE id = :id')->execute(['id' => $testModId]);
        $contentDb->prepare('DELETE FROM curricula WHERE id = :id')->execute(['id' => $testCurId]);
        ContentCatalog::clearCache();
        $studentDb->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = :uid')
            ->execute(['uid' => $userId]);
    } catch (\Throwable $e) {
        fwrite(STDERR, "Cleanup warning: " . $e->getMessage() . "\n");
    }
});

fwrite(STDOUT, "=== Running Security & Feature Fixes Verification ===\n");

// ------------------------------------------------------------------
// 1. Unit checks: QrMatrix, CertificatePdfService, Path Confinement
// ------------------------------------------------------------------
$verifyUrl = 'http://127.0.0.1:18089/verify-certificate/' . rawurlencode($activeCode);
$qrSvg = QrMatrix::toSvg($verifyUrl, 120);
ok(str_contains($qrSvg, '<svg') && str_contains($qrSvg, '<path'), 'QrMatrix::toSvg() produces valid SVG markup');

$pdfBytes = CertificatePdfService::render([
    'cert_code' => $activeCode,
    'student_name' => $studentName,
    'title' => 'Security Audit Verification Certificate',
    'category' => 'course',
    'description' => 'Awarded for passing automated security verification checks.',
    'issued_on' => '2026-12-14',
    'issued_by' => 'Kalavanta Academy',
    'verify_url' => $verifyUrl,
]);
ok(str_starts_with($pdfBytes, '%PDF-1.4'), 'CertificatePdfService generates valid %PDF-1.4 header');
ok(str_ends_with(trim($pdfBytes), '%%EOF'), 'CertificatePdfService ends with %%EOF');
ok(str_contains($pdfBytes, $activeCode) && str_contains($pdfBytes, '/URI (' . $verifyUrl . ')'), 'PDF embeds certificate code and clickable /URI verification link');
ok(substr_count($pdfBytes, ' re f') > 50, 'PDF embeds vector QR code modules');

ok(CourseController::resolveLessonResourcePath('../.env') === null, 'resolveLessonResourcePath blocks ../ path traversal');
ok(CourseController::resolveLessonResourcePath('..\\..\\app\\Core\\Env.php') === null, 'resolveLessonResourcePath blocks backslash traversal');
ok(CourseController::resolveLessonResourcePath('nonexistent_resource_' . $suffix . '.pdf') === null, 'resolveLessonResourcePath returns null for missing files');

if (!is_dir($resourceDir)) {
    mkdir($resourceDir, 0775, true);
    $createdResourceDir = true;
}
$expectedResourceBody = "Kalavanta Study Notes Verification Payload {$suffix}\n";
file_put_contents($resourceAbsPath, $expectedResourceBody);
$resolved = CourseController::resolveLessonResourcePath($resourceRelPath);
ok($resolved !== null && realpath($resolved) === realpath($resourceAbsPath), 'resolveLessonResourcePath resolves legitimate file inside storage/resources/lessons');

// ------------------------------------------------------------------
// 2. Seed isolated test certificates, temp subject SEC999, temp lesson
// ------------------------------------------------------------------
$certStmt = $studentDb->prepare(
    'INSERT INTO certificates (student_id, title, description, category, cert_code, issued_on, issued_by, status)
     VALUES (:sid, :title, :desc, :cat, :code, :issued_on, :issued_by, :status)'
);
$certStmt->execute([
    'sid' => $studentId,
    'title' => 'Temp Active Cert',
    'desc' => 'Active certificate for verification suite',
    'cat' => 'course',
    'code' => $activeCode,
    'issued_on' => '2026-12-14',
    'issued_by' => 'Kalavanta Academy',
    'status' => 'active',
]);
$createdIds['cert_active'] = (int)$studentDb->lastInsertId();

$certStmt->execute([
    'sid' => $studentId,
    'title' => 'Temp Revoked Cert',
    'desc' => 'Revoked certificate for verification suite',
    'cat' => 'event',
    'code' => $revokedCode,
    'issued_on' => '2026-12-14',
    'issued_by' => 'Kalavanta Academy',
    'status' => 'revoked',
]);
$createdIds['cert_revoked'] = (int)$studentDb->lastInsertId();

$subStmt = $studentDb->prepare(
    'INSERT INTO subjects (department_id, code, name, credits, instructor_name, instructor_title)
     VALUES (:did, :code, :name, 3, :inst, :title)'
);
$subStmt->execute([
    'did' => $deptId,
    'code' => $testCourseCode,
    'name' => 'Security Enrollment Policy Verification',
    'inst' => 'Audit Verifier',
    'title' => 'Security Instructor',
]);
$createdIds['subject_id'] = (int)$studentDb->lastInsertId();

$contentDb->prepare(
    "INSERT INTO curricula (id, external_uid, code, title, description, level, duration_weeks, batch_timing, instructor_name, instructor_title, status)
     VALUES (:id, UUID(), :code, 'Security Policy Verification Course', 'Temp verification course', 'Intermediate', 4, 'Test', 'Audit Verifier', 'Security Instructor', 'published')"
)->execute(['id' => $testCurId, 'code' => $testCourseCode]);

$contentDb->prepare(
    "INSERT INTO curriculum_modules (id, external_uid, curriculum_id, title, subtitle, description, display_order, status)
     VALUES (:id, UUID(), :cid, 'Module 1', 'Test Module', 'Temp module', 1, 'published')"
)->execute(['id' => $testModId, 'cid' => $testCurId]);

$contentDb->prepare(
    "INSERT INTO curriculum_lessons (id, external_uid, module_id, title, duration, notes_file, display_order, status)
     VALUES (:id, UUID(), :mid, 'Temp Lesson With Notes', '15 min', :nf, 1, 'published')"
)->execute(['id' => $testLessonId, 'mid' => $testModId, 'nf' => $resourceRelPath]);

ContentCatalog::clearCache();

// ------------------------------------------------------------------
// 3. Start local built-in PHP HTTP server for end-to-end route tests
// ------------------------------------------------------------------
$host = '127.0.0.1';
$port = 18089;
$baseUrl = "http://{$host}:{$port}";
$cmd = sprintf('php -S %s:%d -t %s', $host, $port, escapeshellarg(ROOT_PATH . '/public'));
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', sys_get_temp_dir() . "/erp_http_out_{$suffix}.log", 'w'],
    2 => ['file', sys_get_temp_dir() . "/erp_http_err_{$suffix}.log", 'w'],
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
ok($ready, "Built-in PHP server starts cleanly on {$baseUrl}");
if (!$ready) {
    exit(1);
}

$cookies = [];
$http = static function (string $method, string $path, array $postData = [], array $headers = []) use ($baseUrl, &$cookies): array {
    $allHeaders = $headers;
    if ($cookies !== []) {
        $pairs = [];
        foreach ($cookies as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $allHeaders[] = 'Cookie: ' . implode('; ', $pairs);
    }
    $opts = [
        'http' => [
            'method' => $method,
            'follow_location' => 0,
            'max_redirects' => 0,
            'ignore_errors' => true,
            'timeout' => 15,
            'header' => implode("\r\n", $allHeaders),
        ],
    ];
    if ($method === 'POST') {
        if (!array_filter($allHeaders, static fn (string $h): bool => stripos($h, 'Content-Type:') === 0)) {
            $opts['http']['header'] = trim($opts['http']['header'] . "\r\nContent-Type: application/x-www-form-urlencoded");
        }
        $opts['http']['content'] = http_build_query($postData);
    }
    $ctx = stream_context_create($opts);
    $body = @file_get_contents($baseUrl . $path, false, $ctx);
    $rawHeaders = $http_response_header ?? [];
    $status = 0;
    $respHeaders = [];
    foreach ($rawHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $line, $m)) {
            $status = (int)$m[1];
            continue;
        }
        $parts = explode(':', $line, 2);
        if (count($parts) === 2) {
            $name = strtolower(trim($parts[0]));
            $val = trim($parts[1]);
            $respHeaders[$name] = $val;
            if ($name === 'set-cookie') {
                $cookieKv = explode(';', $val, 2)[0];
                $kv = explode('=', $cookieKv, 2);
                if (count($kv) === 2) {
                    $cookies[trim($kv[0])] = trim($kv[1]);
                }
            }
        }
    }
    return ['status' => $status, 'headers' => $respHeaders, 'body' => $body === false ? '' : $body];
};

// Public certificate verification endpoint tests (unauthenticated)
$pubActJson = $http('GET', '/verify-certificate/' . rawurlencode($activeCode) . '?format=json');
$actData = json_decode($pubActJson['body'], true);
ok($pubActJson['status'] === 200 && ($actData['valid'] ?? false) === true && ($actData['status'] ?? '') === 'active', 'Public GET /verify-certificate/{active}?format=json returns HTTP 200 & valid=true');

$pubActHtml = $http('GET', '/verify-certificate/' . rawurlencode($activeCode));
ok($pubActHtml['status'] === 200 && str_contains($pubActHtml['body'], $activeCode) && str_contains($pubActHtml['body'], 'Verified'), 'Public GET /verify-certificate/{active} renders verified HTML badge');

$pubRevJson = $http('GET', '/verify-certificate/' . rawurlencode($revokedCode) . '?format=json');
$revData = json_decode($pubRevJson['body'], true);
ok($pubRevJson['status'] === 200 && ($revData['valid'] ?? true) === false && ($revData['status'] ?? '') === 'revoked', 'Public GET /verify-certificate/{revoked}?format=json returns valid=false & status=revoked');

$pubMissingJson = $http('GET', '/verify-certificate/NONEXISTENT-CODE-999?format=json');
$missData = json_decode($pubMissingJson['body'], true);
ok($pubMissingJson['status'] === 404 && ($missData['valid'] ?? true) === false && ($missData['status'] ?? '') === 'not_found', 'Public GET /verify-certificate/{unknown}?format=json returns HTTP 404 & not_found');

// Unauthenticated download must redirect (not leak PDF)
$unauthDl = $http('GET', '/student/certificate/download?code=' . rawurlencode($activeCode));
ok($unauthDl['status'] === 302, 'Unauthenticated GET /student/certificate/download redirects to login');

// Authenticate student via /login + CSRF
$loginPage = $http('GET', '/login');
preg_match('/name="_csrf"\s+value="([^"]+)"/', $loginPage['body'], $csrfMatch);
$loginCsrf = $csrfMatch[1] ?? '';
ok($loginCsrf !== '', 'Login page issues CSRF token');

$loginRes = $http('POST', '/login', [
    '_csrf' => $loginCsrf,
    'identifier' => $studentEmail,
    'password' => 'admin123',
]);
ok($loginRes['status'] === 302 && str_contains($loginRes['headers']['location'] ?? '', '/student/'), 'Student authentication succeeds and redirects to portal');

// Authenticated certificate PDF download checks
$dlActive = $http('GET', '/student/certificate/download?code=' . rawurlencode($activeCode));
ok(
    $dlActive['status'] === 200
    && str_contains(strtolower($dlActive['headers']['content-type'] ?? ''), 'application/pdf')
    && str_starts_with($dlActive['body'], '%PDF-1.4'),
    'Authenticated GET /student/certificate/download?code={active} streams real PDF bytes'
);

$dlRevoked = $http('GET', '/student/certificate/download?code=' . rawurlencode($revokedCode));
ok($dlRevoked['status'] === 403 && !str_starts_with($dlRevoked['body'], '%PDF'), 'Authenticated GET /student/certificate/download blocks revoked certificate with HTTP 403');

// Certificate index renders real download URL & QR SVG
$certPage = $http('GET', '/student/certificate');
ok($certPage['status'] === 200 && str_contains($certPage['body'], '/student/certificate/download?code=') && str_contains($certPage['body'], 'Preview &amp; QR'), 'Certificate portal page exposes PDF download link and QR modal');

// Fetch authenticated CSRF from /student/curriculum
$curPage = $http('GET', '/student/curriculum');
preg_match('/name="csrf-token"\s+content="([^"]+)"/', $curPage['body'], $metaCsrf);
$csrf = $metaCsrf[1] ?? '';
if ($csrf === '') {
    preg_match('/name="_csrf"\s+value="([^"]+)"/', $curPage['body'], $inputCsrf);
    $csrf = $inputCsrf[1] ?? '';
}
ok($csrf !== '', 'Authenticated curriculum page exposes CSRF token');

// Relabel checks on curriculum & module workspace
ok(str_contains($curPage['body'], 'Open Learning Exercise') && str_contains($curPage['body'], 'Guided Learning Exercise'), 'curriculum.php labels exercise cleanly instead of fake Virtual Lab');
ok(!str_contains($curPage['body'], 'launchVirtualLabDemo') && !str_contains($curPage['body'], 'Live Command Terminal Syntax'), 'curriculum.php removed misleading Virtual Lab demo / terminal syntax claims');

// Lesson resource blocked before enrollment (403)
$dlUnenrolled = $http('GET', '/student/curriculum/resource?course=' . $testCourseCode . '&lesson=' . $testLessonId);
ok($dlUnenrolled['status'] === 403, 'GET /student/curriculum/resource rejects unenrolled student with HTTP 403');

// Fix #2A: Self-enrollment blocked when no fee exists
$buyNoFee = $http('POST', '/student/courses/buy', [
    '_csrf' => $csrf,
    'code' => $testCourseCode,
], ['Accept: application/json']);
$buyNoFeeJson = json_decode($buyNoFee['body'], true);
ok($buyNoFee['status'] === 402 && ($buyNoFeeJson['success'] ?? true) === false && ($buyNoFeeJson['requires_payment'] ?? false) === true, "POST /student/courses/buy rejects enrollment with HTTP 402 when no fee exists (got {$buyNoFee['status']}: " . substr($buyNoFee['body'], 0, 120) . ")");

$countStmt = $studentDb->prepare('SELECT COUNT(*) FROM student_enrollments WHERE student_id = :sid AND subject_id = :sub');
$countStmt->execute(['sid' => $studentId, 'sub' => $createdIds['subject_id']]);
ok((int)$countStmt->fetchColumn() === 0, 'No student_enrollments row created when unpaid');

// Fix #2B: Pending-verification payment still blocked (402)
$studentDb->prepare(
    "INSERT INTO fees (student_id, subject_id, title, amount, due_date, status)
     VALUES (:sid, :sub, 'Course Fee: SEC999', 4999.00, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'unpaid')"
)->execute(['sid' => $studentId, 'sub' => $createdIds['subject_id']]);
$createdIds['fee_id'] = (int)$studentDb->lastInsertId();

$studentDb->prepare(
    "INSERT INTO fee_payments (fee_id, amount, method, txn_ref, status)
     VALUES (:fid, 4999.00, 'UPI', 'TXN-PENDING-TEST', 'pending_verification')"
)->execute(['fid' => $createdIds['fee_id']]);

$buyPending = $http('POST', '/student/courses/buy', [
    '_csrf' => $csrf,
    'code' => $testCourseCode,
], ['Accept: application/json']);
$buyPendingJson = json_decode($buyPending['body'], true);
ok($buyPending['status'] === 402 && ($buyPendingJson['success'] ?? true) === false, "POST /student/courses/buy rejects unverified pending_verification payment with HTTP 402 (got {$buyPending['status']})");

// Fix #2C: Verified paid fee allows enrollment and records verified_fee_id
$studentDb->prepare("UPDATE fees SET status = 'paid' WHERE id = :fid")->execute(['fid' => $createdIds['fee_id']]);
$studentDb->prepare("UPDATE fee_payments SET status = 'verified', verified_by = 'Test Admin', verified_at = NOW() WHERE fee_id = :fid")->execute(['fid' => $createdIds['fee_id']]);

$buyPaid = $http('POST', '/student/courses/buy', [
    '_csrf' => $csrf,
    'code' => $testCourseCode,
], ['Accept: application/json']);
$buyPaidJson = json_decode($buyPaid['body'], true);
ok($buyPaid['status'] === 200 && ($buyPaidJson['success'] ?? false) === true, "POST /student/courses/buy succeeds after verified fee payment (got {$buyPaid['status']}: " . substr($buyPaid['body'], 0, 120) . ")");

$enrVerify = $studentDb->prepare('SELECT verified_fee_id, status FROM student_enrollments WHERE student_id = :sid AND subject_id = :sub');
$enrVerify->execute(['sid' => $studentId, 'sub' => $createdIds['subject_id']]);
$enrRow = $enrVerify->fetch(PDO::FETCH_ASSOC);
ok($enrRow && (int)$enrRow['verified_fee_id'] === $createdIds['fee_id'] && $enrRow['status'] === 'enrolled', 'Enrollment records verified_fee_id matching verified paid fee invoice');

// Fix #3: Lesson resource allowed once enrolled + Workspace page labels checked
$dlEnrolled = $http('GET', '/student/curriculum/resource?course=' . $testCourseCode . '&lesson=' . $testLessonId);
ok(
    $dlEnrolled['status'] === 200
    && strtolower($dlEnrolled['headers']['x-content-type-options'] ?? '') === 'nosniff'
    && $dlEnrolled['body'] === $expectedResourceBody,
    "GET /student/curriculum/resource serves protected file bytes to enrolled student with nosniff header (got {$dlEnrolled['status']}: " . substr($dlEnrolled['body'], 0, 120) . ")"
);

$wsPage = $http('GET', '/student/curriculum/module?course=' . $testCourseCode . '&module=1&lesson=' . $testLessonId);
$hasRoute = str_contains($wsPage['body'], '/student/curriculum/resource')
    || str_contains($wsPage['body'], '\/student\/curriculum\/resource');
ok(
    $wsPage['status'] === 200
    && str_contains($wsPage['body'], 'Reference Command Guide (Static Syntax)')
    && str_contains($wsPage['body'], 'Guided Learning Exercise')
    && $hasRoute,
    "module_workspace.php renders static syntax disclaimer, Guided Learning Exercise, and real resource route (status={$wsPage['status']}, hasStatic=" . (str_contains($wsPage['body'], 'Reference Command Guide (Static Syntax)') ? '1' : '0') . ", hasGuide=" . (str_contains($wsPage['body'], 'Guided Learning Exercise') ? '1' : '0') . ", hasRoute=" . ($hasRoute ? '1' : '0') . ")"
);

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
