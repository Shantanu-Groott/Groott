#!/usr/bin/env php
<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bin/bootstrap.php';

use App\Auth\AuthService;
use App\Auth\EffectiveAccess;
use App\Auth\Gate;
use App\Auth\PermissionCatalog;
use App\Auth\ScopeFilter;
use App\Auth\ScopeResolver;
use App\Core\Db;
use App\Core\Exceptions\HttpException;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\Content\CareerRepository;
use App\Repositories\Staff\PolicyRepository;
use App\Repositories\Staff\StaffUserRepository;
use App\Repositories\Student\CertificateRepository;
use App\Repositories\Student\FeeRepository;
use App\Repositories\Student\StudentRepository;
use App\Services\AccessPolicyService;
use App\Services\AttendanceService;
use App\Services\ExamMarkService;
use App\Services\IntegrityChecker;
use App\Services\StaffService;
use App\Services\SubjectProvisioner;
use App\Services\TeachingAssignmentService;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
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

function assertThrows(string $expectedClass, callable $fn, string $label): void
{
    try {
        $fn();
        assertTrue(false, $label . " (expected {$expectedClass}, nothing thrown)");
    } catch (\Throwable $e) {
        assertTrue($e instanceof $expectedClass, $label . " (got " . get_class($e) . ": {$e->getMessage()})");
    }
}

fwrite(STDOUT, "=== Running Staff ERP Verification Suite ===\n");

// ---------------------------------------------------------------------------
// 1. PermissionCatalog compatibility & Validator CSV formula neutralization
// ---------------------------------------------------------------------------
assertTrue(PermissionCatalog::isCompatibleScope('none', 'all'), 'none scope accepts all');
assertTrue(!PermissionCatalog::isCompatibleScope('none', 'class'), 'none scope rejects class');
assertTrue(PermissionCatalog::isCompatibleScope('subject', 'subject'), 'subject scope accepts subject');
assertTrue(!PermissionCatalog::isCompatibleScope('subject', 'class'), 'subject scope rejects class');
assertTrue(PermissionCatalog::isCompatibleScope('class', 'class'), 'class scope accepts class');
assertTrue(!PermissionCatalog::isCompatibleScope('class', 'subject'), 'class scope rejects subject');
assertTrue(PermissionCatalog::isCompatibleScope('subject_class', 'subject_class'), 'subject_class scope accepts exact pair');

assertTrue(Validator::csvSafeCell('=HYPERLINK("http://x")') === '\'=HYPERLINK("http://x")', 'CSV prefixes leading =');
assertTrue(Validator::csvSafeCell('+1+1') === '\'+1+1', 'CSV prefixes leading +');
assertTrue(Validator::csvSafeCell('-cmd') === '\'-cmd', 'CSV prefixes leading -');
assertTrue(Validator::csvSafeCell('@SUM(A1)') === '\'@SUM(A1)', 'CSV prefixes leading @');
assertTrue(Validator::csvSafeCell('CYB-401') === 'CYB-401', 'CSV leaves normal values untouched');

// ---------------------------------------------------------------------------
// 2. ScopeFilter & EffectiveAccess matching
// ---------------------------------------------------------------------------
$sc = ScopeFilter::fromScopes([['scope_kind' => 'subject_class', 'subject_id' => 10, 'class_id' => 3]]);
assertTrue($sc->matches(['subject_id' => 10, 'class_id' => 3], 'subject_class'), 'subject_class exact match succeeds');
assertTrue(!$sc->matches(['subject_id' => 10, 'class_id' => 4], 'subject_class'), 'subject_class wrong batch fails');
assertTrue(!$sc->matches(['subject_id' => 11, 'class_id' => 3], 'subject_class'), 'subject_class wrong subject fails');
assertTrue($sc->matches(['subject_id' => 10], 'subject'), 'subject dimension accepts subject inside pair');
assertTrue(!$sc->matches(['subject_id' => 11], 'subject'), 'subject dimension rejects other subject');

$params = [];
$sql = $sc->toSql('a.subject_id', 'st.class_id', 'subject_class', $params);
assertTrue(str_contains($sql, 'a.subject_id = ?') && str_contains($sql, 'st.class_id = ?') && $params === [10, 3], 'ScopeFilter SQL generates parameterized exact pair');

