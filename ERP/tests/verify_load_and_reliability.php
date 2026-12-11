#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Production Reliability, Security, Migration & Concurrent Student Load Test Suite
 *
 * Usage:
 *   php tests/verify_load_and_reliability.php
 */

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
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\StudentMiddleware;
use App\Models\Attendance;
use App\Models\ContentCatalog;
use App\Models\Fee;
use App\Models\Mark;
use App\Models\OnlineExam;
use App\Models\Student;
use App\Services\Logger;

// ------------------------------------------------------------
// Worker mode for parallel race/load assertions via proc_open
// ------------------------------------------------------------
if (isset($argv[1]) && str_starts_with($argv[1], '--worker=')) {
    $mode = substr($argv[1], 9);
    $arg1 = $argv[2] ?? '';
    $arg2 = $argv[3] ?? '';

    if ($mode === 'exam_start') {
        $examId = (int)$arg1;
        $studentId = (int)$arg2;
        $exam = OnlineExam::findById($examId, true);
        if (!$exam) {
            echo json_encode(['ok' => false, 'err' => 'exam_not_found']) . "\n";
            exit(1);
        }
        try {
            $att = OnlineExam::startAttempt($exam, $studentId);
            echo json_encode(['ok' => true, 'attempt_id' => (int)($att['id'] ?? 0)]) . "\n";
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'err' => $e->getMessage()]) . "\n";
        }
        exit(0);
    }

    if ($mode === 'fee_pay') {
        $feeId = (int)$arg1;
        $amount = (float)$arg2;
        $ref = 'RACE-' . getmypid() . '-' . bin2hex(random_bytes(3));
        try {
            $payId = Fee::submitPendingPayment($feeId, $amount, 'UPI', $ref, 'Concurrency race check');
            echo json_encode(['ok' => true, 'payment_id' => $payId]) . "\n";
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'code' => $e->getCode(), 'err' => $e->getMessage()]) . "\n";
        }
        exit(0);
    }

    if ($mode === 'exam_finalize') {
        $attemptId = (int)$arg1;
        $studentId = (int)$arg2;
        $att = OnlineExam::findAttemptForStudent($attemptId, $studentId);
        if (!$att) {
            echo json_encode(['ok' => false, 'err' => 'attempt_not_found']) . "\n";
            exit(1);
        }
        $exam = OnlineExam::findById((int)$att['exam_id'], true) ?? OnlineExam::buildExamFallbackFromAttempt($att);
        $final = OnlineExam::finalizeAttempt($exam, $att, ['1' => 'B'], 'submitted', 0);
        echo json_encode([
            'ok'     => true,
            'status' => $final['status'] ?? null,
            'score'  => $final['score'] ?? null,
        ]) . "\n";
        exit(0);
    }

    if ($mode === 'student_read') {
        $studentId = (int)$arg1;
        $t0 = microtime(true);
        $a = Attendance::getStudentStats($studentId);
        $m = Mark::getByStudent($studentId);
        $f = Fee::getByStudent($studentId);
        $c = ContentCatalog::getCurriculaByCode();
        $o = OnlineExam::getForStudent($studentId);
        $ms = round((microtime(true) - $t0) * 1000, 1);
        echo json_encode([
            'ok'        => (is_array($a) && is_array($m) && is_array($f) && count($c) > 0 && count($o) > 0),
            'latencyMs' => $ms,
        ]) . "\n";
        exit(0);
    }

    exit(2);
}

// ------------------------------------------------------------
// Orchestrator
// ------------------------------------------------------------
$passed = 0;
$failed = 0;

function check(bool $cond, string $label): void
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

function runParallelWorkers(string $mode, array $workerArgsList): array
{
    $procs = [];
    $phpBin = PHP_BINARY;
    $script = __FILE__;

    foreach ($workerArgsList as $i => $extraArgs) {
        $cmdArgs = array_merge([$phpBin, $script, '--worker=' . $mode], array_map('strval', $extraArgs));
        $desc = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmdArgs, $desc, $pipes, ROOT_PATH);
        if (is_resource($proc)) {
            fclose($pipes[0]);
            $procs[$i] = ['proc' => $proc, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
        }
    }

    $results = [];
    foreach ($procs as $i => $p) {
        $out = stream_get_contents($p['stdout']);
        $err = stream_get_contents($p['stderr']);
        fclose($p['stdout']);
        fclose($p['stderr']);
        $code = proc_close($p['proc']);
        $decoded = json_decode(trim((string)$out), true);
        $results[$i] = [
            'exit'   => $code,
            'stdout' => trim((string)$out),
            'stderr' => trim((string)$err),
            'json'   => is_array($decoded) ? $decoded : null,
        ];
    }
    return $results;
}

