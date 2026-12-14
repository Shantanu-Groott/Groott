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

use App\Controllers\Student\AssignmentController;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Attendance;
use App\Models\ContentCatalog;
use App\Services\CertificatePdfService;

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
$tempEmail = "intg_{$suffix}@test.local";
$tempUserId = 0;
$tempStudentId = 0;
$tempAssignId = 'assign-intg-' . $suffix;
$uploadDir = ROOT_PATH . '/storage/uploads/assignments';
$tmpSrcFiles = [];

register_shutdown_function(static function () use (
    $studentDb,
    $contentDb,
    &$tempUserId,
    &$tempStudentId,
    $tempAssignId,
    $uploadDir,
    &$tmpSrcFiles
): void {
    foreach ($tmpSrcFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    try {
        $contentDb->prepare('DELETE FROM assignments WHERE id = :id')->execute(['id' => $tempAssignId]);
        ContentCatalog::clearCache();
        if ($tempStudentId > 0) {
            $stuDir = $uploadDir . '/' . $tempStudentId;
            if (is_dir($stuDir)) {
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($stuDir, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($it as $item) {
                    $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
                }
                @rmdir($stuDir);
            }
            $studentDb->prepare('DELETE FROM assessment_submissions WHERE student_id = :sid')->execute(['sid' => $tempStudentId]);
            $studentDb->prepare('DELETE FROM attendance WHERE student_id = :sid')->execute(['sid' => $tempStudentId]);
            $studentDb->prepare('DELETE FROM student_enrollments WHERE student_id = :sid')->execute(['sid' => $tempStudentId]);
            $studentDb->prepare('DELETE FROM students WHERE id = :sid')->execute(['sid' => $tempStudentId]);
        }
        if ($tempUserId > 0) {
            $studentDb->prepare('DELETE FROM audit_logs WHERE user_id = :uid')->execute(['uid' => $tempUserId]);
            $studentDb->prepare('DELETE FROM users WHERE id = :uid')->execute(['uid' => $tempUserId]);
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, "Cleanup warning: " . $e->getMessage() . "\n");
    }
});

fwrite(STDOUT, "=== Running Upload Atomicity & Attendance Integrity Verification ===\n");

// ------------------------------------------------------------------
// 1. Seed isolated student, CYB-401 enrollment, & test assignment
// ------------------------------------------------------------------
$classId = (int)$studentDb->query('SELECT id FROM classes ORDER BY id ASC LIMIT 1')->fetchColumn();
$cybSubId = (int)$studentDb->query("SELECT id FROM subjects WHERE UPPER(code) = 'CYB-401' LIMIT 1")->fetchColumn();

$studentDb->prepare("INSERT INTO users (email, username, full_name, password_hash, status) VALUES (:e, :u, 'Integrity Student', :p, 'active')")
    ->execute(['e' => $tempEmail, 'u' => 'intg_' . $suffix, 'p' => password_hash('admin123', PASSWORD_DEFAULT)]);
$tempUserId = (int)$studentDb->lastInsertId();

$studentDb->prepare("INSERT INTO students (user_id, roll_no, class_id) VALUES (:uid, :r, :cid)")
    ->execute(['uid' => $tempUserId, 'r' => 'INTG-' . strtoupper($suffix), 'cid' => $classId]);
$tempStudentId = (int)$studentDb->lastInsertId();

$studentDb->prepare("INSERT INTO student_enrollments (student_id, subject_id, status, progress_pct) VALUES (:sid, :sub, 'enrolled', 0)")
    ->execute(['sid' => $tempStudentId, 'sub' => $cybSubId]);

$curCybId = (string)$contentDb->query("SELECT id FROM curricula WHERE UPPER(code) = 'CYB-401' LIMIT 1")->fetchColumn();
$contentDb->prepare(
    "INSERT INTO assignments (id, external_uid, course_id, title, module_title, instructions, due_date, max_score, submission_mode, status)
     VALUES (:id, UUID(), :cid, 'Upload Atomicity Assignment', 'Module 1', 'Upload test PDF', CURDATE(), 100, 'file', 'published')"
)->execute(['id' => $tempAssignId, 'cid' => $curCybId]);
ContentCatalog::clearCache();

// ------------------------------------------------------------------
// 2. Test AssignmentController atomic file replacement
// ------------------------------------------------------------------
final class TestableAssignmentController extends AssignmentController
{
    public bool $failMove = false;

    protected function storeUploadedTempFile(string $tmpName, string $stagedDest): bool
    {
        if ($this->failMove) {
            return false;
        }
        return copy($tmpName, $stagedDest);
    }
}

final class CapturingResponse extends Response
{
    public int $capturedStatus = 200;
    public array $capturedJson = [];

    public function setStatusCode(int $code): self
    {
        $this->capturedStatus = $code;
        return $this;
    }

    public function json(array $data, int $status = 200): void
    {
        $this->capturedStatus = $status;
        $this->capturedJson = $data;
    }
}

Session::set('user_id', $tempUserId);
Session::set('user_name', 'Integrity Student');
Session::set('user_email', $tempEmail);
$csrfToken = Csrf::token();

$makePdf = static function (string $label) use (&$tmpSrcFiles): string {
    $path = tempnam(sys_get_temp_dir(), 'erp_pdf_');
    file_put_contents($path, CertificatePdfService::render([
        'student_name' => 'Integrity Student',
        'title'        => 'Assignment Submission Payload',
        'description'  => $label,
        'cert_code'    => $label,
        'issued_on'    => '2026-12-14',
    ]));
    $tmpSrcFiles[] = $path;
    return $path;
};

$invokeSubmit = static function (TestableAssignmentController $ctrl, string $assignId, string $uploadName, string $tmpPath) use ($csrfToken): CapturingResponse {
    $_POST = [
        '_csrf'         => $csrfToken,
        'assignment_id' => $assignId,
        'comments'      => 'Submission test',
    ];
    $_FILES = [
        'submission_file' => [
            'name'     => $uploadName,
            'type'     => 'application/pdf',
            'tmp_name' => $tmpPath,
            'error'    => UPLOAD_ERR_OK,
            'size'     => (int)filesize($tmpPath),
        ],
    ];
    $req = new Request();
    $res = new CapturingResponse();
    $ctrl->submit($req, $res);
    return $res;
};

$ctrl = new TestableAssignmentController();
$stuAssignDir = $uploadDir . '/' . $tempStudentId . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $tempAssignId);

// A) Initial submission succeeds
$pdf1 = $makePdf('INITIAL-VERSION-1');
$res1 = $invokeSubmit($ctrl, $tempAssignId, 'initial_report.pdf', $pdf1);
ok($res1->capturedStatus === 200 && ($res1->capturedJson['success'] ?? false) === true, "Initial assignment upload succeeds cleanly (got {$res1->capturedStatus}: " . json_encode($res1->capturedJson) . ")");
ok(is_file($stuAssignDir . '/initial_report.pdf'), 'Initial file initial_report.pdf exists on disk');

// B) Replacing with a failing upload MUST preserve initial_report.pdf
$ctrl->failMove = true;
$pdfBad = $makePdf('FAILED-UPLOAD');
$resFail = $invokeSubmit($ctrl, $tempAssignId, 'replacement_should_fail.pdf', $pdfBad);
ok($resFail->capturedStatus === 422 && ($resFail->capturedJson['success'] ?? true) === false, 'Failed replacement upload returns HTTP 422');
ok(is_file($stuAssignDir . '/initial_report.pdf'), 'Existing initial_report.pdf is preserved intact when replacement upload fails');
$dbNameAfterFail = (string)$studentDb->query("SELECT file_name FROM assessment_submissions WHERE assignment_id = '{$tempAssignId}' AND student_id = {$tempStudentId}")->fetchColumn();
ok($dbNameAfterFail === 'initial_report.pdf', 'DB record still points to initial_report.pdf after upload failure');

// C) Simulate DB failure/rollback AFTER staged file upload: force trigger or constraint violation via long file_name? Wait: test rollback cleanly via MySQL SIGNAL trigger!
$ctrl->failMove = false;
$studentDb->exec("CREATE TRIGGER `trg_fail_as_update_{$suffix}` BEFORE UPDATE ON `assessment_submissions` FOR EACH ROW BEGIN IF NEW.file_name = 'rollback_test.pdf' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated commit failure'; END IF; END");
$pdfRb = $makePdf('ROLLBACK-VERSION');
$resRb = $invokeSubmit($ctrl, $tempAssignId, 'rollback_test.pdf', $pdfRb);
$studentDb->exec("DROP TRIGGER IF EXISTS `trg_fail_as_update_{$suffix}`");

$leftoverTmps = glob($stuAssignDir . '/.tmp_*') ?: [];
ok($resRb->capturedStatus === 500 && ($resRb->capturedJson['success'] ?? true) === false, 'Simulated DB failure rolls back with HTTP 500');
ok(is_file($stuAssignDir . '/initial_report.pdf'), 'Existing initial_report.pdf remains untouched on disk after DB rollback');
ok(!is_file($stuAssignDir . '/rollback_test.pdf') && empty($leftoverTmps), 'Staged temp file cleaned up cleanly after DB rollback');

// D) Successful replacement promotes new file and removes obsolete initial_report.pdf
$pdf2 = $makePdf('UPDATED-VERSION-2');
$res2 = $invokeSubmit($ctrl, $tempAssignId, 'final_report.pdf', $pdf2);
$dbNameAfterOk = (string)$studentDb->query("SELECT file_name FROM assessment_submissions WHERE assignment_id = '{$tempAssignId}' AND student_id = {$tempStudentId}")->fetchColumn();
ok($res2->capturedStatus === 200 && $dbNameAfterOk === 'final_report.pdf', 'Successful replacement updates DB to final_report.pdf');
ok(is_file($stuAssignDir . '/final_report.pdf') && !is_file($stuAssignDir . '/initial_report.pdf'), 'final_report.pdf promoted after commit and old initial_report.pdf removed');
ok(str_contains((string)file_get_contents($stuAssignDir . '/final_report.pdf'), 'UPDATED-VERSION-2'), 'final_report.pdf holds the committed file bytes');

// E) Same-filename replacement overwrites atomically after commit
$pdf3 = $makePdf('SAME-NAME-VERSION-3');
$res3 = $invokeSubmit($ctrl, $tempAssignId, 'final_report.pdf', $pdf3);
ok($res3->capturedStatus === 200 && str_contains((string)file_get_contents($stuAssignDir . '/final_report.pdf'), 'SAME-NAME-VERSION-3'), 'Same-filename replacement atomically updates final_report.pdf after commit');

// ------------------------------------------------------------------
// 3. Test Attendance unique key and upsert semantics
// ------------------------------------------------------------------
$idxRows = $studentDb->query("SHOW INDEX FROM attendance WHERE Key_name = 'uniq_attendance_student_subj_date'")->fetchAll(PDO::FETCH_ASSOC);
$idxCols = array_map(static fn (array $r): string => (string)$r['Column_name'], $idxRows);
ok(count($idxRows) === 3 && (int)$idxRows[0]['Non_unique'] === 0 && $idxCols === ['student_id', 'subject_id', 'date'], 'attendance has UNIQUE index uniq_attendance_student_subj_date on (student_id, subject_id, date)');

$testDate = date('Y-m-d');
Attendance::mark([
    'student_id' => $tempStudentId,
    'subject_id' => $cybSubId,
    'date'       => $testDate,
    'status'     => 'present',
    'remarks'    => 'Initial mark',
]);
Attendance::mark([
    'student_id' => $tempStudentId,
    'subject_id' => $cybSubId,
    'date'       => $testDate,
    'status'     => 'late',
    'remarks'    => 'Re-marked update',
]);

$attCheck = $studentDb->prepare('SELECT status, remarks FROM attendance WHERE student_id = :sid AND subject_id = :sub AND date = :dt');
$attCheck->execute(['sid' => $tempStudentId, 'sub' => $cybSubId, 'dt' => $testDate]);
$attRows = $attCheck->fetchAll(PDO::FETCH_ASSOC);
ok(
    count($attRows) === 1
    && $attRows[0]['status'] === 'late'
    && $attRows[0]['remarks'] === 'Re-marked update',
    'Re-marking Attendance::mark() updates existing row cleanly without creating duplicate records'
);

$dupThrew = false;
try {
    $studentDb->prepare('INSERT INTO attendance (student_id, subject_id, date, status) VALUES (:sid, :sub, :dt, "absent")')
        ->execute(['sid' => $tempStudentId, 'sub' => $cybSubId, 'dt' => $testDate]);
} catch (\PDOException $e) {
    $dupThrew = ($e->getCode() === '23000');
}
ok($dupThrew, 'Direct duplicate attendance INSERT is rejected by unique constraint (SQLSTATE 23000)');

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