// ---------------------------------------------------------------------------
// 3. DB-backed tests inside isolated cleanup block
// ---------------------------------------------------------------------------
$staffDb = Db::staff();
$studentDb = Db::student();

$adminRow = $staffDb->query("SELECT u.id, u.staff_code, u.email FROM staff_users u JOIN staff_roles r ON r.id = u.role_id WHERE r.is_super = 1 AND u.deleted_at IS NULL LIMIT 1")->fetch();
assertTrue((bool)$adminRow, 'Seeded super-admin exists');
$adminId = (int)$adminRow['id'];

$facultyRoleId = (int)$staffDb->query("SELECT id FROM staff_roles WHERE code = 'faculty' LIMIT 1")->fetchColumn();
$coordRoleId = (int)$staffDb->query("SELECT id FROM staff_roles WHERE code = 'coordinator' LIMIT 1")->fetchColumn();
$adminRoleId = (int)$staffDb->query("SELECT id FROM staff_roles WHERE code = 'admin' LIMIT 1")->fetchColumn();

assertTrue($facultyRoleId > 0 && $coordRoleId > 0 && $adminRoleId > 0, 'All 3 system staff roles seeded');

// Simulate super-admin session for service calls
Session::login($adminId, 'Test Admin');
Gate::setEffectiveAccess(ScopeResolver::resolveForUser($adminId));
assertTrue(Gate::isSuper() && Gate::allows('settings.manage') && Gate::allows('attendance.mark', ['subject_id' => 999, 'class_id' => 999]), 'Admin has unrestricted wildcard access');

// Last-active-admin protection check (only if 1 active admin exists)
$activeAdmins = (int)$staffDb->query("SELECT COUNT(*) FROM staff_users u JOIN staff_roles r ON r.id = u.role_id WHERE r.is_super = 1 AND u.status = 'active' AND u.deleted_at IS NULL")->fetchColumn();
if ($activeAdmins === 1) {
    assertThrows(\DomainException::class, static function () use ($adminId): void {
        (new StaffService())->softDeleteStaff($adminId);
    }, 'Refuses deleting the last active admin');
}

// Lookup real student DB objects (read-only on student/content structure)
$subRow = $studentDb->query('SELECT id, code FROM subjects ORDER BY id ASC LIMIT 1')->fetch();
$clsRows = $studentDb->query('SELECT id, name FROM classes ORDER BY id ASC LIMIT 2')->fetchAll();
$ayId = (int)$studentDb->query('SELECT id FROM academic_years ORDER BY id ASC LIMIT 1')->fetchColumn();
assertTrue((bool)$subRow && count($clsRows) >= 1 && $ayId > 0, 'Baseline student subjects/classes/academic_years present');
$subId = (int)$subRow['id'];
$cls1 = (int)$clsRows[0]['id'];
$cls2 = isset($clsRows[1]) ? (int)$clsRows[1]['id'] : ($cls1 + 999);

// Create temp Faculty & Coordinator test accounts (cleaned up in finally)
$staffRepo = new StaffUserRepository();
$policyRepo = new PolicyRepository();
$uniq = (string)time();
$facultyId = 0;
$coordId = 0;