fwrite(STDOUT, "=== Kalavanta Production Reliability, Integrity & Load Suite ===\n\n");

$sdb = Db::student();
$cdb = Db::content();

// 1. Schema, Collations, FKs, UIDs & Runtime DDL Removal
fwrite(STDOUT, "[1/5] Database Integrity, Collations & Migrations\n");

$nonUniStudent = (int)$sdb->query("
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
      AND TABLE_COLLATION != 'utf8mb4_unicode_ci'
")->fetchColumn();
$nonUniContent = (int)$cdb->query("
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
      AND TABLE_COLLATION != 'utf8mb4_unicode_ci'
")->fetchColumn();
check($nonUniStudent === 0, 'All Student DB tables use utf8mb4_unicode_ci');
check($nonUniContent === 0, 'All Content DB tables use utf8mb4_unicode_ci');

$legacyExists = (int)$sdb->query("
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN ('job_openings', 'student_projects', 'student_attendance')
")->fetchColumn();
check($legacyExists === 0, 'Deprecated duplicate student tables removed');

$contentFks = $cdb->query("
    SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY'
")->fetchAll(PDO::FETCH_COLUMN);
check(in_array('fk_cm_curriculum', $contentFks, true), 'Content FK fk_cm_curriculum enforced');
check(in_array('fk_cl_module', $contentFks, true), 'Content FK fk_cl_module enforced');
check(in_array('fk_assign_curriculum', $contentFks, true), 'Content FK fk_assign_curriculum enforced');
check(in_array('fk_oeq_exam', $contentFks, true), 'Content FK fk_oeq_exam enforced');

$nullUidCount = (int)$cdb->query("
    SELECT (SELECT COUNT(*) FROM curricula WHERE external_uid IS NULL)
         + (SELECT COUNT(*) FROM assignments WHERE external_uid IS NULL)
         + (SELECT COUNT(*) FROM online_exams WHERE external_uid IS NULL)
         + (SELECT COUNT(*) FROM career_openings WHERE external_uid IS NULL)
         + (SELECT COUNT(*) FROM company_projects WHERE external_uid IS NULL)
")->fetchColumn();
check($nullUidCount === 0, 'All core Content tables have non-null UUID external_uid values');

check(!method_exists(OnlineExam::class, 'ensureReady'), 'OnlineExam::ensureReady() runtime DDL removed');

// Cross-DB collation check that previously threw SQLSTATE 1267
$colJoinCount = (int)$cdb->query("
    SELECT COUNT(*) FROM online_exams e
    JOIN curricula c ON c.id = e.curriculum_id
")->fetchColumn();
check($colJoinCount >= 1, 'Content online_exams <-> curricula JOIN succeeds with unified collation');

$oeqFkRows = $cdb->query("
    SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'online_exam_questions'
      AND COLUMN_NAME = 'exam_id'
      AND REFERENCED_TABLE_NAME = 'online_exams'
")->fetchAll(PDO::FETCH_COLUMN);
check(count($oeqFkRows) === 1 && $oeqFkRows[0] === 'fk_oeq_exam', 'online_exam_questions.exam_id has strictly 1 FK (fk_oeq_exam, no duplicates)');

$unbackfilledCount = (int)$sdb->query("
    SELECT (SELECT COUNT(*) FROM student_enrollments WHERE content_uid IS NULL OR course_title_snapshot IS NULL)
         + (SELECT COUNT(*) FROM student_lesson_progress WHERE content_uid IS NULL)
         + (SELECT COUNT(*) FROM assessment_submissions WHERE content_uid IS NULL OR assignment_title_snapshot IS NULL)
         + (SELECT COUNT(*) FROM online_exam_attempts WHERE content_uid IS NULL OR exam_title_snapshot IS NULL OR questions_snapshot_json IS NULL)
")->fetchColumn();
check($unbackfilledCount === 0, 'All student enrollments, lesson progress, submissions & exam attempts backfilled with content_uid & snapshots');

$prevS = getenv('EDULMS_STUDENT_DB_HOST');
$prevSu = getenv('EDULMS_STUDENT_DB_USER');
$prevC = getenv('EDULMS_CONTENT_DB_HOST');
$prevHostHdr = $_SERVER['HTTP_HOST'] ?? null;
putenv('EDULMS_STUDENT_DB_HOST=db.remote.example.com');
putenv('EDULMS_STUDENT_DB_USER=remote_user');
putenv('EDULMS_CONTENT_DB_HOST=db-content.remote.example.com');
$_SERVER['HTTP_HOST'] = 'students.groott.online';
$dbCfg = require ROOT_PATH . '/config/database.php';
$remoteStudentOpts = Db::buildPdoOptions($dbCfg['targets']['remote']['student'], $dbCfg['options']);
$remoteContentOpts = Db::buildPdoOptions($dbCfg['targets']['remote']['content'], $dbCfg['options']);
$localStudentOpts  = Db::buildPdoOptions($dbCfg['targets']['local']['student'], $dbCfg['options']);
$resolvedProdTarget = $dbCfg['target'];
if ($prevHostHdr === null) {
    unset($_SERVER['HTTP_HOST']);
} else {
    $_SERVER['HTTP_HOST'] = $prevHostHdr;
}
putenv($prevS === false ? 'EDULMS_STUDENT_DB_HOST' : 'EDULMS_STUDENT_DB_HOST=' . $prevS);
putenv($prevSu === false ? 'EDULMS_STUDENT_DB_USER' : 'EDULMS_STUDENT_DB_USER=' . $prevSu);
putenv($prevC === false ? 'EDULMS_CONTENT_DB_HOST' : 'EDULMS_CONTENT_DB_HOST=' . $prevC);
check(
    $resolvedProdTarget === 'remote'
    && !empty($dbCfg['targets']['remote']['student']['ssl']['enabled'])
    && !empty($dbCfg['targets']['remote']['content']['ssl']['enabled'])
    && isset($remoteStudentOpts[PDO::MYSQL_ATTR_SSL_CIPHER], $remoteContentOpts[PDO::MYSQL_ATTR_SSL_CIPHER])
    && isset($remoteStudentOpts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT], $remoteContentOpts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT])
    && !isset($localStudentOpts[PDO::MYSQL_ATTR_SSL_CIPHER]),
    'Production host forces remote target cleanly and configures PDO TLS/SSL options while local target stays isolated'
);

// 2. Security, Redaction, Pagination & Caching
fwrite(STDOUT, "\n[2/5] Logging, Redaction, Caching & Pagination\n");
Logger::security('test.redaction_check', ['password' => 'SuperSecret123', '_csrf' => 'abc', 'safe' => 'ok']);
$secLogPath = ROOT_PATH . '/storage/logs/security.log';
$secLines = is_file($secLogPath) ? file($secLogPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
$lastSec = $secLines ? json_decode((string)end($secLines), true) : [];
check(
    is_array($lastSec)
    && ($lastSec['context']['password'] ?? '') === '[REDACTED]'
    && ($lastSec['context']['_csrf'] ?? '') === '[REDACTED]'
    && ($lastSec['context']['safe'] ?? '') === 'ok',
    'Structured security log writes JSON and redacts sensitive fields'
);

ContentCatalog::clearCache();
$c1 = ContentCatalog::getCurriculaByCode();
$c2 = ContentCatalog::getCurriculaByCode();
check(count($c1) === 4 && count($c2) === 4, 'ContentCatalog loads 4 courses cleanly with caching');

$pg = Paginator::paginate(range(1, 35), 2, 12);
check($pg['total'] === 35 && count($pg['items']) === 12 && $pg['from'] === 13 && $pg['to'] === 24 && $pg['total_pages'] === 3, 'Paginator slices items and page ranges accurately');

// Test snapshot fallback reconstruction when Content row absent
$snapAttempt = [
    'exam_id' => 999999,
    'content_uid' => '11111111-1111-4111-8111-111111111111',
    'exam_code_snapshot' => 'EX-ARCH-01',
    'exam_title_snapshot' => 'Archived Assessment Snapshot',
    'course_code_snapshot' => 'CYB-401',
    'passing_marks_snapshot' => 20,
    'duration_minutes_snapshot' => 30,
    'total_marks' => 50,
    'questions_snapshot_json' => json_encode([['id' => 1, 'question_order' => 1, 'question_text' => 'Q1?', 'options' => [['key' => 'A', 'text' => 'Ans']], 'marks' => 10, 'correct_option' => 'A', 'explanation' => 'Exp']]),
];
$fbExam = OnlineExam::buildExamFallbackFromAttempt($snapAttempt);
$fbQsMasked = OnlineExam::getQuestionsForAttempt($snapAttempt, false);
check(
    $fbExam['title'] === 'Archived Assessment Snapshot' && count($fbQsMasked) === 1 && !isset($fbQsMasked[0]['correct_option']),
    'Exam snapshot fallback hides answers in runner mode and recovers archived exams'
);

// 3. Concurrent Online Exam Start Race Test (8 parallel workers)
fwrite(STDOUT, "\n[3/5] Concurrent Online Exam Start & Finalize Race Tests\n");
$studentId = (int)$sdb->query('SELECT id FROM students ORDER BY id ASC LIMIT 1')->fetchColumn();
$targetExamId = (int)$cdb->query("SELECT id FROM online_exams WHERE code = 'EX-DSC402-ML' LIMIT 1")->fetchColumn();
$sdb->prepare('DELETE FROM online_exam_attempts WHERE exam_id = :eid AND student_id = :sid')
    ->execute(['eid' => $targetExamId, 'sid' => $studentId]);

$startResults = runParallelWorkers('exam_start', array_fill(0, 8, [$targetExamId, $studentId]));
$returnedIds = array_values(array_filter(array_map(static fn($r) => $r['json']['attempt_id'] ?? null, $startResults)));
$rowCountAfterStart = (int)$sdb->query("SELECT COUNT(*) FROM online_exam_attempts WHERE exam_id = {$targetExamId} AND student_id = {$studentId}")->fetchColumn();
check(
    $rowCountAfterStart === 1 && count($returnedIds) === 8 && count(array_unique($returnedIds)) === 1,
    "8 concurrent exam start requests converged onto 1 locked attempt row (attempt_id={$rowCountAfterStart} row)"
);

// 4. Concurrent Finalize Race Test (5 parallel workers finalizing same attempt)
$raceAttemptId = (int)$returnedIds[0];
$finResults = runParallelWorkers('exam_finalize', array_fill(0, 5, [$raceAttemptId, $studentId]));
$finStatuses = array_unique(array_filter(array_map(static fn($r) => $r['json']['status'] ?? null, $finResults)));
check(
    count($finResults) === 5 && count($finStatuses) === 1 && $finStatuses[0] === 'submitted',
    '5 concurrent exam finalize requests idempotently yield single submitted state'
);
$sdb->prepare('DELETE FROM online_exam_attempts WHERE id = :id')->execute(['id' => $raceAttemptId]);

// 5. Concurrent Fee Overpayment Lock Test (6 parallel workers racing ₹60 each against ₹100 invoice)
fwrite(STDOUT, "\n[4/5] Concurrent Fee Payment Locking Race Test\n");
$sdb->prepare("INSERT INTO fees (student_id, title, amount, due_date, status) VALUES (:sid, 'Concurrency Race Fee', 100.00, CURDATE(), 'unpaid')")
    ->execute(['sid' => $studentId]);
$raceFeeId = (int)$sdb->lastInsertId();

$feeResults = runParallelWorkers('fee_pay', array_fill(0, 6, [$raceFeeId, 60.00]));
$okPays = array_filter($feeResults, static fn($r) => !empty($r['json']['ok']));
$rejectedPays = array_filter($feeResults, static fn($r) => isset($r['json']['ok']) && $r['json']['ok'] === false);
$sumInserted = (float)$sdb->query("SELECT COALESCE(SUM(amount), 0) FROM fee_payments WHERE fee_id = {$raceFeeId}")->fetchColumn();
check(
    count($okPays) === 1 && count($rejectedPays) === 5 && abs($sumInserted - 60.00) < 0.01,
    "6 concurrent ₹60 payments against ₹100 fee: 1 accepted, 5 blocked, total pending=₹{$sumInserted}"
);
$sdb->prepare('DELETE FROM fees WHERE id = :id')->execute(['id' => $raceFeeId]);

// 6. Parallel Read Load Benchmark (16 concurrent student requests)
fwrite(STDOUT, "\n[5/5] Parallel Read Load Test (16 Concurrent Workers)\n");
$loadT0 = microtime(true);
$loadResults = runParallelWorkers('student_read', array_fill(0, 16, [$studentId]));
$wallMs = round((microtime(true) - $loadT0) * 1000, 1);
$allOk = count($loadResults) === 16 && count(array_filter($loadResults, static fn($r) => !empty($r['json']['ok']))) === 16;
$latencies = array_map(static fn($r) => (float)($r['json']['latencyMs'] ?? 0), $loadResults);
$maxLat = $latencies ? max($latencies) : 0;
check($allOk, "All 16 parallel student dashboard/exam read workers succeeded (wall={$wallMs}ms, max_worker={$maxLat}ms)");

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
