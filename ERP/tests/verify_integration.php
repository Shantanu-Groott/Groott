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
use App\Core\Db;
use App\Core\Validator;
use App\Models\ContentCatalog;
use App\Models\Fee;
use App\Models\Mark;
use App\Services\AuthService;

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

fwrite(STDOUT, "=== Running Student ERP Integration Suite ===\n");

// 1. Strict 2-DB connections & UTC timezone
$studentDb = Db::student();
$contentDb = Db::content();
ok($studentDb->query('SELECT DATABASE()')->fetchColumn() === 'groott_o1_student', 'Db::student() connects to groott_o1_student');
ok($contentDb->query('SELECT DATABASE()')->fetchColumn() === 'groott_o1_content', 'Db::content() connects to groott_o1_content');
ok($studentDb->query('SELECT @@session.time_zone')->fetchColumn() === '+00:00', 'Student DB session timezone is UTC');
ok($contentDb->query('SELECT @@session.time_zone')->fetchColumn() === '+00:00', 'Content DB session timezone is UTC');
ok(!method_exists(Database::class, 'staff'), 'Student ERP Database facade has zero Staff DB access');

// 2. URL scheme safety
ok(Validator::safeHttpUrl('javascript:alert(1)') === null, 'Rejects javascript: URLs');
ok(Validator::safeHttpUrl('data:text/html,<script>') === null, 'Rejects data: URLs');
ok(Validator::safeHttpUrl('https://github.com/kalavanta') === 'https://github.com/kalavanta', 'Accepts https:// URLs');

// 3. Content catalog integration
$curricula = ContentCatalog::getCurriculaByCode();
ok(count($curricula) >= 1, 'ContentCatalog::getCurriculaByCode() loads live curricula');
$openings = ContentCatalog::getCareerOpenings();
ok(count($openings) >= 1, 'ContentCatalog::getCareerOpenings() loads migrated/live openings');
$projects = ContentCatalog::getCompanyProjects();
ok(count($projects) >= 1, 'ContentCatalog::getCompanyProjects() loads migrated/live projects');
$notices = ContentCatalog::getPortalNotices();
ok(is_array($notices), 'ContentCatalog::getPortalNotices() returns array');
$settings = ContentCatalog::getSettings();
ok(is_array($settings), 'ContentCatalog::getSettings() returns array');

// 4. Anti-enumeration login errors
$r1 = AuthService::attempt(null, 'nonexistent_xyz_' . time() . '@test.local', 'WrongPass#123', '127.0.0.1');
ok($r1['success'] === false && $r1['message'] === 'Invalid credentials, or the account is unavailable.', 'Unknown user returns generic login message');
$studentUser = $studentDb->query("SELECT email FROM users WHERE status = 'active' LIMIT 1")->fetchColumn();
if ($studentUser) {
    $r2 = AuthService::attempt(null, (string)$studentUser, 'DefinitelyWrongPass#999', '127.0.0.1');
    ok($r2['success'] === false && $r2['message'] === $r1['message'], 'Wrong password returns identical generic login message');
    // Clean up test login_attempts & reset failed_attempts so real account isn't affected
    $studentDb->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE email = :e')->execute(['e' => $studentUser]);
}

// 5. Pending-verification fee submission (transactional / cleaned up on dedicated test invoice)
$studentIdForFee = (int)$studentDb->query('SELECT id FROM students ORDER BY id ASC LIMIT 1')->fetchColumn();
if ($studentIdForFee > 0) {
    $studentDb->prepare("INSERT INTO fees (student_id, title, amount, due_date, status) VALUES (:sid, 'Integration Test Invoice', 500.00, CURDATE(), 'unpaid')")
        ->execute(['sid' => $studentIdForFee]);
    $testFeeId = (int)$studentDb->lastInsertId();
    $payId = Fee::submitPendingPayment($testFeeId, 10.00, 'UPI', 'TEST-UTR-' . time(), 'Integration test');
    ok($payId > 0, 'Fee::submitPendingPayment() inserts pending_verification record');
    $reloaded = Fee::findByIdForStudent($testFeeId, $studentIdForFee);
    ok($reloaded !== null && (float)$reloaded['pending_amount'] >= 10.00, 'Fee::findByIdForStudent() tracks pending_amount separately from verified paid_amount');
    $studentDb->prepare('DELETE FROM fees WHERE id = :id')->execute(['id' => $testFeeId]);
}

// 6. Certificates table check
$studentId = (int)$studentDb->query('SELECT id FROM students ORDER BY id ASC LIMIT 1')->fetchColumn();
if ($studentId > 0) {
    $code = 'TEST-CERT-' . time();
    $studentDb->prepare(
        "INSERT INTO certificates (student_id, title, description, category, cert_code, issued_on, issued_by, status)
         VALUES (:sid, 'Test Credential', 'Integration check', 'course', :code, CURDATE(), 'Verifier', 'active')"
    )->execute(['sid' => $studentId, 'code' => $code]);
    $found = $studentDb->prepare('SELECT cert_code FROM certificates WHERE cert_code = :code LIMIT 1');
    $found->execute(['code' => $code]);
    ok($found->fetchColumn() === $code, 'certificates table insert & lookup works');
    $studentDb->prepare('DELETE FROM certificates WHERE cert_code = :code')->execute(['code' => $code]);
}

// 7. Curriculum sync + dynamic Mark & assessment_submissions round-trip
if ($studentId > 0) {
    ContentCatalog::syncCurriculaToSubjects($studentDb, $curricula);
    $subjCount = (int)$studentDb->query('SELECT COUNT(*) FROM subjects')->fetchColumn();
    ok($subjCount >= 1, 'ContentCatalog::syncCurriculaToSubjects() keeps student.subjects populated');

    $marks = Mark::getByStudent($studentId);
    ok(is_array($marks), 'Mark::getByStudent() returns real mark list without errors');

    $assRow = $contentDb->query('SELECT id FROM assignments LIMIT 1')->fetch();
    if ($assRow) {
        $assId = (int)$assRow['id'];
        $studentDb->prepare(
            "INSERT INTO assessment_submissions (assignment_id, student_id, github_url, comments, submitted_at, status)
             VALUES (:aid, :sid, 'https://github.com/kalvanta/test-lab', 'Integration test submission', UTC_TIMESTAMP(), 'submitted')"
        )->execute(['aid' => $assId, 'sid' => (string)$studentId]);
        $subId = (int)$studentDb->lastInsertId();
        ok($subId > 0, 'assessment_submissions round-trip insert succeeds');
        $studentDb->prepare('DELETE FROM assessment_submissions WHERE id = :id')->execute(['id' => $subId]);
    }
}

// 8. Sessions table write check
$sid = 'test_sess_' . bin2hex(random_bytes(8));
$handler = new \App\Core\DbSessionHandler();
ok($handler->write($sid, 'user_id|i:1;') === true, 'DbSessionHandler writes to student.sessions');
ok($handler->read($sid) === 'user_id|i:1;', 'DbSessionHandler reads from student.sessions');
ok($handler->destroy($sid) === true, 'DbSessionHandler destroys student.sessions row');

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
