<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Logger;

/**
 * 2-Database Online Exam Model:
 *  - Exam catalog & questions (`online_exams`, `online_exam_questions`) -> Content DB (`groott_o1_content`)
 *  - Student exam sessions, answers, snapshots & grades (`online_exam_attempts`) -> Student DB (`groott_o1_student`)
 *
 * Schema creation & seeding are handled exclusively by `database/migrate.php` and `database/seed_full_portal.php`.
 */
class OnlineExam
{
    private static bool $contentAvailable = true;

    public static function isContentAvailable(): bool
    {
        return self::$contentAvailable;
    }

    /**
     * Fetch published online exams from `groott_o1_content` enriched with student enrollments
     * and attempts (plus historical snapshots if an attempted exam was archived/removed).
     */
    public static function getForStudent(int $studentId): array
    {
        $db = Database::getConnection();
        $cdb = Database::getContentConnection();

        // 1. Fetch student's active enrolled subject codes & metadata from Student DB
        $subStmt = $db->query('SELECT id, code, name, instructor_name, instructor_title FROM subjects');
        $subjectsByCode = [];
        foreach ($subStmt->fetchAll() as $s) {
            $subjectsByCode[strtoupper(trim((string)$s['code']))] = $s;
        }

        $enrStmt = $db->prepare("
            SELECT s.code
            FROM student_enrollments se
            JOIN subjects s ON s.id = se.subject_id
            WHERE se.student_id = :sid AND se.status != 'dropped'
        ");
        $enrStmt->execute(['sid' => $studentId]);
        $enrolledCodes = array_flip(array_map(
            static fn($c): string => strtoupper(trim((string)$c)),
            $enrStmt->fetchAll(\PDO::FETCH_COLUMN)
        ));

        // 2. Fetch student's attempts strictly from Student DB
        $attStmt = $db->prepare("
            SELECT * FROM online_exam_attempts
            WHERE student_id = :sid
            ORDER BY id DESC
        ");
        $attStmt->execute(['sid' => $studentId]);
        $attemptsByExam = [];
        foreach ($attStmt->fetchAll() as $att) {
            $attemptsByExam[(int)$att['exam_id']][] = $att;
        }

        // 3. Fetch published exams from Content DB (record availability state cleanly)
        $examsRaw = [];
        if ($cdb) {
            try {
                self::$contentAvailable = true;
                $curStmt = $cdb->query('SELECT id, code, title, instructor_name, instructor_title FROM curricula');
                $curById = [];
                foreach ($curStmt->fetchAll() as $cur) {
                    $curById[(string)$cur['id']] = $cur;
                }

                $examsRaw = $cdb->query("
                    SELECT oe.*,
                           (SELECT COUNT(*) FROM online_exam_questions q WHERE q.exam_id = oe.id) AS question_count
                    FROM online_exams oe
                    WHERE oe.status = 'published' AND oe.deleted_at IS NULL
                    ORDER BY oe.starts_at ASC, oe.id ASC
                ")->fetchAll();

                foreach ($examsRaw as &$er) {
                    $cur = $curById[(string)($er['curriculum_id'] ?? '')] ?? [];
                    $er['curriculum_title'] = $cur['title'] ?? '';
                    $er['curriculum_instructor'] = $cur['instructor_name'] ?? '';
                }
                unset($er);
            } catch (\Throwable $e) {
                Logger::error('online_exam.content_query_failed', ['method' => 'getForStudent', 'error' => $e->getMessage()]);
                self::$contentAvailable = false;
                $examsRaw = [];
            }
        } else {
            self::$contentAvailable = false;
        }

        // Filter to enrolled course codes when student has enrollments
        $exams = [];
        if (!empty($enrolledCodes)) {
            foreach ($examsRaw as $ex) {
                $cc = strtoupper(trim((string)($ex['course_code'] ?? '')));
                if (isset($enrolledCodes[$cc])) {
                    $exams[] = $ex;
                }
            }
        }
        if (empty($exams)) {
            $exams = $examsRaw;
        }

        // Include historical attempted exams missing from active catalog (archived/deleted or during Content outage)
        $presentExamIds = array_flip(array_map(static fn($e): int => (int)$e['id'], $exams));
        foreach ($attemptsByExam as $eid => $attList) {
            if (!isset($presentExamIds[$eid]) && !empty($attList)) {
                $exams[] = self::buildExamFallbackFromAttempt($attList[0]);
            }
        }

        // 4. Combine in PHP domain layer
        $now = time();
        foreach ($exams as &$exam) {
            $eid = (int)$exam['id'];
            $cc = strtoupper(trim((string)($exam['course_code'] ?? '')));
            $subMeta = $subjectsByCode[$cc] ?? [];

            $exam['subject_code'] = $cc;
            $exam['subject_name'] = (string)(($exam['curriculum_title'] ?? '') ?: ($subMeta['name'] ?? $cc));
            $exam['instructor_name'] = (string)(($exam['curriculum_instructor'] ?? '') ?: ($subMeta['instructor_name'] ?? 'Faculty Lead'));

            $examAttempts = $attemptsByExam[$eid] ?? [];
            $latestAttempt = $examAttempts[0] ?? null;
            $completedAttempt = null;
            $activeAttempt = null;

            foreach ($examAttempts as $att) {
                if (in_array($att['status'], ['submitted', 'timed_out'], true) && $completedAttempt === null) {
                    $completedAttempt = $att;
                }
                if ($att['status'] === 'in_progress' && $activeAttempt === null) {
                    $activeAttempt = $att;
                }
            }

            $startsTs = !empty($exam['starts_at']) ? strtotime((string)$exam['starts_at']) : false;
            $endsTs = !empty($exam['ends_at']) ? strtotime((string)$exam['ends_at']) : false;
            $isArchivedSnapshot = !empty($exam['_from_snapshot']);

            if ($completedAttempt !== null && count($examAttempts) >= (int)($exam['max_attempts'] ?? 1)) {
                $exam['availability'] = 'completed';
            } elseif ($activeAttempt !== null) {
                $exam['availability'] = 'in_progress';
            } elseif ($isArchivedSnapshot) {
                $exam['availability'] = 'closed';
            } elseif ($startsTs !== false && $startsTs > $now) {
                $exam['availability'] = 'upcoming';
            } elseif ($endsTs !== false && $endsTs < $now) {
                $exam['availability'] = $completedAttempt !== null ? 'completed' : 'closed';
            } else {
                $exam['availability'] = 'available';
            }

            $exam['rules'] = self::decodeRules($exam['rules_json'] ?? null, $exam);
            $exam['latest_attempt'] = $latestAttempt;
            $exam['completed_attempt'] = $completedAttempt;
            $exam['active_attempt'] = $activeAttempt;
            $exam['attempt_count'] = count($examAttempts);
        }
        unset($exam);

        return $exams;
    }

    /**
     * Lightweight lookup map (exam_id => metadata) from Content DB + Student snapshot fallback.
     * @param int[] $examIds
     */
    public static function getMapByIds(array $examIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $examIds), static fn($id) => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $map = [];
        $cdb = Database::getContentConnection();
        if ($cdb) {
            try {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $cdb->prepare("SELECT id, external_uid, code, course_code, title FROM online_exams WHERE id IN ({$placeholders})");
                $stmt->execute($ids);
                foreach ($stmt->fetchAll() as $row) {
                    $map[(int)$row['id']] = $row;
                }
            } catch (\Throwable $e) {
                Logger::error('online_exam.content_query_failed', ['method' => 'getMapByIds', 'error' => $e->getMessage()]);
                self::$contentAvailable = false;
            }
        } else {
            self::$contentAvailable = false;
        }

        // Fallback to snapshot data stored in Student DB if Content DB missed any ID
        $missingIds = array_values(array_diff($ids, array_keys($map)));
        if (!empty($missingIds)) {
            $db = Database::getConnection();
            $ph = implode(',', array_fill(0, count($missingIds), '?'));
            $stmt = $db->prepare("
                SELECT exam_id AS id,
                       MAX(content_uid) AS external_uid,
                       MAX(exam_code_snapshot) AS code,
                       MAX(course_code_snapshot) AS course_code,
                       MAX(exam_title_snapshot) AS title
                FROM online_exam_attempts
                WHERE exam_id IN ({$ph})
                GROUP BY exam_id
            ");
            $stmt->execute($missingIds);
            foreach ($stmt->fetchAll() as $row) {
                if (!empty($row['title']) || !empty($row['code'])) {
                    $map[(int)$row['id']] = $row;
                }
            }
        }

        return $map;
    }

    public static function findById(int $examId, bool $allowArchived = false): ?array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::$contentAvailable = false;
            return null;
        }

        try {
            $statusClause = $allowArchived ? 'oe.status IS NOT NULL' : "oe.status = 'published' AND oe.deleted_at IS NULL";
            $stmt = $cdb->prepare("
                SELECT oe.*
                FROM online_exams oe
                WHERE oe.id = :id AND {$statusClause}
                LIMIT 1
            ");
            $stmt->execute(['id' => $examId]);
            $exam = $stmt->fetch();
            if (!$exam) {
                return null;
            }

            $cur = [];
            if (!empty($exam['curriculum_id'])) {
                $cStmt = $cdb->prepare('SELECT title, instructor_name, instructor_title FROM curricula WHERE id = :cid LIMIT 1');
                $cStmt->execute(['cid' => (string)$exam['curriculum_id']]);
                $cur = $cStmt->fetch() ?: [];
            }
            $exam['curriculum_title'] = $cur['title'] ?? '';
            $exam['curriculum_instructor'] = $cur['instructor_name'] ?? '';
            $exam['curriculum_instructor_title'] = $cur['instructor_title'] ?? '';

            $cc = strtoupper(trim((string)($exam['course_code'] ?? '')));
            $subMeta = [];
            if ($cc !== '') {
                $db = Database::getConnection();
                $sStmt = $db->prepare('SELECT name, instructor_name, instructor_title FROM subjects WHERE UPPER(code) = :cc LIMIT 1');
                $sStmt->execute(['cc' => $cc]);
                $subMeta = $sStmt->fetch() ?: [];
            }

            $exam['subject_code'] = $cc;
            $exam['subject_name'] = (string)($exam['curriculum_title'] ?: ($subMeta['name'] ?? $cc));
            $exam['instructor_name'] = (string)($exam['curriculum_instructor'] ?: ($subMeta['instructor_name'] ?? 'Faculty Lead'));
            $exam['instructor_title'] = (string)($exam['curriculum_instructor_title'] ?: ($subMeta['instructor_title'] ?? 'Instructor'));
            $exam['rules'] = self::decodeRules($exam['rules_json'] ?? null, $exam);
            return $exam;
        } catch (\Throwable $e) {
            Logger::error('online_exam.content_query_failed', ['method' => 'findById', 'exam_id' => $examId, 'error' => $e->getMessage()]);
            self::$contentAvailable = false;
            return null;
        }
    }

    /**
     * Reconstruct lightweight exam metadata from an attempt snapshot when catalog row is archived/unavailable.
     */
    public static function buildExamFallbackFromAttempt(array $attempt): array
    {
        $questions = json_decode((string)($attempt['questions_snapshot_json'] ?? '[]'), true);
        $qCount = is_array($questions) ? count($questions) : 0;
        $exam = [
            'id'               => (int)$attempt['exam_id'],
            'external_uid'     => $attempt['content_uid'] ?? null,
            'curriculum_id'    => null,
            'course_code'      => (string)($attempt['course_code_snapshot'] ?: 'EXAM'),
            'code'             => (string)($attempt['exam_code_snapshot'] ?: ('EX-' . $attempt['exam_id'])),
            'title'            => (string)($attempt['exam_title_snapshot'] ?: 'Archived Online Assessment'),
            'description'      => 'Attempt summary preserved from immutable exam snapshot.',
            'duration_minutes' => (int)($attempt['duration_minutes_snapshot'] ?: 30),
            'total_marks'      => (float)($attempt['total_marks'] ?: 50.0),
            'passing_marks'    => (float)($attempt['passing_marks_snapshot'] ?: 20.0),
            'negative_marking' => 0.0,
            'max_attempts'     => 1,
            'question_count'   => $qCount,
            'starts_at'        => $attempt['started_at'] ?? null,
            'ends_at'          => $attempt['expires_at'] ?? null,
            'status'           => 'archived',
            '_from_snapshot'   => true,
        ];
        $exam['rules'] = self::decodeRules(null, $exam);
        return $exam;
    }

    public static function getQuestions(int $examId, bool $includeAnswers = false): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

        try {
            $stmt = $cdb->prepare("
                SELECT * FROM online_exam_questions
                WHERE exam_id = :eid
                ORDER BY question_order ASC, id ASC
            ");
            $stmt->execute(['eid' => $examId]);
            $rows = $stmt->fetchAll();

            $questions = [];
            foreach ($rows as $r) {
                $opts = json_decode((string)$r['options_json'], true);
                if (!is_array($opts)) {
                    $opts = [];
                }
                $q = [
                    'id'             => (int)$r['id'],
                    'question_order' => (int)$r['question_order'],
                    'question_text'  => (string)$r['question_text'],
                    'options'        => $opts,
                    'marks'          => (float)$r['marks'],
                ];
                if ($includeAnswers) {
                    $q['correct_option'] = (string)$r['correct_option'];
                    $q['explanation'] = (string)($r['explanation'] ?? '');
                }
                $questions[] = $q;
            }
            return $questions;
        } catch (\Throwable $e) {
            error_log('OnlineExam::getQuestions error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Read questions from an attempt's frozen snapshot first, falling back cleanly to live Content DB.
     */
    public static function getQuestionsForAttempt(array $attempt, bool $includeAnswers = false): array
    {
        if (!empty($attempt['questions_snapshot_json'])) {
            $decoded = json_decode((string)$attempt['questions_snapshot_json'], true);
            if (is_array($decoded) && !empty($decoded)) {
                if ($includeAnswers) {
                    return $decoded;
                }
                return array_map(static function (array $q): array {
                    unset($q['correct_option'], $q['explanation']);
                    return $q;
                }, $decoded);
            }
        }
        return self::getQuestions((int)$attempt['exam_id'], $includeAnswers);
    }

    public static function getAttemptsForStudent(int $examId, int $studentId): array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT * FROM online_exam_attempts
            WHERE exam_id = :eid AND student_id = :sid
            ORDER BY id DESC
        ");
        $stmt->execute(['eid' => $examId, 'sid' => $studentId]);
        return $stmt->fetchAll();
    }

    public static function findAttemptForStudent(int $attemptId, int $studentId): ?array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT * FROM online_exam_attempts
            WHERE id = :id AND student_id = :sid
            LIMIT 1
        ");
        $stmt->execute(['id' => $attemptId, 'sid' => $studentId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Atomically start or resume an exam attempt under a Student DB row lock (`FOR UPDATE`).
     * Captures Content DB question + metadata snapshot before opening the DB write lock.
     */
    public static function startAttempt(array $exam, int $studentId): array
    {
        $examId = (int)$exam['id'];
        // Capture full question snapshot from Content DB BEFORE opening Student transaction lock
        $questionsSnapshot = self::getQuestions($examId, true);
        if (empty($questionsSnapshot)) {
            throw new \RuntimeException('This exam has no published questions yet.');
        }
        $snapshotJson = json_encode($questionsSnapshot, JSON_UNESCAPED_UNICODE);

        $db = Database::getConnection();
        $maxAttempts = max(1, (int)($exam['max_attempts'] ?? 1));
        $durationMins = max(1, (int)($exam['duration_minutes'] ?? 30));

        $db->beginTransaction();
        try {
            $lockStmt = $db->prepare("
                SELECT * FROM online_exam_attempts
                WHERE exam_id = :eid AND student_id = :sid
                ORDER BY id DESC
                FOR UPDATE
            ");
            $lockStmt->execute(['eid' => $examId, 'sid' => $studentId]);
            $lockedAttempts = $lockStmt->fetchAll();

            $nowTs = time();
            foreach ($lockedAttempts as &$att) {
                if ($att['status'] === 'in_progress') {
                    $expTs = strtotime((string)$att['expires_at'] . ' UTC');
                    if ($expTs !== false && $nowTs < $expTs) {
                        $db->commit();
                        return $att;
                    }
                    // Expired while unattended -> auto-finalize inside the same lock
                    $savedAns = json_decode((string)($att['answers_json'] ?? '{}'), true);
                    if (!is_array($savedAns)) {
                        $savedAns = [];
                    }
                    self::gradeLockedAttempt($db, $exam, $att, $savedAns, 'timed_out', (int)$att['tab_switches']);
                    $att['status'] = 'timed_out';
                }
            }
            unset($att);

            if (count($lockedAttempts) >= $maxAttempts) {
                $db->rollBack();
                throw new \RuntimeException('Maximum attempts reached for this exam.');
            }

            $startedAt = gmdate('Y-m-d H:i:s', $nowTs);
            $expiresAt = gmdate('Y-m-d H:i:s', $nowTs + ($durationMins * 60));

            $ins = $db->prepare("
                INSERT INTO online_exam_attempts (
                    exam_id, content_uid, student_id,
                    exam_code_snapshot, exam_title_snapshot, course_code_snapshot,
                    passing_marks_snapshot, duration_minutes_snapshot, questions_snapshot_json,
                    status, answers_json, total_marks, started_at, expires_at
                )
                VALUES (
                    :eid, :cuid, :sid,
                    :ecode, :etitle, :ccode,
                    :pmarks, :dmins, :qsnap,
                    'in_progress', '{}', :tmarks, :started, :expires
                )
            ");
            $ins->execute([
                'eid'     => $examId,
                'cuid'    => $exam['external_uid'] ?? null,
                'sid'     => $studentId,
                'ecode'   => (string)($exam['code'] ?? ''),
                'etitle'  => (string)($exam['title'] ?? ''),
                'ccode'   => (string)($exam['course_code'] ?? ''),
                'pmarks'  => (float)($exam['passing_marks'] ?? 0),
                'dmins'   => $durationMins,
                'qsnap'   => $snapshotJson,
                'tmarks'  => (float)($exam['total_marks'] ?? 0),
                'started' => $startedAt,
                'expires' => $expiresAt,
            ]);

            $newId = (int)$db->lastInsertId();
            $db->commit();
            return self::findAttemptForStudent($newId, $studentId) ?? [];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function saveAnswers(int $attemptId, int $studentId, array $answers, int $tabSwitches = 0): bool
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            UPDATE online_exam_attempts
            SET answers_json = :ans, tab_switches = GREATEST(tab_switches, :tabs)
            WHERE id = :id AND student_id = :sid AND status = 'in_progress'
        ");
        $stmt->execute([
            'ans'  => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'tabs' => max(0, $tabSwitches),
            'id'   => $attemptId,
            'sid'  => $studentId,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Atomically finalize an exam attempt inside a transaction with row lock (`FOR UPDATE`).
     * Idempotent if the attempt was already finalized concurrently.
     */
    public static function finalizeAttempt(array $exam, array $attempt, array $submittedAnswers, string $finalStatus = 'submitted', int $tabSwitches = 0): array
    {
        $attemptId = (int)$attempt['id'];
        $studentId = (int)$attempt['student_id'];
        $db = Database::getConnection();

        // Pre-load live questions outside transaction only if attempt has no snapshot
        $fallbackQuestions = empty($attempt['questions_snapshot_json'])
            ? self::getQuestions((int)$exam['id'], true)
            : [];

        $db->beginTransaction();
        try {
            $lockStmt = $db->prepare("
                SELECT * FROM online_exam_attempts
                WHERE id = :id AND student_id = :sid
                LIMIT 1 FOR UPDATE
            ");
            $lockStmt->execute(['id' => $attemptId, 'sid' => $studentId]);
            $locked = $lockStmt->fetch();

            if (!$locked) {
                $db->rollBack();
                return $attempt;
            }

            if ($locked['status'] !== 'in_progress') {
                $db->commit();
                return $locked;
            }

            self::gradeLockedAttempt($db, $exam, $locked, $submittedAnswers, $finalStatus, $tabSwitches, $fallbackQuestions);
            $db->commit();
            return self::findAttemptForStudent($attemptId, $studentId) ?? $locked;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function gradeLockedAttempt(
        \PDO $db,
        array $exam,
        array $lockedAttempt,
        array $submittedAnswers,
        string $finalStatus,
        int $tabSwitches,
        array $fallbackQuestions = []
    ): void {
        $questions = self::getQuestionsForAttempt($lockedAttempt, true);
        if (empty($questions)) {
            $questions = $fallbackQuestions ?: self::getQuestions((int)$exam['id'], true);
        }

        $negative = (float)($exam['negative_marking'] ?? 0);
        $score = 0.0;
        $totalMarks = 0.0;
        $correctCount = 0;
        $wrongCount = 0;

        $cleanAnswers = [];
        foreach ($questions as $q) {
            $qid = (string)$q['id'];
            $qMarks = (float)$q['marks'];
            $totalMarks += $qMarks;

            $chosen = isset($submittedAnswers[$qid]) ? strtoupper(trim((string)$submittedAnswers[$qid])) : '';
            if ($chosen !== '') {
                $cleanAnswers[$qid] = $chosen;
                if ($chosen === strtoupper((string)($q['correct_option'] ?? ''))) {
                    $score += $qMarks;
                    $correctCount++;
                } else {
                    $score -= $negative;
                    $wrongCount++;
                }
            }
        }

        if ($totalMarks <= 0) {
            $totalMarks = (float)($exam['total_marks'] ?? $lockedAttempt['total_marks'] ?? 0);
        }
        $score = max(0.0, round($score, 2));
        $status = in_array($finalStatus, ['submitted', 'timed_out'], true) ? $finalStatus : 'submitted';

        $stmt = $db->prepare("
            UPDATE online_exam_attempts
            SET status = :st,
                answers_json = :ans,
                score = :score,
                total_marks = :tmarks,
                correct_count = :cc,
                wrong_count = :wc,
                submitted_at = :sub_at,
                tab_switches = GREATEST(tab_switches, :tabs)
            WHERE id = :id AND student_id = :sid AND status = 'in_progress'
        ");
        $stmt->execute([
            'st'     => $status,
            'ans'    => json_encode($cleanAnswers, JSON_UNESCAPED_UNICODE),
            'score'  => $score,
            'tmarks' => $totalMarks,
            'cc'     => $correctCount,
            'wc'     => $wrongCount,
            'sub_at' => gmdate('Y-m-d H:i:s'),
            'tabs'   => max(0, $tabSwitches),
            'id'     => (int)$lockedAttempt['id'],
            'sid'    => (int)$lockedAttempt['student_id'],
        ]);
    }

    private static function decodeRules(?string $json, array $exam): array
    {
        $decoded = $json ? json_decode($json, true) : null;
        if (is_array($decoded) && !empty($decoded)) {
            return $decoded;
        }
        $mins = (int)($exam['duration_minutes'] ?? 30);
        $neg = (float)($exam['negative_marking'] ?? 0);
        return [
            "You have {$mins} minutes to complete all questions once you click Start Exam.",
            'The countdown timer starts immediately upon launching the exam and auto-submits when time expires.',
            'Do not refresh, close the browser tab, or navigate away during an active examination session.',
            'Each multiple-choice question has one best answer; use the Question Navigator to review flagged items.',
            $neg > 0
                ? "Negative marking applies: {$neg} mark(s) will be deducted for each incorrect answer."
                : 'There is no negative marking for incorrect answers.',
            'Ensure a stable internet connection before beginning. Unfair practices or tab switching are logged.',
        ];
    }
}
