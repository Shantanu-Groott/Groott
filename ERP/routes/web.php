<?php

use App\Controllers\AuthController;
use App\Controllers\Student\AssignmentController as StudentAssignment;
use App\Controllers\Student\AttendanceController as StudentAttendance;
use App\Controllers\Student\CareerController as StudentCareer;
use App\Controllers\Student\CertificateController as StudentCertificate;
use App\Controllers\Student\CourseController as StudentCourse;
use App\Controllers\Student\DashboardController as StudentDashboard;
use App\Controllers\Student\FeeController as StudentFee;
use App\Controllers\Student\LiveClassController as StudentLiveClass;
use App\Controllers\Student\NoticeController as StudentNotice;
use App\Controllers\Student\OnlineExamController as StudentOnlineExam;
use App\Controllers\Student\ProfileController as StudentProfile;
use App\Controllers\Student\ResultController as StudentResult;
use App\Controllers\Student\SearchController as StudentSearch;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\StudentMiddleware;

// ----------------------------------------------------
// Public / Authentication Routes
// ----------------------------------------------------
$router->get('/', function ($req, $res) {
    if (\App\Core\Session::has('user_id')) {
        $res->redirect('/student/dashboard');
    } else {
        $res->redirect('/login');
    }
});

$router->get('/verify-certificate', [StudentCertificate::class, 'verifyPublic']);
$router->get('/verify-certificate/{code}', [StudentCertificate::class, 'verifyPublic']);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login'], [CsrfMiddleware::class]);
$router->post('/logout', [AuthController::class, 'logout'], [CsrfMiddleware::class]);
$router->get('/forgot-password', [AuthController::class, 'forgotPassword']);
$router->post('/forgot-password', [AuthController::class, 'forgotPassword'], [CsrfMiddleware::class]);
$router->get('/reset-password', [AuthController::class, 'showReset']);
$router->post('/reset-password', [AuthController::class, 'reset'], [CsrfMiddleware::class]);

$router->get('/change-password', [AuthController::class, 'showChangePassword'], [
    AuthMiddleware::class,
]);
$router->post('/change-password', [AuthController::class, 'changePassword'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

// ----------------------------------------------------
// Student ERP Routes (Authentication + Active Student Role & Profile Required)
// ----------------------------------------------------
$studentGetMiddleware  = [AuthMiddleware::class, StudentMiddleware::class];
$studentPostMiddleware = [AuthMiddleware::class, StudentMiddleware::class, CsrfMiddleware::class];

$router->get('/student/dashboard', [StudentDashboard::class, 'index'], $studentGetMiddleware);
$router->get('/student/attendance', [StudentAttendance::class, 'index'], $studentGetMiddleware);
$router->get('/student/results', [StudentResult::class, 'index'], $studentGetMiddleware);
$router->get('/student/exams', [StudentResult::class, 'index'], $studentGetMiddleware);

$router->get('/student/assignments', [StudentAssignment::class, 'index'], $studentGetMiddleware);
$router->get('/student/assignments/file', [StudentAssignment::class, 'downloadFile'], $studentGetMiddleware);
$router->post('/student/assignments/submit', [StudentAssignment::class, 'submit'], $studentPostMiddleware);

$router->get('/student/online-exams', [StudentOnlineExam::class, 'index'], $studentGetMiddleware);
$router->get('/student/online-exams/view', [StudentOnlineExam::class, 'view'], $studentGetMiddleware);
$router->post('/student/online-exams/start', [StudentOnlineExam::class, 'start'], $studentPostMiddleware);
$router->post('/student/online-exams/save-answer', [StudentOnlineExam::class, 'saveAnswer'], $studentPostMiddleware);
$router->post('/student/online-exams/submit', [StudentOnlineExam::class, 'submit'], $studentPostMiddleware);

$router->get('/student/curriculum', [StudentCourse::class, 'index'], $studentGetMiddleware);
$router->get('/student/curriculum/module', [StudentCourse::class, 'module'], $studentGetMiddleware);
$router->get('/student/curriculum/resource', [StudentCourse::class, 'downloadResource'], $studentGetMiddleware);
$router->get('/student/courses', [StudentCourse::class, 'index'], $studentGetMiddleware);
$router->post('/student/courses/buy', [StudentCourse::class, 'buy'], $studentPostMiddleware);
$router->post('/student/courses/lesson-status', [StudentCourse::class, 'updateLessonStatus'], $studentPostMiddleware);
$router->post('/student/curriculum/track-time', [StudentCourse::class, 'trackTime'], $studentPostMiddleware);

$router->get('/student/fees', [StudentFee::class, 'index'], $studentGetMiddleware);
$router->post('/student/fees/pay', [StudentFee::class, 'pay'], $studentPostMiddleware);

$router->get('/student/notices', [StudentNotice::class, 'index'], $studentGetMiddleware);
$router->get('/student/certificate', [StudentCertificate::class, 'index'], $studentGetMiddleware);
$router->get('/student/certificate/download', [StudentCertificate::class, 'download'], $studentGetMiddleware);

$router->get('/student/openings', [StudentCareer::class, 'openings'], $studentGetMiddleware);
$router->post('/student/openings/apply', [StudentCareer::class, 'applyOpening'], $studentPostMiddleware);

$router->get('/student/projects', [StudentCareer::class, 'projects'], $studentGetMiddleware);
$router->post('/student/projects/apply', [StudentCareer::class, 'applyProject'], $studentPostMiddleware);

$router->get('/student/live-class', [StudentLiveClass::class, 'index'], $studentGetMiddleware);

$router->get('/student/profile', [StudentProfile::class, 'index'], $studentGetMiddleware);
$router->post('/student/profile/update', [StudentProfile::class, 'update'], $studentPostMiddleware);
$router->get('/student/search', [StudentSearch::class, 'query'], $studentGetMiddleware);
