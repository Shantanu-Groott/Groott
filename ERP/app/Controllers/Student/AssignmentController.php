<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Csrf;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\ContentCatalog;
use App\Models\Student;
use App\Services\AuditService;
use App\Services\Logger;

class AssignmentController
{
    private const MAX_UPLOAD_BYTES = 15728640; // 15 MB
    private const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx',
        'zip', 'tar', 'gz', 'txt', 'md', 'csv', 'json',
        'png', 'jpg', 'jpeg', 'webp', 'py', 'html', 'sql',
    ];

    private const BLOCKED_MIMES = [
        'application/x-httpd-php',
        'text/x-php',
        'application/x-php',
        'application/x-executable',
        'application/x-dosexec',
        'application/x-msdownload',
        'application/x-msdos-program',
        'application/x-sharedlib',
        'application/x-shellscript',
        'text/x-shellscript',
        'application/x-bat',
    ];

    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $db = Database::getConnection();

        $enrollStmt = $db->prepare("
            SELECT se.subject_id, se.status AS enrollment_status, s.code AS subject_code, s.name AS subject_name
            FROM student_enrollments se
            JOIN subjects s ON se.subject_id = s.id
            WHERE se.student_id = :sid AND se.status != 'dropped'
        ");
        $enrollStmt->execute(['sid' => $studentId]);
        $enrolledCourses = [];
        foreach ($enrollStmt->fetchAll() as $er) {
            $enrolledCourses[strtoupper(trim((string)$er['subject_code']))] = $er;
        }

        $submissionMap = [];
        $dbError = null;
        try {
            $subStmt = $db->prepare('SELECT * FROM assessment_submissions WHERE student_id = :sid');
            $subStmt->execute(['sid' => $studentId]);
            foreach ($subStmt->fetchAll() as $sub) {
                $submissionMap[(string)$sub['assignment_id']] = $sub;
            }
        } catch (\Throwable $e) {
            Logger::error('assignment.submissions_fetch_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $response->setStatusCode(503);
            $dbError = 'Your saved assignment submissions could not be loaded from the student database.';
        }

        $cmsCurricula = ContentCatalog::getCurriculaByCode();
        $contentAvailable = ContentCatalog::isAvailable();

        $assignments = [];
        $seenAssignmentIds = [];
        $courseOptions = [];
        $pendingCount = 0;
        $submittedCount = 0;
        $gradedCount = 0;
        $gradedPctSum = 0.0;
        $todayStart = strtotime(date('Y-m-d'));

        foreach ($cmsCurricula as $code => $cur) {
            if (!isset($enrolledCourses[$code])) {
                continue;
            }

            $courseName = (string)($cur['title'] ?: ($enrolledCourses[$code]['subject_name'] ?? $code));

            foreach (($cur['assignments'] ?? []) as $a) {
                $aId = (string)$a['id'];
                $seenAssignmentIds[$aId] = true;
                $sub = $submissionMap[$aId] ?? null;
                $rawStatus = $sub ? strtolower(trim((string)($sub['status'] ?? 'submitted'))) : 'pending';
                if (!in_array($rawStatus, ['pending', 'submitted', 'graded'], true)) {
                    $rawStatus = 'submitted';
                }

                $maxScore = (int)($a['max_score'] ?? 100);
                if ($maxScore <= 0) {
                    $maxScore = 100;
                }

                $dueRaw = trim((string)($a['due_date'] ?? ''));
                $dueTs = $dueRaw !== '' ? strtotime($dueRaw) : false;
                $dueFormatted = $dueTs ? date('M d, Y', $dueTs) : 'No due date';
                $isOverdue = ($rawStatus === 'pending' && $dueTs !== false && $dueTs < $todayStart);

                if ($rawStatus === 'graded') {
                    $gradedCount++;
                    if (isset($sub['score']) && $sub['score'] !== null) {
                        $gradedPctSum += (((float)$sub['score']) / $maxScore) * 100.0;
                    }
                } elseif ($rawStatus === 'submitted') {
                    $submittedCount++;
                } else {
                    $pendingCount++;
                }

                $subAtFormatted = '';
                if (!empty($sub['submitted_at'])) {
                    $stTs = strtotime((string)$sub['submitted_at'] . ' UTC');
                    $subAtFormatted = $stTs ? date('M d, Y · g:i A', $stTs) : (string)$sub['submitted_at'];
                }

                $modeRaw = $a['submission_mode'] ?? $a['submission_type'] ?? $a['answer_type'] ?? $a['allowed_submission_types'] ?? 'both';
                $submissionMode = self::normalizeSubmissionMode((string)$modeRaw);

                $instructions = trim((string)($a['instructions'] ?? ''));
                $questionText = trim((string)($a['question_text'] ?? $a['question'] ?? $a['prompt'] ?? ''));
                if ($questionText === '') {
                    $questionText = $instructions !== '' ? $instructions : 'Refer to the module materials and submit your completed assignment work.';
                }

                $fileName = trim((string)($sub['file_name'] ?? ''));
                $hasStoredFile = ($fileName !== '' && $this->resolveStoredFilePath($studentId, $aId, $fileName) !== null);

                $courseOptions[$code] = $courseName;

                $assignments[] = [
                    'id'                    => $aId,
                    'title'                 => (string)($a['title'] ?? 'Untitled Assignment'),
                    'course_code'           => $code,
                    'course_name'           => $courseName,
                    'module_title'          => (string)($a['module_title'] ?? 'Coursework'),
                    'instructions'          => $instructions,
                    'question_text'         => $questionText,
                    'submission_mode'       => $submissionMode,
                    'submission_mode_label' => self::submissionModeLabel($submissionMode),
                    'due_date'              => $dueRaw,
                    'due_ts'                => $dueTs ? (int)$dueTs : PHP_INT_MAX,
                    'due_formatted'         => $dueFormatted,
                    'is_overdue'            => $isOverdue,
                    'max_score'             => $maxScore,
                    'status'                => $rawStatus,
                    'github_url'            => (string)($sub['github_url'] ?? ''),
                    'file_name'             => $fileName,
                    'file_download_url'     => $hasStoredFile ? ('/student/assignments/file?assignment_id=' . urlencode($aId)) : '',
                    'comments'              => (string)($sub['comments'] ?? ''),
                    'score'                 => isset($sub['score']) && $sub['score'] !== null ? (int)$sub['score'] : null,
                    'grade'                 => (string)($sub['grade'] ?? ''),
                    'feedback'              => (string)($sub['feedback'] ?? ''),
                    'graded_by'             => (string)($sub['graded_by'] ?? ''),
                    'submitted_at_formatted'=> $subAtFormatted,
                ];
            }
        }

        // Preserve submitted/graded assignments from snapshots when archived/deleted in Content DB or during outage
        foreach ($submissionMap as $aId => $sub) {
            if (isset($seenAssignmentIds[$aId])) {
                continue;
            }
            $rawStatus = strtolower(trim((string)($sub['status'] ?? 'submitted')));
            if (!in_array($rawStatus, ['submitted', 'graded', 'resubmit_requested'], true)) {
                $rawStatus = 'submitted';
            }
            $maxScore = (int)($sub['max_score_snapshot'] ?? 100);
            if ($maxScore <= 0) {
                $maxScore = 100;
            }
            if ($rawStatus === 'graded') {
                $gradedCount++;
                if (isset($sub['score']) && $sub['score'] !== null) {
                    $gradedPctSum += (((float)$sub['score']) / $maxScore) * 100.0;
                }
            } else {
                $submittedCount++;
            }
            $cc = strtoupper(trim((string)($sub['course_code'] ?? 'COURSE')));
            $courseName = $enrolledCourses[$cc]['subject_name'] ?? $cc;
            $courseOptions[$cc] = $courseName;
            $dueRaw = trim((string)($sub['due_date_snapshot'] ?? ''));
            $dueTs = $dueRaw !== '' ? strtotime($dueRaw) : false;
            $subAtFormatted = '';
            if (!empty($sub['submitted_at'])) {
                $stTs = strtotime((string)$sub['submitted_at'] . ' UTC');
                $subAtFormatted = $stTs ? date('M d, Y · g:i A', $stTs) : (string)$sub['submitted_at'];
            }
            $fileName = trim((string)($sub['file_name'] ?? ''));
            $hasStoredFile = ($fileName !== '' && $this->resolveStoredFilePath($studentId, $aId, $fileName) !== null);

            $assignments[] = [
                'id'                    => $aId,
                'title'                 => (string)($sub['assignment_title_snapshot'] ?: ('Archived Assignment (' . $aId . ')')),
                'course_code'           => $cc,
                'course_name'           => $courseName,
                'module_title'          => 'Archived Coursework',
                'instructions'          => 'Your submission record is preserved safely via snapshot.',
                'question_text'         => 'Original assignment prompt was archived or temporarily unavailable.',
                'submission_mode'       => 'both',
                'submission_mode_label' => 'Archived Record',
                'due_date'              => $dueRaw,
                'due_ts'                => $dueTs ? (int)$dueTs : PHP_INT_MAX,
                'due_formatted'         => $dueTs ? date('M d, Y', $dueTs) : 'Archived',
                'is_overdue'            => false,
                'max_score'             => $maxScore,
                'status'                => $rawStatus,
                'github_url'            => (string)($sub['github_url'] ?? ''),
                'file_name'             => $fileName,
                'file_download_url'     => $hasStoredFile ? ('/student/assignments/file?assignment_id=' . urlencode($aId)) : '',
                'comments'              => (string)($sub['comments'] ?? ''),
                'score'                 => isset($sub['score']) && $sub['score'] !== null ? (int)$sub['score'] : null,
                'grade'                 => (string)($sub['grade'] ?? ''),
                'feedback'              => (string)($sub['feedback'] ?? ''),
                'graded_by'             => (string)($sub['graded_by'] ?? ''),
                'submitted_at_formatted'=> $subAtFormatted,
            ];
        }

        usort($assignments, static function (array $x, array $y): int {
            if ($x['due_ts'] !== $y['due_ts']) {
                return $x['due_ts'] <=> $y['due_ts'];
            }
            return strcmp($x['title'], $y['title']);
        });

        $avgGradedPct = $gradedCount > 0 ? round($gradedPctSum / $gradedCount, 1) : null;
        $pagination = Paginator::paginate($assignments, max(1, (int)$request->input('page', 1)), 12);

        View::render('student.assignments', [
            'title'             => 'Assignments - Kalavanta Edutech',
            'headerTitle'       => 'Assignments',
            'headerSubtitle'    => 'Track coursework deadlines, inspect questions, and submit your answers',
            'headerIcon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 14l2 2 4-4"/></svg>',
            'searchPlaceholder' => 'Search assignments...',
            'student'           => $student,
            'assignments'       => $pagination['items'],
            'pagination'        => $pagination,
            'courseOptions'     => $courseOptions,
            'totalAssignments'  => count($assignments),
            'pendingCount'      => $pendingCount,
            'submittedCount'    => $submittedCount,
            'gradedCount'       => $gradedCount,
            'avgGradedPct'      => $avgGradedPct,
            'contentAvailable'  => $contentAvailable,
            'dbUnavailableMsg'  => $dbError,
        ], 'student');
    }

    public function submit(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired.'], 419);
            return;
        }

        $student = Student::requireCurrent($response, true);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));

        $assignmentId = trim((string)$request->input('assignment_id', ''));
        $githubRaw = trim((string)$request->input('github_url', ''));
        $comments = trim((string)$request->input('comments', ''));
        $uploadedFile = $request->file('submission_file');

        if ($assignmentId === '') {
            $response->json(['success' => false, 'message' => 'Invalid assignment identifier.'], 422);
            return;
        }

        $cdb = Database::getContentConnection();
        if (!$cdb) {
            $response->json(['success' => false, 'message' => 'Content catalog unavailable.'], 503);
            return;
        }

        $aStmt = $cdb->prepare(
            "SELECT a.*, c.code AS course_code
             FROM assignments a
             JOIN curricula c ON c.id = a.course_id
             WHERE a.id = :id AND a.status = 'published' AND a.deleted_at IS NULL
             LIMIT 1"
        );
        $aStmt->execute(['id' => $assignmentId]);
        $assignment = $aStmt->fetch();
        if (!$assignment) {
            $response->json(['success' => false, 'message' => 'Assignment not found or unpublished.'], 404);
            return;
        }

        $db = Database::getConnection();
        $enrStmt = $db->prepare(
            "SELECT se.id FROM student_enrollments se
             JOIN subjects s ON s.id = se.subject_id
             WHERE se.student_id = :sid AND UPPER(s.code) = UPPER(:code) AND se.status != 'dropped'
             LIMIT 1"
        );
        $enrStmt->execute(['sid' => $studentId, 'code' => (string)$assignment['course_code']]);
        if (!$enrStmt->fetch()) {
            $response->json(['success' => false, 'message' => 'You must be enrolled in this course to submit assignments.'], 403);
            return;
        }

        $modeRaw = $assignment['submission_mode'] ?? $assignment['submission_type'] ?? $assignment['answer_type'] ?? $assignment['allowed_submission_types'] ?? 'both';
        $mode = self::normalizeSubmissionMode((string)$modeRaw);

        $githubUrl = Validator::safeHttpUrl($githubRaw);
        if ($githubRaw !== '' && $githubUrl === null) {
            $response->json(['success' => false, 'message' => 'Submission URL must be a valid http:// or https:// link.'], 422);
            return;
        }
        if ($mode === 'file') {
            $githubUrl = null;
        }

        // Validate file upload prior to opening DB transaction
        $hasNewFile = is_array($uploadedFile) && isset($uploadedFile['error']) && (int)$uploadedFile['error'] !== UPLOAD_ERR_NO_FILE;
        $savedFileMeta = null;

        $db->beginTransaction();
        try {
            $existingStmt = $db->prepare('SELECT * FROM assessment_submissions WHERE assignment_id = :aid AND student_id = :sid LIMIT 1 FOR UPDATE');
            $existingStmt->execute(['aid' => $assignmentId, 'sid' => $studentId]);
            $existing = $existingStmt->fetch();

            if ($existing && ($existing['status'] ?? '') === 'graded') {
                $db->rollBack();
                $response->json(['success' => false, 'message' => 'This assignment has already been graded.'], 409);
                return;
            }

            $storedFileName = $existing ? (string)($existing['file_name'] ?? '') : '';
            $storedMime     = $existing ? ($existing['file_mime'] ?? null) : null;
            $storedSize     = $existing ? ($existing['file_size'] ?? null) : null;
            $storedPath     = $existing ? ($existing['storage_path'] ?? null) : null;

            if ($hasNewFile) {
                if ($mode === 'link') {
                    $db->rollBack();
                    $response->json(['success' => false, 'message' => 'This assignment accepts only a submission link.'], 422);
                    return;
                }
                $savedFileMeta = $this->handleUploadedFile($studentId, $assignmentId, $uploadedFile);
                if (!$savedFileMeta['ok']) {
                    $db->rollBack();
                    $response->json(['success' => false, 'message' => $savedFileMeta['error']], 422);
                    return;
                }
                $storedFileName = $savedFileMeta['file_name'];
                $storedMime     = $savedFileMeta['file_mime'];
                $storedSize     = $savedFileMeta['file_size'];
                $storedPath     = $savedFileMeta['storage_path'];
            }

            $cleanupStaged = static function () use (&$savedFileMeta): void {
                if (is_array($savedFileMeta) && !empty($savedFileMeta['staged_abs_path']) && is_file((string)$savedFileMeta['staged_abs_path'])) {
                    @unlink((string)$savedFileMeta['staged_abs_path']);
                }
            };

            $finalLink = ($mode === 'file') ? null : ($githubUrl ?: null);
            $finalFile = ($mode === 'link') ? null : ($storedFileName !== '' ? $storedFileName : null);

            if ($mode === 'link' && $finalLink === null) {
                $db->rollBack();
                $cleanupStaged();
                $response->json(['success' => false, 'message' => 'Please enter a valid http:// or https:// submission link.'], 422);
                return;
            }
            if ($mode === 'file' && $finalFile === null) {
                $db->rollBack();
                $cleanupStaged();
                $response->json(['success' => false, 'message' => 'Please upload your assignment file.'], 422);
                return;
            }
            if ($mode === 'both' && $finalLink === null && $finalFile === null && $comments === '') {
                $db->rollBack();
                $cleanupStaged();
                $response->json(['success' => false, 'message' => 'Please provide a submission link, upload a file, or enter answer remarks.'], 422);
                return;
            }

            $contentUid = $assignment['external_uid'] ?? null;
            $courseCode = strtoupper(trim((string)($assignment['course_code'] ?? '')));
            $titleSnap  = mb_substr((string)($assignment['title'] ?? ''), 0, 255);
            $maxSnap    = (int)($assignment['max_score'] ?? 100);
            $dueSnap    = !empty($assignment['due_date']) ? (string)$assignment['due_date'] : null;

            if ($existing) {
                $db->prepare(
                    "UPDATE assessment_submissions
                     SET content_uid = COALESCE(:cuid, content_uid),
                         course_code = :ccode,
                         assignment_title_snapshot = :tsnap,
                         max_score_snapshot = :msnap,
                         due_date_snapshot = :dsnap,
                         github_url = :url,
                         file_name = :fname,
                         file_mime = :fmime,
                         file_size = :fsize,
                         storage_path = :spath,
                         comments = :comm,
                         submitted_at = UTC_TIMESTAMP(),
                         status = 'submitted'
                     WHERE id = :id"
                )->execute([
                    'cuid'  => $contentUid,
                    'ccode' => $courseCode,
                    'tsnap' => $titleSnap,
                    'msnap' => $maxSnap,
                    'dsnap' => $dueSnap,
                    'url'   => $finalLink !== null ? mb_substr($finalLink, 0, 512) : null,
                    'fname' => $finalFile !== null ? mb_substr($finalFile, 0, 255) : null,
                    'fmime' => $storedMime,
                    'fsize' => $storedSize,
                    'spath' => $storedPath,
                    'comm'  => $comments !== '' ? $comments : null,
                    'id'    => (int)$existing['id'],
                ]);
                $subId = (int)$existing['id'];
            } else {
                $db->prepare(
                    "INSERT INTO assessment_submissions (
                        assignment_id, content_uid, student_id, course_code,
                        assignment_title_snapshot, max_score_snapshot, due_date_snapshot,
                        file_name, file_mime, file_size, storage_path,
                        github_url, comments, submitted_at, status
                     )
                     VALUES (
                        :aid, :cuid, :sid, :ccode,
                        :tsnap, :msnap, :dsnap,
                        :fname, :fmime, :fsize, :spath,
                        :url, :comm, UTC_TIMESTAMP(), 'submitted'
                     )"
                )->execute([
                    'aid'   => $assignmentId,
                    'cuid'  => $contentUid,
                    'sid'   => $studentId,
                    'ccode' => $courseCode,
                    'tsnap' => $titleSnap,
                    'msnap' => $maxSnap,
                    'dsnap' => $dueSnap,
                    'fname' => $finalFile !== null ? mb_substr($finalFile, 0, 255) : null,
                    'fmime' => $storedMime,
                    'fsize' => $storedSize,
                    'spath' => $storedPath,
                    'url'   => $finalLink !== null ? mb_substr($finalLink, 0, 512) : null,
                    'comm'  => $comments !== '' ? $comments : null,
                ]);
                $subId = (int)$db->lastInsertId();
            }

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if (is_array($savedFileMeta) && !empty($savedFileMeta['staged_abs_path']) && is_file((string)$savedFileMeta['staged_abs_path'])) {
                @unlink((string)$savedFileMeta['staged_abs_path']);
            }
            Logger::error('assignment.submit_failed', ['student_id' => $studentId, 'assignment_id' => $assignmentId, 'error' => $e->getMessage()]);
            $response->json(['success' => false, 'message' => 'Failed to persist submission safely. Please retry.'], 500);
            return;
        }

        // Only after DB commit succeeds: promote staged file into place & clean up superseded files
        if (is_array($savedFileMeta) && !empty($savedFileMeta['staged_abs_path']) && !empty($savedFileMeta['dest_abs_path'])) {
            $this->finalizeStagedUpload(
                (string)$savedFileMeta['upload_dir'],
                (string)$savedFileMeta['staged_abs_path'],
                (string)$savedFileMeta['dest_abs_path'],
                (string)$savedFileMeta['file_name']
            );
        }

        AuditService::log($userId, 'assignment.submitted', 'assessment_submission', $subId, ['assignment_id' => $assignmentId]);

        $response->json([
            'success'       => true,
            'message'       => "Submitted \"{$assignment['title']}\" for faculty evaluation.",
            'submission_id' => $subId,
            'status'        => 'submitted',
        ]);
    }

    public function downloadFile(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }

        $studentId = (int)$student['id'];
        $assignmentId = trim((string)$request->input('assignment_id', ''));
        if ($assignmentId === '') {
            $response->setStatusCode(400);
            echo 'Missing assignment reference.';
            return;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT file_name FROM assessment_submissions WHERE assignment_id = :aid AND student_id = :sid LIMIT 1');
        $stmt->execute(['aid' => $assignmentId, 'sid' => $studentId]);
        $row = $stmt->fetch();
        $fileName = trim((string)($row['file_name'] ?? ''));

        $path = $fileName !== '' ? $this->resolveStoredFilePath($studentId, $assignmentId, $fileName) : null;
        if ($path === null || !is_file($path)) {
            $response->setStatusCode(404);
            echo 'Uploaded file not found.';
            return;
        }

        $safeDownloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($fileName));
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safeDownloadName . '"');
        header('Content-Length: ' . (string)filesize($path));
        header('X-Content-Type-Options: nosniff');
        readfile($path);
    }

    private function handleUploadedFile(int $studentId, string $assignmentId, array $file): array
    {
        $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File upload failed (error code ' . $err . ').'];
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            return ['ok' => false, 'error' => 'Uploaded file must be between 1 byte and 15 MB.'];
        }

        $origName = basename((string)($file['name'] ?? 'submission'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            Logger::security('upload.rejected_extension', ['student_id' => $studentId, 'ext' => $ext]);
            return ['ok' => false, 'error' => 'Unsupported file type. Allowed: ' . implode(', ', self::ALLOWED_EXTENSIONS) . '.'];
        }

        // Inspect actual MIME/magic bytes via fileinfo (or signature fallback when ext-fileinfo is disabled)
        $detectedMime = 'application/octet-stream';
        $tmpPath = (string)($file['tmp_name'] ?? '');
        $inspectedMime = false;
        if (function_exists('finfo_open') && is_file($tmpPath)) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $m = @finfo_file($finfo, $tmpPath);
                @finfo_close($finfo);
                if (is_string($m) && $m !== '') {
                    $detectedMime = strtolower(trim($m));
                    $inspectedMime = true;
                }
            }
        }
        if (!$inspectedMime && is_file($tmpPath)) {
            $head = @file_get_contents($tmpPath, false, null, 0, 16) ?: '';
            if (str_starts_with($head, '%PDF-')) {
                $detectedMime = 'application/pdf';
            } elseif (preg_match('/<\?(php|=)/i', $head)) {
                $detectedMime = 'text/x-php';
            } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && function_exists('getimagesize')) {
                $imgInfo = @getimagesize($tmpPath);
                if (is_array($imgInfo) && !empty($imgInfo['mime'])) {
                    $detectedMime = strtolower((string)$imgInfo['mime']);
                }
            }
        }

        if (in_array($detectedMime, self::BLOCKED_MIMES, true)) {
            Logger::security('upload.rejected_mime', ['student_id' => $studentId, 'ext' => $ext, 'mime' => $detectedMime]);
            return ['ok' => false, 'error' => 'Uploaded file content failed security inspection.'];
        }

        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && !str_starts_with($detectedMime, 'image/')) {
            Logger::security('upload.rejected_image_mismatch', ['student_id' => $studentId, 'ext' => $ext, 'mime' => $detectedMime]);
            return ['ok' => false, 'error' => 'Image file extension does not match its content signature.'];
        }
        if ($ext === 'pdf' && !in_array($detectedMime, ['application/pdf', 'application/x-pdf'], true)) {
            Logger::security('upload.rejected_pdf_mismatch', ['student_id' => $studentId, 'mime' => $detectedMime]);
            return ['ok' => false, 'error' => 'Uploaded .pdf file is not a valid PDF document.'];
        }

        $safeBase = preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
        $safeBase = trim((string)$safeBase, '._-');
        if ($safeBase === '') {
            $safeBase = 'assignment_work';
        }
        $finalName = mb_substr($safeBase, 0, 180) . '.' . $ext;

        $dir = $this->uploadDirFor($studentId, $assignmentId);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Unable to initialize assignment upload directory.'];
        }

        // Stage upload to a temporary name without touching any existing submission files
        // until after the database transaction commits cleanly.
        $stagedName = '.tmp_' . bin2hex(random_bytes(8)) . '_' . $finalName;
        $stagedDest = $dir . DIRECTORY_SEPARATOR . $stagedName;
        $finalDest  = $dir . DIRECTORY_SEPARATOR . $finalName;

        if (!$this->storeUploadedTempFile((string)$file['tmp_name'], $stagedDest)) {
            if (is_file($stagedDest)) {
                @unlink($stagedDest);
            }
            return ['ok' => false, 'error' => 'Failed to save uploaded file cleanly.'];
        }

        return [
            'ok'              => true,
            'file_name'       => $finalName,
            'file_mime'       => mb_substr($detectedMime, 0, 120),
            'file_size'       => $size,
            'storage_path'    => 'assignments/' . $studentId . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $assignmentId) . '/' . $finalName,
            'upload_dir'      => $dir,
            'staged_abs_path' => $stagedDest,
            'dest_abs_path'   => $finalDest,
        ];
    }

    /**
     * Move PHP uploaded temp file to staged destination (protected hook for testability).
     */
    protected function storeUploadedTempFile(string $tmpName, string $stagedDest): bool
    {
        return move_uploaded_file($tmpName, $stagedDest);
    }

    /**
     * Promote staged file into final destination only after DB commit, then remove stale prior uploads.
     */
    private function finalizeStagedUpload(string $dir, string $stagedDest, string $finalDest, string $finalName): void
    {
        if (!is_file($stagedDest)) {
            return;
        }
        if (!@rename($stagedDest, $finalDest)) {
            Logger::error('assignment.upload_promote_failed', ['staged' => $stagedDest, 'dest' => $finalDest]);
            return;
        }
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $oldFile) {
            if (!is_file($oldFile)) {
                continue;
            }
            $base = basename($oldFile);
            if ($base !== $finalName && !str_starts_with($base, '.tmp_')) {
                @unlink($oldFile);
            }
        }
    }

    private function uploadDirFor(int $studentId, string $assignmentId): string
    {
        $safeAssign = preg_replace('/[^A-Za-z0-9_-]/', '_', $assignmentId);
        return ROOT_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'assignments' . DIRECTORY_SEPARATOR . $studentId . DIRECTORY_SEPARATOR . $safeAssign;
    }

    private function resolveStoredFilePath(int $studentId, string $assignmentId, string $fileName): ?string
    {
        $dir = $this->uploadDirFor($studentId, $assignmentId);
        $candidate = $dir . DIRECTORY_SEPARATOR . basename($fileName);
        return is_file($candidate) ? $candidate : null;
    }

    public static function normalizeSubmissionMode(string $raw): string
    {
        $norm = strtolower(trim($raw));
        if (in_array($norm, ['link', 'url', 'github', 'link_only', 'url_only'], true)) {
            return 'link';
        }
        if (in_array($norm, ['file', 'upload', 'file_only', 'upload_only', 'document'], true)) {
            return 'file';
        }
        return 'both';
    }

    public static function submissionModeLabel(string $mode): string
    {
        return match ($mode) {
            'link'  => 'Link Only',
            'file'  => 'File Upload Only',
            default => 'Link & File Upload',
        };
    }
}
