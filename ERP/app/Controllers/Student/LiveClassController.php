<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Student;
use App\Services\Logger;

class LiveClassController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }

        $studentId = (int)$student['id'];
        $classId = (int)$student['class_id'];
        $dbError = null;
        $activeSession = null;
        $upcomingSessions = [];
        $pastSessions = [];

        try {
            $db = Database::getConnection();

            $subStmt = $db->prepare("SELECT subject_id FROM student_enrollments WHERE student_id = :sid AND status != 'dropped'");
            $subStmt->execute(['sid' => $studentId]);
            $enrolledSubIds = array_map('intval', $subStmt->fetchAll(\PDO::FETCH_COLUMN));

            $subFilterSql = $enrolledSubIds
                ? '(lc.subject_id IS NULL OR lc.subject_id IN (' . implode(',', $enrolledSubIds) . '))'
                : 'lc.subject_id IS NULL';
            $scopeSql = "(lc.class_id IS NULL OR lc.class_id = :cid) AND {$subFilterSql}";

            $stmtLive = $db->prepare("
                SELECT lc.*, s.name AS subject_name, s.code AS subject_code, c.name AS class_name
                FROM live_classes lc
                LEFT JOIN subjects s ON lc.subject_id = s.id
                LEFT JOIN classes c ON lc.class_id = c.id
                WHERE lc.status = 'live' AND {$scopeSql}
                ORDER BY lc.scheduled_at DESC
                LIMIT 1
            ");
            $stmtLive->execute(['cid' => $classId]);
            $activeSession = $stmtLive->fetch();

            $stmtUpcoming = $db->prepare("
                SELECT lc.*, s.name AS subject_name, s.code AS subject_code, c.name AS class_name
                FROM live_classes lc
                LEFT JOIN subjects s ON lc.subject_id = s.id
                LEFT JOIN classes c ON lc.class_id = c.id
                WHERE lc.status = 'scheduled' AND {$scopeSql}
                ORDER BY lc.scheduled_at ASC
            ");
            $stmtUpcoming->execute(['cid' => $classId]);
            $upcomingSessions = $stmtUpcoming->fetchAll();

            $stmtPast = $db->prepare("
                SELECT lc.*, s.name AS subject_name, s.code AS subject_code, c.name AS class_name
                FROM live_classes lc
                LEFT JOIN subjects s ON lc.subject_id = s.id
                LEFT JOIN classes c ON lc.class_id = c.id
                WHERE lc.status = 'completed' AND {$scopeSql}
                ORDER BY lc.scheduled_at DESC
            ");
            $stmtPast->execute(['cid' => $classId]);
            $pastSessions = $stmtPast->fetchAll();
        } catch (\Throwable $e) {
            Logger::error('live_classes.load_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $response->setStatusCode(503);
            $dbError = 'Live class schedules could not be loaded from the student database.';
        }

        View::render('student.live_class', [
            'title'            => 'Live Class Dashboard & Join Portal',
            'student'          => $student,
            'activeSession'    => $activeSession,
            'upcomingSessions' => $upcomingSessions,
            'pastSessions'     => $pastSessions,
            'dbUnavailableMsg' => $dbError,
        ], 'student');
    }
}
