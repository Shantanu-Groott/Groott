<?php
declare(strict_types=1);

use App\Controllers\AcademicsController;
use App\Controllers\AccessController;
use App\Controllers\AssignmentController;
use App\Controllers\AttendanceController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\CareerController;
use App\Controllers\CertificateController;
use App\Controllers\CurriculumController;
use App\Controllers\DashboardController;
use App\Controllers\ExamController;
use App\Controllers\FeeController;
use App\Controllers\LectureController;
use App\Controllers\NoticeController;
use App\Controllers\ReportController;
use App\Controllers\SettingsController;
use App\Controllers\StaffController;
use App\Controllers\StudentController;
use App\Middleware\Auth;
use App\Middleware\Can;
use App\Middleware\CsrfMiddleware;
use App\Middleware\MustChangePassword;

// Public authentication & invite/reset routes
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/invite', [AuthController::class, 'showTokenForm']);
$router->post('/invite', [AuthController::class, 'consumeToken']);
$router->get('/reset-password', [AuthController::class, 'showTokenForm']);
$router->post('/reset-password', [AuthController::class, 'consumeToken']);

// Authenticated session management (accessible even when must_change_password=1)
$router->post('/logout', [AuthController::class, 'logout'], [Auth::class, CsrfMiddleware::class]);
$router->get('/account/password', [AuthController::class, 'showChangePassword'], [Auth::class]);
$router->post('/account/password', [AuthController::class, 'changePassword'], [Auth::class, CsrfMiddleware::class]);

$get = static fn(string $perm, bool $redirectHome = false): array => [
    Auth::class,
    MustChangePassword::class,
    Can::require($perm, $redirectHome),
];

$getAny = static fn(array $perms, bool $redirectHome = false): array => [
    Auth::class,
    MustChangePassword::class,
    Can::requireAny($perms, $redirectHome),
];

$post = static fn(string $perm): array => [
    Auth::class,
    MustChangePassword::class,
    CsrfMiddleware::class,
    Can::require($perm, false),
];

// Overview
$router->get('/', [DashboardController::class, 'index'], $get('dashboard.view', true));

// Students
$router->get('/students', [StudentController::class, 'index'], $get('students.view'));
$router->post('/students', [StudentController::class, 'store'], $post('students.create'));
$router->post('/students/{id}/update', [StudentController::class, 'update'], $post('students.update'));
$router->post('/students/{id}/delete', [StudentController::class, 'delete'], $post('students.delete'));
$router->get('/students/export', [StudentController::class, 'export'], $get('students.export'));

// Staff accounts
$router->get('/staff', [StaffController::class, 'index'], $get('staff.view'));
$router->post('/staff', [StaffController::class, 'store'], $post('staff.create'));
$router->post('/staff/{id}/update', [StaffController::class, 'update'], $post('staff.update'));
$router->post('/staff/{id}/delete', [StaffController::class, 'delete'], $post('staff.delete'));

// Access control & faculty teaching assignments
$router->get('/access', [AccessController::class, 'index'], $getAny(['access.policy.view', 'access.policy.manage', 'access.assignment.manage']));
$router->post('/access/policies', [AccessController::class, 'createPolicy'], $post('access.policy.manage'));
$router->post('/access/policies/{id}/status', [AccessController::class, 'togglePolicy'], $post('access.policy.manage'));
$router->post('/access/policies/{id}/delete', [AccessController::class, 'deletePolicy'], $post('access.policy.manage'));
$router->post('/access/assignments', [AccessController::class, 'assignTeaching'], $post('access.assignment.manage'));
$router->post('/access/assignments/{id}/end', [AccessController::class, 'endTeaching'], $post('access.assignment.manage'));

// Academics, batches, subjects & enrollments
$router->get('/academics', [AcademicsController::class, 'index'], $get('academics.view'));
$router->post('/academics/batches', [AcademicsController::class, 'storeBatch'], $post('batches.manage'));
$router->post('/academics/subjects', [AcademicsController::class, 'storeSubject'], $post('subjects.manage'));
$router->post('/academics/provision', [AcademicsController::class, 'provisionSubject'], $post('subjects.manage'));
$router->post('/academics/enroll', [AcademicsController::class, 'enroll'], $post('enrollments.manage'));

// Curriculum
$router->get('/curriculum', [CurriculumController::class, 'index'], $get('curriculum.view'));
$router->post('/curriculum', [CurriculumController::class, 'storeCurriculum'], $post('curriculum.create'));
$router->post('/curriculum/modules', [CurriculumController::class, 'storeModule'], $post('curriculum.update'));
$router->post('/curriculum/lessons', [CurriculumController::class, 'storeLesson'], $post('curriculum.update'));