try {
    $facultyId = $staffRepo->create([
        'staff_code'           => 'TST-FAC-' . substr($uniq, -5),
        'email'                => "tst.faculty.{$uniq}@groott.test",
        'username'             => "tstfac{$uniq}",
        'password_hash'        => AuthService::hashPassword('FacultyTestPass#2026'),
        'full_name'            => 'Temp Faculty',
        'role_id'              => $facultyRoleId,
        'status'               => 'active',
        'must_change_password' => 0,
    ]);

    $coordId = $staffRepo->create([
        'staff_code'           => 'TST-CRD-' . substr($uniq, -5),
        'email'                => "tst.coord.{$uniq}@groott.test",
        'username'             => "tstcrd{$uniq}",
        'password_hash'        => AuthService::hashPassword('CoordTestPass#2026'),
        'full_name'            => 'Temp Coordinator',
        'role_id'              => $coordRoleId,
        'status'               => 'active',
        'must_change_password' => 0,
    ]);

    // A. Faculty with NO active assignments has NO attendance scope
    $facAccessEmpty = ScopeResolver::resolveForUser($facultyId);
    assertTrue($facAccessEmpty !== null && $facAccessEmpty->scopeFor('attendance.mark')->isEmpty(), 'Faculty without assignments has empty attendance scope');

    // Grant active teaching assignment on ($subId, $cls1)
    $taId = (new TeachingAssignmentService())->assign([
        'staff_id'         => $facultyId,
        'subject_id'       => $subId,
        'class_id'         => $cls1,
        'academic_year_id' => $ayId,
        'role_in_course'   => 'primary',
        'starts_on'        => date('Y-m-d', strtotime('-1 day')),
        'ends_on'          => null,
    ]);
    Session::login($facultyId, 'Temp Faculty');
    $facAccess = ScopeResolver::resolveForUser($facultyId);
    Gate::setEffectiveAccess($facAccess);
    assertTrue(Gate::allows('attendance.mark', ['subject_id' => $subId, 'class_id' => $cls1]), 'Faculty allowed inside assigned (subject, batch)');
    assertTrue(!Gate::allows('attendance.mark', ['subject_id' => $subId, 'class_id' => $cls2]), 'Faculty denied outside assigned batch');
    assertTrue(!Gate::allows('students.create'), 'Faculty denied admin-only students.create');

    assertThrows(HttpException::class, static function () use ($subId, $cls2): void {
        Gate::authorize('attendance.mark', ['subject_id' => $subId, 'class_id' => $cls2], true);
    }, 'Out-of-scope object check throws 404 HttpException');

    // Verify access.denied audit log was recorded
    $chkDenied = $staffDb->prepare("SELECT COUNT(*) FROM audit_logs WHERE actor_staff_id = :sid AND action = 'access.denied'");
    $chkDenied->execute(['sid' => $facultyId]);
    $deniedCount = (int)$chkDenied->fetchColumn();
    assertTrue($deniedCount >= 1, 'access.denied event written to audit_logs');

    // End teaching assignment and confirm faculty access is revoked + version bumped
    Session::login($adminId, 'Test Admin');
    Gate::setEffectiveAccess(ScopeResolver::resolveForUser($adminId));
    (new TeachingAssignmentService())->endAssignment($taId);
    $facAfterEnd = ScopeResolver::resolveForUser($facultyId);
    assertTrue($facAfterEnd !== null && $facAfterEnd->scopeFor('attendance.mark')->isEmpty(), 'Ended teaching assignment immediately revokes scope');

    // B. Coordinator custom policy checks + validation
    $attViewId = (int)$staffDb->query("SELECT id FROM permissions WHERE code = 'attendance.view'")->fetchColumn();
    $attMarkId = (int)$staffDb->query("SELECT id FROM permissions WHERE code = 'attendance.mark'")->fetchColumn();
    $staffCreateId = (int)$staffDb->query("SELECT id FROM permissions WHERE code = 'staff.create'")->fetchColumn();
    $dashViewId = (int)$staffDb->query("SELECT id FROM permissions WHERE code = 'dashboard.view'")->fetchColumn();

    assertThrows(\InvalidArgumentException::class, static function () use ($policyRepo, $coordId, $adminId, $staffCreateId): void {
        $policyRepo->create($coordId, 'Bad Admin Escalation', '', null, null, 'active', $adminId, [$staffCreateId], [['scope_kind' => 'all', 'subject_id' => 0, 'class_id' => 0, 'label' => 'ALL']]);
    }, 'PolicyRepository rejects is_admin_only permissions');

    assertThrows(\InvalidArgumentException::class, static function () use ($policyRepo, $coordId, $adminId, $dashViewId, $cls1): void {
        $policyRepo->create($coordId, 'Bad Scope Pair', '', null, null, 'active', $adminId, [$dashViewId], [['scope_kind' => 'class', 'subject_id' => 0, 'class_id' => $cls1, 'label' => 'Batch']]);
    }, 'PolicyRepository rejects incompatible scope pairing');

    // Coordinator self-modification guard
    Session::login($coordId, 'Temp Coordinator');
    Gate::setEffectiveAccess(new EffectiveAccess($coordId, 1, false, ['access.policy.manage' => [['scope_kind' => 'all', 'subject_id' => 0, 'class_id' => 0]]]));
    assertThrows(\DomainException::class, static function () use ($coordId, $attViewId): void {
        (new AccessPolicyService())->createPolicy($coordId, 'Self Grant', '', null, null, [$attViewId], [['scope_kind' => 'all', 'subject_id' => 0, 'class_id' => 0]]);
    }, 'Coordinator self-policy modification blocked');

    // Grant valid active policy as admin on ($subId, $cls1)
    Session::login($adminId, 'Test Admin');
    Gate::setEffectiveAccess(ScopeResolver::resolveForUser($adminId));
    $polId = (new AccessPolicyService())->createPolicy(
        $coordId,
        'Scoped Attendance',
        'Test',
        date('Y-m-d', strtotime('-1 day')),
        date('Y-m-d', strtotime('+7 days')),
        [$attViewId, $attMarkId],
        [['scope_kind' => 'subject_class', 'subject_id' => $subId, 'class_id' => $cls1]]
    );
    $coordAccess = ScopeResolver::resolveForUser($coordId);
    Gate::setEffectiveAccess($coordAccess);
    assertTrue(Gate::allows('attendance.mark', ['subject_id' => $subId, 'class_id' => $cls1]), 'Coordinator allowed within active policy scope');
    assertTrue(!Gate::allows('attendance.mark', ['subject_id' => $subId, 'class_id' => $cls2]), 'Coordinator blocked outside policy batch');
    assertTrue(!Gate::allows('students.view'), 'Coordinator blocked on ungranted modules');

    // Expired policy produces empty access
    $staffDb->prepare('UPDATE access_policies SET valid_until = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id = :id')->execute(['id' => $polId]);
    $expiredAccess = ScopeResolver::resolveForUser($coordId);
    assertTrue($expiredAccess !== null && !$expiredAccess->hasPermission('attendance.mark'), 'Expired policy is ignored automatically');

    // Attendance enrollment roster enforcement (non-enrolled student_id=999999 rejected)
    assertThrows(\DomainException::class, static function () use ($subId, $cls1): void {
        Gate::setEffectiveAccess(new EffectiveAccess(1, 1, true));
        (new AttendanceService())->submitRoster($subId, $cls1, date('Y-m-d'), [999999 => 'present']);
    }, 'Attendance rejects non-enrolled student_id');

    // C. Suspension terminates DB session rows immediately
    $staffDb->prepare('INSERT INTO sessions (id, staff_id, data, last_activity) VALUES (:id, :sid, :d, :la)')
        ->execute(['id' => 'test_sess_' . $uniq, 'sid' => $coordId, 'd' => 'staff_id|i:' . $coordId . ';', 'la' => time()]);
    Gate::setEffectiveAccess(ScopeResolver::resolveForUser($adminId));
    (new StaffService())->softDeleteStaff($coordId);
    $remainingSess = (int)$staffDb->query("SELECT COUNT(*) FROM sessions WHERE staff_id = {$coordId}")->fetchColumn();
    assertTrue($remainingSess === 0, 'Soft-deleting staff destroys DB sessions');

    // D. SubjectProvisioner & IntegrityChecker & zero-role UI assertion
    $prov = (new SubjectProvisioner())->provisionAllPublished(1);
    assertTrue(count($prov) >= 1, 'SubjectProvisioner linked existing Cybersecurity curriculum');

    $integrity = (new IntegrityChecker())->run();
    assertTrue($integrity['ok'], 'IntegrityChecker reports OK on live 3-DB state');

    ob_start();
    View::render('auth.login', ['error' => '', 'message' => '']);
    $loginHtml = (string)ob_get_clean();
    ob_start();
    Gate::setEffectiveAccess(ScopeResolver::resolveForUser($adminId));
    View::render('dashboard.index', ['title' => 'Overview', 'active' => 'dashboard', 'subtitle' => 'Scoped summary', 'cards' => []], 'app');
    $dashHtml = (string)ob_get_clean();
    $combined = strtolower($loginHtml . "\n" . $dashHtml);
    assertTrue(
        !str_contains($combined, 'portal administrator') &&
        !str_contains($combined, 'teaching faculty') &&
        !str_contains($combined, 'scoped coordinator') &&
        !str_contains($combined, 'is_super'),
        'Rendered login & workspace HTML contain zero role labels'
    );

    // E. Cross-portal repositories: StudentRepository::findRaw, FeeRepository::reviewPayment, CertificateRepository, CareerRepository
    assertTrue(Gate::allows('certificates.view') && Gate::allows('certificates.manage'), 'Super admin holds certificates permissions');
    $firstStudentId = (int)$studentDb->query('SELECT id FROM students ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($firstStudentId > 0) {
        $rawStudent = (new StudentRepository())->findRaw($firstStudentId);
        assertTrue($rawStudent !== null && (int)$rawStudent['id'] === $firstStudentId, 'StudentRepository::findRaw() fetches student record');

        $certRepo = new CertificateRepository();
        $certId = $certRepo->issue([
            'student_id'  => $firstStudentId,
            'title'       => 'Integration Certificate',
            'description' => 'Automated staff test',
            'category'    => 'course',
            'issued_by'   => 'Test Runner',
        ]);
        assertTrue($certId > 0, 'CertificateRepository::issue() creates student certificate');
        $certRepo->setStatus($certId, 'revoked');
        $certStatus = (string)$studentDb->query("SELECT status FROM certificates WHERE id = {$certId}")->fetchColumn();
        assertTrue($certStatus === 'revoked', 'CertificateRepository::setStatus() updates status to revoked');
        $studentDb->prepare('DELETE FROM certificates WHERE id = :id')->execute(['id' => $certId]);

        $feeRepo = new FeeRepository();
        $tempFeeId = $feeRepo->create($firstStudentId, 'Test Verification Fee ' . $uniq, 100.00, date('Y-m-d', strtotime('+7 days')));
        $studentDb->prepare(
            "INSERT INTO fee_payments (fee_id, amount, method, txn_ref, status) VALUES (:fid, 100.00, 'UPI', :ref, 'pending_verification')"
        )->execute(['fid' => $tempFeeId, 'ref' => 'TXN-' . $uniq]);
        $tempPayId = (int)$studentDb->lastInsertId();
        $rev = $feeRepo->reviewPayment($tempPayId, 'verified', 'Test Reviewer');
        assertTrue(($rev['payment_status'] ?? '') === 'verified' && ($rev['fee_status'] ?? '') === 'paid', 'FeeRepository::reviewPayment() verifies payment and marks fee paid');
        $studentDb->prepare('DELETE FROM fee_payments WHERE id = :id')->execute(['id' => $tempPayId]);
        $studentDb->prepare('DELETE FROM fees WHERE id = :id')->execute(['id' => $tempFeeId]);
    }

    $careerRepo = new CareerRepository();
    assertTrue(is_array($careerRepo->jobApplications()), 'CareerRepository::jobApplications() queries across student+content DBs');
    assertTrue(is_array($careerRepo->projectApplications()), 'CareerRepository::projectApplications() queries across student+content DBs');
} finally {
    // Clean up test staff rows (audit logs & sessions cascade or delete cleanly)
    if ($facultyId > 0) {
        $staffDb->prepare('DELETE FROM audit_logs WHERE actor_staff_id = :id')->execute(['id' => $facultyId]);
        $staffDb->prepare('DELETE FROM teaching_assignments WHERE staff_id = :id')->execute(['id' => $facultyId]);
        $staffDb->prepare('DELETE FROM staff_users WHERE id = :id')->execute(['id' => $facultyId]);
    }
    if ($coordId > 0) {
        $staffDb->prepare('DELETE FROM audit_logs WHERE actor_staff_id = :id')->execute(['id' => $coordId]);
        $staffDb->prepare('DELETE FROM access_policies WHERE staff_id = :id')->execute(['id' => $coordId]);
        $staffDb->prepare('DELETE FROM staff_users WHERE id = :id')->execute(['id' => $coordId]);
    }
}

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
