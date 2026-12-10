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
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;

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
// Student ERP Routes (Authentication required)
// ----------------------------------------------------
$router->get('/student/dashboard', [StudentDashboard::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/attendance', [StudentAttendance::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/results', [StudentResult::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/exams', [StudentResult::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/assignments', [StudentAssignment::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/assignments/file', [StudentAssignment::class, 'downloadFile'], [
    AuthMiddleware::class,
]);

$router->post('/student/assignments/submit', [StudentAssignment::class, 'submit'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->get('/student/online-exams', [StudentOnlineExam::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/online-exams/view', [StudentOnlineExam::class, 'view'], [
    AuthMiddleware::class,
]);

$router->post('/student/online-exams/start', [StudentOnlineExam::class, 'start'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->post('/student/online-exams/save-answer', [StudentOnlineExam::class, 'saveAnswer'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->post('/student/online-exams/submit', [StudentOnlineExam::class, 'submit'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->get('/student/curriculum', [StudentCourse::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/curriculum/module', [StudentCourse::class, 'module'], [
    AuthMiddleware::class,
]);

$router->get('/student/courses', [StudentCourse::class, 'index'], [
    AuthMiddleware::class,
]);

$router->post('/student/courses/buy', [StudentCourse::class, 'buy'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->post('/student/courses/lesson-status', [StudentCourse::class, 'updateLessonStatus'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->get('/student/fees', [StudentFee::class, 'index'], [
    AuthMiddleware::class,
]);

$router->post('/student/fees/pay', [StudentFee::class, 'pay'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->get('/student/notices', [StudentNotice::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/certificate', [StudentCertificate::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/openings', [StudentCareer::class, 'openings'], [
    AuthMiddleware::class,
]);

$router->post('/student/openings/apply', [StudentCareer::class, 'applyOpening'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->get('/student/projects', [StudentCareer::class, 'projects'], [
    AuthMiddleware::class,
]);

$router->post('/student/projects/apply', [StudentCareer::class, 'applyProject'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);

$router->get('/student/live-class', [StudentLiveClass::class, 'index'], [
    AuthMiddleware::class,
]);

$router->get('/student/profile', [StudentProfile::class, 'index'], [
    AuthMiddleware::class,
]);

$router->post('/student/profile/update', [StudentProfile::class, 'update'], [
    AuthMiddleware::class,
    CsrfMiddleware::class,
]);