// Lectures / live sessions
$router->get('/lectures', [LectureController::class, 'index'], $get('lectures.view'));
$router->post('/lectures', [LectureController::class, 'store'], $post('lectures.create'));
$router->post('/lectures/{id}/status', [LectureController::class, 'updateStatus'], $post('lectures.update'));

// Attendance
$router->get('/attendance', [AttendanceController::class, 'index'], $get('attendance.view'));
$router->post('/attendance', [AttendanceController::class, 'store'], $post('attendance.mark'));

// Exams & marks
$router->get('/exams', [ExamController::class, 'index'], $getAny(['exams.view', 'marks.view']));
$router->get('/marks', [ExamController::class, 'index'], $get('marks.view'));
$router->post('/exams', [ExamController::class, 'storeExam'], $post('exams.create'));
$router->post('/exams/marks', [ExamController::class, 'storeMark'], [
    Auth::class,
    MustChangePassword::class,
    CsrfMiddleware::class,
    Can::requireAny(['marks.enter', 'marks.override'], false),
]);

// Assignments & submission grading
$router->get('/assignments', [AssignmentController::class, 'index'], $get('assignments.view'));
$router->post('/assignments', [AssignmentController::class, 'store'], $post('assignments.create'));
$router->post('/assignments/{id}/delete', [AssignmentController::class, 'delete'], $post('assignments.create'));
$router->post('/assignments/submissions/{id}/grade', [AssignmentController::class, 'grade'], $post('assignments.evaluate'));

// Portal notices
$router->get('/notices', [NoticeController::class, 'index'], $get('announcements.view'));
$router->post('/notices', [NoticeController::class, 'store'], $post('announcements.publish'));
$router->post('/notices/{id}/delete', [NoticeController::class, 'delete'], $post('announcements.publish'));

// Career openings & company projects
$router->get('/openings', [CareerController::class, 'openings'], $get('career.view'));
$router->post('/openings', [CareerController::class, 'storeOpening'], $post('career.manage'));
$router->post('/openings/{id}/delete', [CareerController::class, 'deleteOpening'], $post('career.manage'));
$router->post('/openings/applications/{id}/status', [CareerController::class, 'updateOpeningApplication'], $post('career.manage'));

$router->get('/projects', [CareerController::class, 'projects'], $get('career.view'));
$router->post('/projects', [CareerController::class, 'storeProject'], $post('career.manage'));
$router->post('/projects/{id}/delete', [CareerController::class, 'deleteProject'], $post('career.manage'));
$router->post('/projects/applications/{id}/status', [CareerController::class, 'updateProjectApplication'], $post('career.manage'));

// Fees
$router->get('/fees', [FeeController::class, 'index'], $get('fees.view'));
$router->post('/fees', [FeeController::class, 'store'], $post('fees.manage'));
$router->post('/fees/payments/{id}/review', [FeeController::class, 'reviewPayment'], $post('fees.manage'));
$router->post('/fees/{id}/delete', [FeeController::class, 'delete'], $post('fees.manage'));

// Certificates
$router->get('/certificates', [CertificateController::class, 'index'], $get('certificates.view'));
$router->post('/certificates', [CertificateController::class, 'store'], $post('certificates.manage'));
$router->post('/certificates/{id}/status', [CertificateController::class, 'toggleStatus'], $post('certificates.manage'));

// Reports & formula-safe CSV exports
$router->get('/reports', [ReportController::class, 'index'], $getAny(['reports.attendance', 'reports.academic']));
$router->get('/reports/attendance.csv', [ReportController::class, 'exportAttendance'], $get('reports.export'));
$router->get('/reports/marks.csv', [ReportController::class, 'exportMarks'], $get('reports.export'));

// Audit trail
$router->get('/audit', [AuditController::class, 'index'], $get('audit.view'));

// Settings, outbox & integrity checks
$router->get('/settings', [SettingsController::class, 'index'], $getAny(['settings.manage', 'outbox.manage', 'integrity.view']));
$router->post('/settings', [SettingsController::class, 'update'], $post('settings.manage'));
$router->post('/settings/outbox/process', [SettingsController::class, 'processOutbox'], $post('outbox.manage'));
$router->post('/settings/outbox/{id}/retry', [SettingsController::class, 'retryOutbox'], $post('outbox.manage'));

// Legacy URL compatibility redirects
foreach ([
    '/index.php'      => '/',
    '/login.php'      => '/login',
    '/academics.php'  => '/academics',
    '/attendance.php' => '/attendance',
    '/live-classes'   => '/lectures',
    '/notices.php'    => '/notices',
    '/openings.php'   => '/openings',
    '/projects.php'   => '/projects',
    '/reports.php'    => '/reports',
    '/settings.php'   => '/settings',
] as $legacyPath => $cleanPath) {
    $router->get($legacyPath, static function ($req, $res) use ($cleanPath): void {
        $res->redirect($cleanPath, 302);
    });
}
