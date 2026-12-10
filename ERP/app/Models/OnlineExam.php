<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * 2-Database Online Exam Model:
 *  - Exam catalog & questions (`online_exams`, `online_exam_questions`) -> Content DB (`groott_o1_content`)
 *  - Student exam sessions, answers & grades (`online_exam_attempts`)      -> Student DB (`groott_o1_student`)
 */
class OnlineExam
{
    private static bool $schemaChecked = false;

    public static function ensureReady(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        $db = Database::getConnection();
        self::ensureStudentSchema($db);

        $cdb = Database::getContentConnection();
        if ($cdb) {
            self::ensureContentSchema($cdb);
            self::seedContentIfEmpty($cdb);
        }

        self::$schemaChecked = true;
    }

    /**
     * Fetch published online exams from `groott_o1_content` enriched with student enrollments
     * and attempts from `groott_o1_student`. Never uses cross-DB SQL JOINs.
     */
    public static function getForStudent(int $studentId): array
    {
        self::ensureReady();
        $db = Database::getConnection();
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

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
        $enrolledCodes = array_flip(array_map(static fn($c): string => strtoupper(trim((string)$c)), $enrStmt->fetchAll(\PDO::FETCH_COLUMN)));

        // 2. Fetch published exams, question counts, and curriculum metadata from Content DB
        //    (combined in PHP so mixed table collations like utf8mb4_0900_ai_ci vs utf8mb4_unicode_ci never collide)
        $curStmt = $cdb->query('SELECT id, code, title, instructor_name, instructor_title FROM curricula');
        $curById = [];
        foreach ($curStmt->fetchAll() as $cur) {
            $curById[(string)$cur['id']] = $cur;
        }

        $examsRaw = $cdb->query("
            SELECT oe.*,
                   (SELECT COUNT(*) FROM online_exam_questions q WHERE q.exam_id = oe.id) AS question_count
            FROM online_exams oe
            WHERE oe.status = 'published'
            ORDER BY oe.starts_at ASC, oe.id ASC
        ")->fetchAll();

        foreach ($examsRaw as &$er) {
            $cur = $curById[(string)($er['curriculum_id'] ?? '')] ?? [];
            $er['curriculum_title'] = $cur['title'] ?? '';
            $er['curriculum_instructor'] = $cur['instructor_name'] ?? '';
        }
        unset($er);

        // Filter to enrolled course codes when the student has enrollments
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

        // 3. Fetch student's attempts strictly from Student DB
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

        // 4. Combine in PHP domain layer
        $now = time();
        foreach ($exams as &$exam) {
            $eid = (int)$exam['id'];
            $cc = strtoupper(trim((string)($exam['course_code'] ?? '')));
            $subMeta = $subjectsByCode[$cc] ?? [];

            $exam['subject_code'] = $cc;
            $exam['subject_name'] = (string)($exam['curriculum_title'] ?: ($subMeta['name'] ?? $cc));
            $exam['instructor_name'] = (string)($exam['curriculum_instructor'] ?: ($subMeta['instructor_name'] ?? 'Faculty Lead'));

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

            if ($completedAttempt !== null && count($examAttempts) >= (int)$exam['max_attempts']) {
                $exam['availability'] = 'completed';
            } elseif ($activeAttempt !== null) {
                $exam['availability'] = 'in_progress';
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
     * Lightweight lookup map (exam_id => metadata) from Content DB for activity timelines.
     * @param int[] $examIds
     */
    public static function getMapByIds(array $examIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $examIds), static fn($id) => $id > 0)));
        if (empty($ids)) {
            return [];
        }
        self::ensureReady();
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $cdb->prepare("SELECT id, code, course_code, title FROM online_exams WHERE id IN ({$placeholders})");
        $stmt->execute($ids);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['id']] = $row;
        }
        return $map;
    }

    public static function findById(int $examId): ?array
    {
        self::ensureReady();
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return null;
        }

        $stmt = $cdb->prepare("
            SELECT oe.*
            FROM online_exams oe
            WHERE oe.id = :id AND oe.status = 'published'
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
    }

    public static function getQuestions(int $examId, bool $includeAnswers = false): array
    {
        self::ensureReady();
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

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
    }

    public static function getAttemptsForStudent(int $examId, int $studentId): array
    {
        self::ensureReady();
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

    public static function startAttempt(array $exam, int $studentId): array
    {
        $db = Database::getConnection();
        $durationMins = max(1, (int)$exam['duration_minutes']);
        $startedAt = gmdate('Y-m-d H:i:s');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + ($durationMins * 60));

        $stmt = $db->prepare("
            INSERT INTO online_exam_attempts (exam_id, student_id, status, answers_json, total_marks, started_at, expires_at)
            VALUES (:eid, :sid, 'in_progress', '{}', :tmarks, :started, :expires)
        ");
        $stmt->execute([
            'eid'     => (int)$exam['id'],
            'sid'     => $studentId,
            'tmarks'  => (float)$exam['total_marks'],
            'started' => $startedAt,
            'expires' => $expiresAt,
        ]);

        return self::findAttemptForStudent((int)$db->lastInsertId(), $studentId);
    }

    public static function saveAnswers(int $attemptId, int $studentId, array $answers, int $tabSwitches = 0): void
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
    }

    public static function finalizeAttempt(array $exam, array $attempt, array $submittedAnswers, string $finalStatus = 'submitted', int $tabSwitches = 0): array
    {
        $db = Database::getConnection();
        $questions = self::getQuestions((int)$exam['id'], true);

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
                if ($chosen === strtoupper((string)$q['correct_option'])) {
                    $score += $qMarks;
                    $correctCount++;
                } else {
                    $score -= $negative;
                    $wrongCount++;
                }
            }
        }

        if ($totalMarks <= 0) {
            $totalMarks = (float)$exam['total_marks'];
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
            WHERE id = :id AND student_id = :sid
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
            'id'     => (int)$attempt['id'],
            'sid'    => (int)$attempt['student_id'],
        ]);

        return self::findAttemptForStudent((int)$attempt['id'], (int)$attempt['student_id']);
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

    /**
     * Transactional Student DB schema (`online_exam_attempts` only — no cross-DB FK to content.online_exams).
     */
    private static function ensureStudentSchema(PDO $db): void
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `online_exam_attempts` (
              `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
              `exam_id` INT UNSIGNED NOT NULL,
              `student_id` INT UNSIGNED NOT NULL,
              `status` ENUM('in_progress','submitted','timed_out') NOT NULL DEFAULT 'in_progress',
              `answers_json` LONGTEXT NULL,
              `score` DECIMAL(6,2) NULL,
              `total_marks` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
              `correct_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
              `wrong_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
              `started_at` DATETIME NOT NULL,
              `expires_at` DATETIME NOT NULL,
              `submitted_at` DATETIME NULL,
              `tab_switches` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
              FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
              INDEX (`exam_id`, `student_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Content DB schema (`online_exams`, `online_exam_questions` live cleanly alongside curricula/assignments).
     */
    private static function ensureContentSchema(PDO $cdb): void
    {
        $cdb->exec("
            CREATE TABLE IF NOT EXISTS `online_exams` (
              `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
              `curriculum_id` VARCHAR(64) NULL,
              `course_code` VARCHAR(64) NOT NULL,
              `code` VARCHAR(40) NOT NULL UNIQUE,
              `title` VARCHAR(200) NOT NULL,
              `description` TEXT NULL,
              `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
              `total_marks` DECIMAL(6,2) NOT NULL DEFAULT 50.00,
              `passing_marks` DECIMAL(6,2) NOT NULL DEFAULT 20.00,
              `negative_marking` DECIMAL(4,2) NOT NULL DEFAULT 0.00,
              `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 1,
              `rules_json` TEXT NULL,
              `starts_at` DATETIME NULL,
              `ends_at` DATETIME NULL,
              `status` ENUM('draft','published','archived') NOT NULL DEFAULT 'published',
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $cdb->exec("
            CREATE TABLE IF NOT EXISTS `online_exam_questions` (
              `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
              `exam_id` INT UNSIGNED NOT NULL,
              `question_order` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
              `question_text` TEXT NOT NULL,
              `options_json` TEXT NOT NULL,
              `correct_option` VARCHAR(8) NOT NULL,
              `marks` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
              `explanation` TEXT NULL,
              FOREIGN KEY (`exam_id`) REFERENCES `online_exams`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    private static function seedContentIfEmpty(PDO $cdb): void
    {
        $count = (int)$cdb->query('SELECT COUNT(*) FROM online_exams')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $curByCode = [];
        foreach ($cdb->query('SELECT id, code FROM curricula')->fetchAll() as $c) {
            $curByCode[strtoupper((string)$c['code'])] = (string)$c['id'];
        }

        $exams = [
            [
                'course_code'      => 'CYB-401',
                'code'             => 'EX-CYB401-MID',
                'title'            => 'Network Security & Defense Fundamentals Exam',
                'description'      => 'Timed online evaluation covering OSI/TCP-IP layers, firewall rule design, intrusion detection, and network protocol hardening.',
                'duration_minutes' => 45,
                'total_marks'      => 50.00,
                'passing_marks'    => 20.00,
                'negative_marking' => 0.00,
                'starts_at'        => date('Y-m-d H:i:s', strtotime('-7 days')),
                'ends_at'          => date('Y-m-d H:i:s', strtotime('+45 days')),
                'rules'            => [
                    'Total duration is 45 minutes covering 10 multiple-choice questions (5 marks each, 50 marks total).',
                    'Minimum 20 marks (40%) is required to pass this online assessment.',
                    'No negative marking applies; unanswered questions carry 0 marks.',
                    'Your timer begins immediately after clicking Start Exam and auto-submits upon expiry.',
                    'Avoid switching browser tabs or opening external tools during the live test.',
                ],
                'questions' => [
                    ['text' => 'Which OSI model layer is primarily responsible for logical IP addressing and packet routing across networks?', 'opts' => [['key' => 'A', 'text' => 'Data Link Layer (Layer 2)'], ['key' => 'B', 'text' => 'Network Layer (Layer 3)'], ['key' => 'C', 'text' => 'Transport Layer (Layer 4)'], ['key' => 'D', 'text' => 'Session Layer (Layer 5)']], 'ans' => 'B', 'exp' => 'Layer 3 (Network Layer) handles logical IP addressing and routing decisions between networks.'],
                    ['text' => 'What is the exact sequence of TCP control flags during a standard TCP three-way handshake?', 'opts' => [['key' => 'A', 'text' => 'SYN → ACK → FIN'], ['key' => 'B', 'text' => 'SYN → SYN-ACK → ACK'], ['key' => 'C', 'text' => 'ACK → SYN → SYN-ACK'], ['key' => 'D', 'text' => 'SYN-ACK → SYN → ACK']], 'ans' => 'B', 'exp' => 'The client sends SYN, the server responds with SYN-ACK, and the client completes the handshake with ACK.'],
                    ['text' => 'Unlike an Intrusion Detection System (IDS), what key capability does an inline Intrusion Prevention System (IPS) perform?', 'opts' => [['key' => 'A', 'text' => 'Only logs alerts passively for SOC analysts'], ['key' => 'B', 'text' => 'Actively drops or blocks malicious traffic in real time'], ['key' => 'C', 'text' => 'Replaces DNS resolution across VLANs'], ['key' => 'D', 'text' => 'Encrypts physical Ethernet frames at Layer 1']], 'ans' => 'B', 'exp' => 'An IPS sits inline and actively blocks/drops malicious packets matching signatures or anomaly policies.'],
                    ['text' => 'Which port number does SSH (Secure Shell) listen on by default?', 'opts' => [['key' => 'A', 'text' => 'Port 21'], ['key' => 'B', 'text' => 'Port 22'], ['key' => 'C', 'text' => 'Port 23'], ['key' => 'D', 'text' => 'Port 443']], 'ans' => 'B', 'exp' => 'SSH uses TCP Port 22 by default.'],
                    ['text' => 'In a stateful packet-filtering firewall, what distinguishes it from a stateless firewall?', 'opts' => [['key' => 'A', 'text' => 'It inspects only MAC addresses'], ['key' => 'B', 'text' => 'It tracks active connection state tables across sessions'], ['key' => 'C', 'text' => 'It disables NAT translation on egress interfaces'], ['key' => 'D', 'text' => 'It operates solely offline on captured PCAP files']], 'ans' => 'B', 'exp' => 'Stateful firewalls maintain connection state tables to validate packets belonging to active sessions.'],
                    ['text' => 'Which attack involves sending falsified ARP replies over a local LAN to associate the attacker’s MAC address with the gateway IP?', 'opts' => [['key' => 'A', 'text' => 'BGP Hijacking'], ['key' => 'B', 'text' => 'ARP Spoofing / Cache Poisoning'], ['key' => 'C', 'text' => 'DNS Zone Transfer'], ['key' => 'D', 'text' => 'SYN Flood']], 'ans' => 'B', 'exp' => 'ARP spoofing poisons LAN hosts’ ARP tables to intercept local traffic via MitM.'],
                    ['text' => 'What subnet mask corresponds to the CIDR notation /26?', 'opts' => [['key' => 'A', 'text' => '255.255.255.128'], ['key' => 'B', 'text' => '255.255.255.192'], ['key' => 'C', 'text' => '255.255.255.224'], ['key' => 'D', 'text' => '255.255.255.240']], 'ans' => 'B', 'exp' => '/26 sets 2 host-borrowed bits in the final octet: 128 + 64 = 192.'],
                    ['text' => 'Which Linux command displays active listening sockets and their associated process IDs in modern distributions?', 'opts' => [['key' => 'A', 'text' => 'ss -tulnp'], ['key' => 'B', 'text' => 'df -h'], ['key' => 'C', 'text' => 'chmod 600'], ['key' => 'D', 'text' => 'tar -xzf']], 'ans' => 'A', 'exp' => '`ss -tulnp` inspects listening sockets along with owning PIDs.'],
                    ['text' => 'Why should a firewall follow the "Default Deny" principle on inbound rules?', 'opts' => [['key' => 'A', 'text' => 'To speed up routing table convergence'], ['key' => 'B', 'text' => 'To block all traffic unless explicitly permitted by policy'], ['key' => 'C', 'text' => 'To allow ICMP echo floods on every interface'], ['key' => 'D', 'text' => 'To bypass TLS certificate verification']], 'ans' => 'B', 'exp' => 'Default Deny minimizes exposed attack surface to only whitelisted services.'],
                    ['text' => 'Which Wireshark display filter isolates only HTTP POST requests in a packet capture?', 'opts' => [['key' => 'A', 'text' => 'tcp.port == 22'], ['key' => 'B', 'text' => 'http.request.method == "POST"'], ['key' => 'C', 'text' => 'dns.qry.type == 1'], ['key' => 'D', 'text' => 'arp.opcode == 2']], 'ans' => 'B', 'exp' => '`http.request.method == "POST"` matches HTTP POST frames cleanly.'],
                ],
            ],
            [
                'course_code'      => 'DSC-402',
                'code'             => 'EX-DSC402-ML',
                'title'            => 'Python Statistics & Supervised ML Online Exam',
                'description'      => 'Covers NumPy vectorization, hypothesis testing, gradient descent, regularization, and classification evaluation metrics.',
                'duration_minutes' => 35,
                'total_marks'      => 25.00,
                'passing_marks'    => 10.00,
                'negative_marking' => 0.00,
                'starts_at'        => date('Y-m-d H:i:s', strtotime('-2 days')),
                'ends_at'          => date('Y-m-d H:i:s', strtotime('+30 days')),
                'rules'            => [
                    'Duration is 35 minutes for 5 analytical multiple-choice questions (5 marks each).',
                    'Passing requirement is 10 marks (40%) with no negative marking.',
                    'Your progress is auto-saved; avoid refreshing or leaving the exam tab.',
                ],
                'questions' => [
                    ['text' => 'Which metric evaluates binary classifiers across all classification probability thresholds using TPR vs FPR?', 'opts' => [['key' => 'A', 'text' => 'ROC-AUC'], ['key' => 'B', 'text' => 'R-Squared'], ['key' => 'C', 'text' => 'Mean Absolute Error'], ['key' => 'D', 'text' => 'Silhouette Score']], 'ans' => 'A', 'exp' => 'ROC-AUC measures discrimination across decision thresholds.'],
                    ['text' => 'What penalty term does Ridge (L2) regression add to Ordinary Least Squares?', 'opts' => [['key' => 'A', 'text' => 'Sum of squared coefficients multiplied by lambda'], ['key' => 'B', 'text' => 'Absolute sum of target residuals'], ['key' => 'C', 'text' => 'Number of categorical columns'], ['key' => 'D', 'text' => 'Tree depth squared']], 'ans' => 'A', 'exp' => 'L2 regularization penalizes the squared L2 norm of weights.'],
                    ['text' => 'Which Pandas method avoids data leakage when computing rolling features within grouped series?', 'opts' => [['key' => 'A', 'text' => 'groupby(...).rolling(...)'], ['key' => 'B', 'text' => 'drop_duplicates()'], ['key' => 'C', 'text' => 'melt()'], ['key' => 'D', 'text' => 'to_clipboard()']], 'ans' => 'A', 'exp' => 'Grouping before rolling keeps window calculations strictly scoped per entity.'],
                    ['text' => 'Why should scalers like StandardScaler be fit exclusively on the training fold before transforming validation/test folds?', 'opts' => [['key' => 'A', 'text' => 'To prevent distribution leakage from held-out evaluation data'], ['key' => 'B', 'text' => 'Because test sets contain no numeric features'], ['key' => 'C', 'text' => 'StandardScaler deletes test columns otherwise'], ['key' => 'D', 'text' => 'Cross-validation ignores training data']], 'ans' => 'A', 'exp' => 'Fitting scalers on test splits leaks mean and variance statistics.'],
                    ['text' => 'Which interpretability framework computes game-theoretic additive feature contributions per prediction?', 'opts' => [['key' => 'A', 'text' => 'SHAP (SHapley Additive exPlanations)'], ['key' => 'B', 'text' => 'K-Means++'], ['key' => 'C', 'text' => 'PCA'], ['key' => 'D', 'text' => 'One-Hot Encoding']], 'ans' => 'A', 'exp' => 'SHAP attributes marginal contributions via Shapley values.'],
                ],
            ],
            [
                'course_code'      => 'OPS-403',
                'code'             => 'EX-OPS403-K8S',
                'title'            => 'Docker, Kubernetes & Terraform Online Test',
                'description'      => 'Evaluate container isolation, multi-stage builds, Kubernetes Ingress/RBAC policies, and Terraform remote state workflows.',
                'duration_minutes' => 30,
                'total_marks'      => 25.00,
                'passing_marks'    => 10.00,
                'negative_marking' => 0.50,
                'starts_at'        => date('Y-m-d H:i:s', strtotime('-1 day')),
                'ends_at'          => date('Y-m-d H:i:s', strtotime('+28 days')),
                'rules'            => [
                    'Duration is 30 minutes across 5 Kubernetes & DevOps scenarios (5 marks each).',
                    'Negative marking: -0.50 mark per wrong answer.',
                    'Minimum passing score is 10 marks.',
                ],
                'questions' => [
                    ['text' => 'Why are multi-stage Dockerfiles recommended for production microservices?', 'opts' => [['key' => 'A', 'text' => 'They omit compilers/build tools from the final runtime image, shrinking size and CVEs'], ['key' => 'B', 'text' => 'They run containers automatically as UID 0'], ['key' => 'C', 'text' => 'They bypass image checksum verification'], ['key' => 'D', 'text' => 'They disable TCP networking']], 'ans' => 'A', 'exp' => 'Multi-stage builds copy only compiled artifacts into a minimal runtime stage.'],
                    ['text' => 'Which Kubernetes object enforces HTTP/HTTPS host and path routing to internal Services?', 'opts' => [['key' => 'A', 'text' => 'Ingress'], ['key' => 'B', 'text' => 'ConfigMap'], ['key' => 'C', 'text' => 'DaemonSet'], ['key' => 'D', 'text' => 'ServiceAccount']], 'ans' => 'A', 'exp' => 'Ingress routes external HTTP(S) traffic into cluster Services.'],
                    ['text' => 'What Linux kernel mechanism limits a container’s CPU and memory consumption?', 'opts' => [['key' => 'A', 'text' => 'Control Groups (cgroups)'], ['key' => 'B', 'text' => 'cron'], ['key' => 'C', 'text' => 'resolv.conf'], ['key' => 'D', 'text' => 'fstab']], 'ans' => 'A', 'exp' => 'cgroups enforce CPU, memory, and I/O limits per container process tree.'],
                    ['text' => 'What is the purpose of Terraform state locking (e.g., via S3 + DynamoDB or backend lock)?', 'opts' => [['key' => 'A', 'text' => 'Preventing concurrent `terraform apply` runs from corrupting shared infrastructure state'], ['key' => 'B', 'text' => 'Encrypting SSH private keys inside Git'], ['key' => 'C', 'text' => 'Restarting NGINX automatically'], ['key' => 'D', 'text' => 'Deleting all cloud resources nightly']], 'ans' => 'A', 'exp' => 'State locking serializes writes so parallel pipelines cannot race on state files.'],
                    ['text' => 'In SRE observability, which PromQL function calculates the per-second average rate of increase of a counter metric?', 'opts' => [['key' => 'A', 'text' => 'rate()'], ['key' => 'B', 'text' => 'chmod()'], ['key' => 'C', 'text' => 'grep()'], ['key' => 'D', 'text' => 'ping()']], 'ans' => 'A', 'exp' => '`rate(metric[5m])` computes per-second growth while handling counter resets.'],
                ],
            ],
            [
                'course_code'      => 'FLT-404',
                'code'             => 'EX-FLT404-DART',
                'title'            => 'Dart 3, Flutter Widgets & Riverpod Quiz',
                'description'      => 'Timed check covering widget lifecycle, BuildContext, Sliver scrolling, and Riverpod state management.',
                'duration_minutes' => 25,
                'total_marks'      => 25.00,
                'passing_marks'    => 10.00,
                'negative_marking' => 0.00,
                'starts_at'        => date('Y-m-d H:i:s', strtotime('+3 days')),
                'ends_at'          => date('Y-m-d H:i:s', strtotime('+25 days')),
                'rules'            => [
                    'Scheduled assessment opens in 3 days for 25 minutes.',
                    '5 questions totaling 25 marks; minimum 10 marks to pass.',
                ],
                'questions' => [
                    ['text' => 'Which Flutter widget lets you combine multiple scrollable headers, grids, and lists inside one unified scroll area?', 'opts' => [['key' => 'A', 'text' => 'CustomScrollView with Slivers'], ['key' => 'B', 'text' => 'TextField'], ['key' => 'C', 'text' => 'Spacer'], ['key' => 'D', 'text' => 'Divider']], 'ans' => 'A', 'exp' => 'CustomScrollView composes SliverAppBar, SliverList, and SliverGrid.'],
                    ['text' => 'Why should `const` constructors be applied to static Flutter widgets wherever possible?', 'opts' => [['key' => 'A', 'text' => 'Flutter short-circuits element rebuild work because identical const instances are canonicalized'], ['key' => 'B', 'text' => 'Dart requires const on every network request'], ['key' => 'C', 'text' => 'Const widgets disable hot reload completely'], ['key' => 'D', 'text' => 'It converts iOS apps into SQL']], 'ans' => 'A', 'exp' => 'Canonicalized `const` widgets preserve identity so rebuilds skip unchanged subtrees.'],
                    ['text' => 'What Riverpod widget must wrap the root of a Flutter application so providers work everywhere?', 'opts' => [['key' => 'A', 'text' => 'ProviderScope'], ['key' => 'B', 'text' => 'MaterialAppBar'], ['key' => 'C', 'text' => 'ScaffoldMessenger'], ['key' => 'D', 'text' => 'SingleChildScrollView']], 'ans' => 'A', 'exp' => '`ProviderScope` holds the state container for Riverpod providers.'],
                    ['text' => 'Which Dart keyword turns a synchronous function into one returning a `Future` cleanly?', 'opts' => [['key' => 'A', 'text' => 'async'], ['key' => 'B', 'text' => 'typedef'], ['key' => 'C', 'text' => 'sealed'], ['key' => 'D', 'text' => 'mixin']], 'ans' => 'A', 'exp' => 'Marking a body `async` enables `await` and wraps returns in a `Future`.'],
                    ['text' => 'Which storage mechanism should store sensitive JWT access/refresh tokens on mobile devices instead of plain SharedPreferences?', 'opts' => [['key' => 'A', 'text' => 'FlutterSecureStorage (Keychain / EncryptedSharedPreferences)'], ['key' => 'B', 'text' => 'Debug console logs'], ['key' => 'C', 'text' => 'Public assets folder'], ['key' => 'D', 'text' => 'URL query parameters']], 'ans' => 'A', 'exp' => 'FlutterSecureStorage protects tokens inside iOS Keychain and Android Keystore.'],
                ],
            ],
        ];

        $insExam = $cdb->prepare("
            INSERT INTO online_exams
                (curriculum_id, course_code, code, title, description, duration_minutes, total_marks, passing_marks, negative_marking, max_attempts, rules_json, starts_at, ends_at, status)
            VALUES
                (:cid, :ccode, :code, :title, :descr, :dur, :tmarks, :pmarks, :neg, 1, :rules, :starts, :ends, 'published')
        ");
        $insQ = $cdb->prepare("
            INSERT INTO online_exam_questions
                (exam_id, question_order, question_text, options_json, correct_option, marks, explanation)
            VALUES
                (:eid, :ord, :qtext, :opts, :ans, 5.00, :exp)
        ");

        foreach ($exams as $ex) {
            $cc = strtoupper($ex['course_code']);
            $insExam->execute([
                'cid'    => $curByCode[$cc] ?? null,
                'ccode'  => $cc,
                'code'   => $ex['code'],
                'title'  => $ex['title'],
                'descr'  => $ex['description'],
                'dur'    => $ex['duration_minutes'],
                'tmarks' => $ex['total_marks'],
                'pmarks' => $ex['passing_marks'],
                'neg'    => $ex['negative_marking'],
                'rules'  => json_encode($ex['rules'], JSON_UNESCAPED_UNICODE),
                'starts' => $ex['starts_at'],
                'ends'   => $ex['ends_at'],
            ]);
            $examId = (int)$cdb->lastInsertId();
            foreach ($ex['questions'] as $idx => $q) {
                $insQ->execute([
                    'eid'   => $examId,
                    'ord'   => $idx + 1,
                    'qtext' => $q['text'],
                    'opts'  => json_encode($q['opts'], JSON_UNESCAPED_UNICODE),
                    'ans'   => $q['ans'],
                    'exp'   => $q['exp'],
                ]);
            }
        }
    }
}
