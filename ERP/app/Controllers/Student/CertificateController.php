<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Student;

class CertificateController
{
    public function index(Request $request, Response $response): void
    {
        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $response->setStatusCode(403);
            View::render('errors.403', [
                'title'   => 'Profile Not Provisioned',
                'message' => 'Your student academic profile is not provisioned yet. Please contact administration.',
            ]);
            return;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT c.*, s.code AS subject_code, s.name AS subject_name, s.instructor_name
            FROM certificates c
            LEFT JOIN subjects s ON s.id = c.subject_id
            WHERE c.student_id = :sid AND c.status = 'active'
            ORDER BY c.issued_on DESC, c.id DESC
        ");
        $stmt->execute(['sid' => (int)$student['id']]);
        $rows = $stmt->fetchAll();

        $certificates = [];
        foreach ($rows as $r) {
            $cat = (string)($r['category'] ?? 'course');
            $palette = match ($cat) {
                'event'  => ['Event Participation', '#7c3aed', '#f4f0ff', '#ebe5fc'],
                'others' => ['Others', '#2d6a4f', '#eaf5ee', '#dbe8dd'],
                default  => ['Course Completion', '#2d6a4f', '#fbf8f0', '#f2ede0'],
            };
            $certificates[] = [
                'id'             => (int)$r['id'],
                'title'          => (string)$r['title'],
                'description'    => (string)($r['description'] ?: ($r['subject_name'] ? "For successfully completing {$r['subject_name']}" : '')),
                'category'       => $cat,
                'category_label' => $palette[0],
                'issued_on'      => date('M d, Y', strtotime((string)$r['issued_on'])),
                'cert_code'      => (string)$r['cert_code'],
                'issued_by'      => (string)($r['issued_by'] ?: 'Academic Dean'),
                'instructor'     => (string)($r['instructor_name'] ?: ($r['issued_by'] ?: 'Faculty Lead')),
                'icon_color'     => $palette[1],
                'icon_bg'        => $palette[2],
                'border_color'   => $palette[3],
            ];
        }

        View::render('student.certificate', [
            'title'             => 'Certificates - Kalavanta Edutech',
            'headerTitle'       => 'Certificates',
            'headerSubtitle'    => 'View, verify, and download your earned academic and event credentials',
            'headerIcon'        => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
            'searchPlaceholder' => 'Search certificates...',
            'student'           => $student,
            'certificates'      => $certificates,
        ], 'student');
    }
}
