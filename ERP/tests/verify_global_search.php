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
$suffix = bin2hex(random_bytes(4));
$otherEmail = "othersearch_{$suffix}@test.local";
$otherUserId = 0;
$otherStudentId = 0;
$otherCertId = 0;
$serverProc = null;

register_shutdown_function(static function () use ($studentDb, &$otherUserId, &$otherStudentId, &$otherCertId, &$serverProc): void {
    if (is_resource($serverProc)) {
        @proc_terminate($serverProc);
        @proc_close($serverProc);
    }
    try {
        if ($otherCertId > 0) {
            $studentDb->prepare('DELETE FROM certificates WHERE id = :id')->execute(['id' => $otherCertId]);
        }
        if ($otherStudentId > 0) {
            $studentDb->prepare('DELETE FROM students WHERE id = :id')->execute(['id' => $otherStudentId]);
        }
        if ($otherUserId > 0) {
            $studentDb->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $otherUserId]);
        }
        $studentDb->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE email = :e')
            ->execute(['e' => 'shantanu@erp.local']);
    } catch (\Throwable $e) {
        fwrite(STDERR, "Cleanup warning: " . $e->getMessage() . "\n");
    }
});

fwrite(STDOUT, "=== Running Global Portal Search Verification ===\n");

// Seed another student's private certificate to verify student scoping isolation
$classId = (int)$studentDb->query('SELECT id FROM classes ORDER BY id ASC LIMIT 1')->fetchColumn();
$studentDb->prepare("INSERT INTO users (email, username, full_name, password_hash, status) VALUES (:e, :u, 'Other Private Student', :p, 'active')")
    ->execute(['e' => $otherEmail, 'u' => 'other_' . $suffix, 'p' => password_hash('admin123', PASSWORD_DEFAULT)]);
$otherUserId = (int)$studentDb->lastInsertId();
$studentDb->prepare("INSERT INTO students (user_id, roll_no, class_id) VALUES (:uid, :r, :cid)")
    ->execute(['uid' => $otherUserId, 'r' => 'PRIV-' . strtoupper($suffix), 'cid' => $classId]);
$otherStudentId = (int)$studentDb->lastInsertId();
$privateCertToken = 'TOPSECRETPRIVATE-' . strtoupper($suffix);
$studentDb->prepare("INSERT INTO certificates (student_id, title, category, cert_code, issued_on, issued_by, status) VALUES (:sid, :t, 'course', :c, CURDATE(), 'Test', 'active')")
    ->execute(['sid' => $otherStudentId, 't' => 'Private Cert ' . $privateCertToken, 'c' => 'PRIVCODE-' . $suffix]);
$otherCertId = (int)$studentDb->lastInsertId();

$host = '127.0.0.1';
$port = 18092;
$baseUrl = "http://{$host}:{$port}";
$cmd = sprintf('php -S %s:%d -t %s', $host, $port, escapeshellarg(ROOT_PATH . '/public'));
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', sys_get_temp_dir() . "/erp_search_out_{$suffix}.log", 'w'],
    2 => ['file', sys_get_temp_dir() . "/erp_search_err_{$suffix}.log", 'w'],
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

// Unauthenticated guard (blocks with 401 JSON or 302 redirect to /login)
$unauth = $http('GET', '/student/search?q=cyber', [], ['Accept: application/json']);
ok(in_array($unauth['status'], [302, 401], true) && !str_contains($unauth['body'], 'Cybersecurity'), "Unauthenticated GET /student/search is blocked without leaking results (got {$unauth['status']})");

// Login as Shantanu
$lp = $http('GET', '/login');
preg_match('/name="_csrf"\s+value="([^"]+)"/', $lp['body'], $cm);
$loginRes = $http('POST', '/login', ['_csrf' => $cm[1] ?? '', 'identifier' => 'shantanu@erp.local', 'password' => 'admin123']);
ok($loginRes['status'] === 302, 'Student login succeeds');

// Layout renders active search bar elements
$dash = $http('GET', '/student/dashboard');
ok(
    $dash['status'] === 200
    && str_contains($dash['body'], 'id="globalPortalSearch"')
    && str_contains($dash['body'], 'id="globalSearchResults"')
    && str_contains($dash['body'], '/assets/js/app.js'),
    'Student layout includes wired global search bar input, dropdown container, and app.js'
);

$hasUrl = static function (array $results, string $needle): bool {
    foreach ($results as $r) {
        if (str_contains((string)($r['url'] ?? ''), $needle)) {
            return true;
        }
    }
    return false;
};

// Empty query returns Quick Jump portal sections
$qEmpty = json_decode($http('GET', '/student/search?q=')['body'], true);
ok(($qEmpty['success'] ?? false) === true && count($qEmpty['results'] ?? []) >= 8, 'Empty search returns Quick Jump portal directory');

// Feature & subsection navigation checks
$qPass = json_decode($http('GET', '/student/search?q=password')['body'], true);
ok($hasUrl($qPass['results'] ?? [], '/change-password'), 'Searching "password" matches /change-password subsection');

$qAbsent = json_decode($http('GET', '/student/search?q=absent')['body'], true);
ok($hasUrl($qAbsent['results'] ?? [], '/student/attendance?filter=absent'), 'Searching "absent" matches Attendance: Absent subsection');

$qUrgent = json_decode($http('GET', '/student/search?q=urgent')['body'], true);
ok($hasUrl($qUrgent['results'] ?? [], '/student/notices?filter=urgent'), 'Searching "urgent" matches Urgent Notices subsection');

$qVerify = json_decode($http('GET', '/student/search?q=authenticity')['body'], true);
ok($hasUrl($qVerify['results'] ?? [], '/verify-certificate'), 'Searching "authenticity" matches Verify Certificate Registry');

$qFees = json_decode($http('GET', '/student/search?q=tuition')['body'], true);
ok($hasUrl($qFees['results'] ?? [], '/student/fees'), 'Searching "tuition" matches Fees & Payments');

// Live DB & CMS record search checks
$qCyber = json_decode($http('GET', '/student/search?q=Cybersecurity')['body'], true);
ok($hasUrl($qCyber['results'] ?? [], '/student/curriculum?course=CYB-401'), 'Searching "Cybersecurity" returns live CYB-401 curriculum');

$qLinux = json_decode($http('GET', '/student/search?q=Linux')['body'], true);
ok($hasUrl($qLinux['results'] ?? [], '/student/curriculum/module?course=CYB-401'), 'Searching "Linux" deep-links straight into matching CYB-401 lesson workspace');

$qHostinger = json_decode($http('GET', '/student/search?q=Hostinger')['body'], true);
ok($hasUrl($qHostinger['results'] ?? [], '/student/openings?q=Hostinger'), 'Searching "Hostinger" returns matching career opening');

// Cross-student isolation check
$qPrivate = json_decode($http('GET', '/student/search?q=' . rawurlencode($privateCertToken))['body'], true);
ok(empty($qPrivate['results'] ?? []), 'Search strictly scopes certificates to logged-in student (no cross-student leakage)');

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
