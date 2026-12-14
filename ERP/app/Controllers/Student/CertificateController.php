<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Student;
use App\Services\AuditService;
use App\Services\CertificatePdfService;
use App\Services\Logger;
use App\Services\QrMatrix;

class CertificateController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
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
            $code = (string)$r['cert_code'];
            $verifyUrl = self::verificationUrl($code);

            $certificates[] = [
                'id'             => (int)$r['id'],
                'title'          => (string)$r['title'],
                'description'    => (string)($r['description'] ?: ($r['subject_name'] ? "For successfully completing {$r['subject_name']}" : '')),
                'category'       => $cat,
                'category_label' => $palette[0],
                'issued_on'      => date('M d, Y', strtotime((string)$r['issued_on'])),
                'cert_code'      => $code,
                'issued_by'      => (string)($r['issued_by'] ?: 'Academic Dean'),
                'instructor'     => (string)($r['instructor_name'] ?: ($r['issued_by'] ?: 'Faculty Lead')),
                'icon_color'     => $palette[1],
                'icon_bg'        => $palette[2],
                'border_color'   => $palette[3],
                'download_url'   => '/student/certificate/download?code=' . rawurlencode($code),
                'verify_url'     => $verifyUrl,
                'verify_path'    => '/verify-certificate/' . rawurlencode($code),
                'qr_svg'         => QrMatrix::toSvg($verifyUrl, 86),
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

    /**
     * Authenticated student PDF download endpoint (`GET /student/certificate/download`).
     * Strictly enforces student ownership and blocks revoked credentials.
     */
    public function download(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $userId    = (int)($student['user_id'] ?? Session::get('user_id'));

        $code = trim((string)$request->input('code', ''));
        $id   = (int)$request->input('id', 0);
        if ($code === '' && $id <= 0) {
            $response->setStatusCode(400);
            echo 'Missing certificate identifier.';
            return;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT c.*, s.code AS subject_code, s.name AS subject_name, s.instructor_name
            FROM certificates c
            LEFT JOIN subjects s ON s.id = c.subject_id
            WHERE c.student_id = :sid
              AND ((:code != '' AND c.cert_code = :code2) OR (:cid > 0 AND c.id = :cid2))
            LIMIT 1
        ");
        $stmt->execute([
            'sid'   => $studentId,
            'code'  => $code,
            'code2' => $code,
            'cid'   => $id,
            'cid2'  => $id,
        ]);
        $row = $stmt->fetch();

        if (!$row) {
            Logger::security('certificate.download_not_found', ['student_id' => $studentId, 'code' => $code, 'id' => $id]);
            $response->setStatusCode(404);
            View::render('errors.404', ['title' => 'Certificate Not Found']);
            return;
        }

        if (($row['status'] ?? 'active') !== 'active') {
            Logger::security('certificate.revoked_download_blocked', ['student_id' => $studentId, 'cert_code' => $row['cert_code']]);
            $response->setStatusCode(403);
            View::render('errors.403', [
                'title'   => 'Certificate Revoked',
                'message' => 'This certificate has been revoked and cannot be downloaded.',
            ]);
            return;
        }

        $catLabel = match ((string)($row['category'] ?? 'course')) {
            'event'  => 'Event Participation',
            'others' => 'Academic Credential',
            default  => 'Course Completion',
        };
        $certCode  = (string)$row['cert_code'];
        $verifyUrl = self::verificationUrl($certCode);

        $pdfBytes = CertificatePdfService::render([
            'student_name'   => (string)($student['name'] ?? Session::get('user_name', 'Student')),
            'roll_no'        => (string)($student['roll_no'] ?? ''),
            'title'          => (string)$row['title'],
            'description'    => (string)($row['description'] ?: ($row['subject_name'] ? "For successfully completing {$row['subject_name']}" : '')),
            'category_label' => $catLabel,
            'issued_on'      => date('M d, Y', strtotime((string)$row['issued_on'])),
            'cert_code'      => $certCode,
            'issued_by'      => (string)($row['issued_by'] ?: 'Academic Dean'),
            'instructor'     => (string)($row['instructor_name'] ?: ($row['issued_by'] ?: 'Faculty Lead')),
            'verify_url'     => $verifyUrl,
        ]);

        AuditService::log($userId, 'certificate.downloaded', 'certificate', (int)$row['id'], ['cert_code' => $certCode]);

        $safeFile = 'Certificate-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $certCode) . '.pdf';
        if (!headers_sent()) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $safeFile . '"');
            header('Content-Length: ' . (string)strlen($pdfBytes));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store, max-age=0');
        }
        echo $pdfBytes;
    }

    /**
     * Public verification endpoint (`GET /verify-certificate` and `GET /verify-certificate/{code}`).
     * Accurately distinguishes active vs revoked vs nonexistent certificates.
     */
    public function verifyPublic(Request $request, Response $response, string $routeCode = ''): void
    {
        $code = trim((string)($routeCode !== '' ? $routeCode : $request->input('code', '')));
        $wantsJson = strtolower((string)$request->input('format', '')) === 'json'
            || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

        $state  = 'lookup';
        $record = null;

        if ($code !== '') {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                SELECT c.cert_code, c.title, c.description, c.category, c.issued_on, c.issued_by, c.status,
                       u.full_name AS student_name, s.roll_no, sub.name AS subject_name
                FROM certificates c
                JOIN students s ON s.id = c.student_id
                JOIN users u ON u.id = s.user_id
                LEFT JOIN subjects sub ON sub.id = c.subject_id
                WHERE c.cert_code = :code
                LIMIT 1
            ");
            $stmt->execute(['code' => $code]);
            $row = $stmt->fetch();

            if (!$row) {
                $state = 'not_found';
                $response->setStatusCode(404);
            } elseif (($row['status'] ?? 'active') !== 'active') {
                $state = 'revoked';
                $row['issued_on_formatted'] = date('M d, Y', strtotime((string)$row['issued_on']));
                $record = $row;
            } else {
                $state = 'active';
                $row['issued_on_formatted'] = date('M d, Y', strtotime((string)$row['issued_on']));
                $record = $row;
            }
        }

        if ($wantsJson) {
            $statusCode = $state === 'not_found' ? 404 : 200;
            $response->json([
                'valid'        => $state === 'active',
                'status'       => $state,
                'cert_code'    => $code,
                'certificate'  => $record ? [
                    'cert_code'    => $record['cert_code'],
                    'title'        => $record['title'],
                    'student_name' => $record['student_name'],
                    'roll_no'      => $record['roll_no'],
                    'subject_name' => $record['subject_name'],
                    'issued_on'    => $record['issued_on'],
                    'issued_by'    => $record['issued_by'],
                    'status'       => $record['status'],
                ] : null,
            ], $statusCode);
            return;
        }

        View::render('public.verify_certificate', [
            'title'             => 'Verify Certificate - Kalavanta Edutech',
            'verificationState' => $state,
            'searchedCode'      => $code,
            'record'            => $record,
        ], null);
    }

    public static function verificationUrl(string $certCode): string
    {
        $baseUrl = rtrim((string)(getenv('APP_URL') ?: ''), '/');
        if ($baseUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
                || str_contains((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"');
            $baseUrl = ($isHttps ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
        }
        if ($baseUrl === '') {
            $baseUrl = 'https://students.groott.online';
        }
        return $baseUrl . '/verify-certificate/' . rawurlencode($certCode);
    }
}
