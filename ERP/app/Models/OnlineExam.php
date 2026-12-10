<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

class OnlineExam
{
    private static bool $schemaChecked = false;

    public static function ensureReady(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        $db = Database::getConnection();
        self::ensureSchema($db);
        self::seedDefaultsIfEmpty($db);
        self::$schemaChecked = true;
    }

    public static function getForStudent(int $studentId): array
    {
        self::ensureReady();
        $db = Database::getConnection();

        $stmt = $db->prepare("
            SELECT oe.*,
                   s.code AS subject_code,
                   s.name AS subject_name,
                   s.instructor_name,
                   d.name AS department_name,
                   (SELECT COUNT(*) FROM online_exam_questions q WHERE q.exam_id = oe.id) AS question_count
            FROM online_exams oe
            JOIN subjects s ON oe.subject_id = s.id
            LEFT JOIN departments d ON s.department_id = d.id
            JOIN student_enrollments se ON se.subject_id = oe.subject_id AND se.student_id = :sid AND se.status != 'dropped'
            WHERE oe.status = 'published'
            ORDER BY oe.starts_at ASC, oe.id ASC
        ");
        $stmt->execute(['sid' => $studentId]);
        $exams = $stmt->fetchAll();

        // Fallback if student has no matching enrollments in subject list: show all published exams
        if (empty($exams)) {
            $exams = $db->query("
                SELECT oe.*,
                       s.code AS subject_code,
                       s.name AS subject_name,
                       s.instructor_name,
                       d.name AS department_name,
                       (SELECT COUNT(*) FROM online_exam_questions q WHERE q.exam_id = oe.id) AS question_count
                FROM online_exams oe
                JOIN subjects s ON oe.subject_id = s.id
                LEFT JOIN departments d ON s.department_id = d.id
                WHERE oe.status = 'published'
                ORDER BY oe.starts_at ASC, oe.id ASC
            ")->fetchAll();
        }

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

        $now = time();
        foreach ($exams as &$exam) {
            $eid = (int)$exam['id'];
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

    public static function findById(int $examId): ?array
    {
        self::ensureReady();
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT oe.*,
                   s.code AS subject_code,
                   s.name AS subject_name,
                   s.instructor_name,
                   s.instructor_title,
                   d.name AS department_name
            FROM online_exams oe
            JOIN subjects s ON oe.subject_id = s.id
            LEFT JOIN departments d ON s.department_id = d.id
            WHERE oe.id = :id AND oe.status = 'published'
            LIMIT 1
        ");
        $stmt->execute(['id' => $examId]);
        $exam = $stmt->fetch();
        if (!$exam) {
            return null;
        }
        $exam['rules'] = self::decodeRules($exam['rules_json'] ?? null, $exam);
        return $exam;
    }

    public static function getQuestions(int $examId, bool $includeAnswers = false): array
    {
        self::ensureReady();
        $db = Database::getConnection();
        $stmt = $db->prepare("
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
        $rules = [
            "You have {$mins} minutes to complete all questions once you click Start Exam.",
            'The countdown timer starts immediately upon launching the exam and auto-submits when time expires.',
            'Do not refresh, close the browser tab, or navigate away during an active examination session.',
            'Each multiple-choice question has one best answer; use the Question Navigator to review flagged items.',
            $neg > 0
                ? "Negative marking applies: {$neg} mark(s) will be deducted for each incorrect answer."
                : 'There is no negative marking for incorrect answers.',
            'Ensure a stable internet connection before beginning. Unfair practices or tab switching are logged.',
        ];
        return $rules;
    }

    private static function ensureSchema(PDO $db): void
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `online_exams` (
              `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
              `subject_id` INT UNSIGNED NOT NULL,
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
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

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
              FOREIGN KEY (`exam_id`) REFERENCES `online_exams`(`id`) ON DELETE CASCADE,
              FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
              INDEX (`exam_id`, `student_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private static function seedDefaultsIfEmpty(PDO $db): void
    {
        $count = (int)$db->query('SELECT COUNT(*) FROM online_exams')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $subjects = [];
        foreach ($db->query('SELECT id, code FROM subjects')->fetchAll() as $s) {
            $subjects[strtoupper((string)$s['code'])] = (int)$s['id'];
        }
        $fallbackSubId = reset($subjects) ?: 0;
        if ($fallbackSubId === 0) {
            return;
        }

        $pickSubject = static function (array $preferredCodes) use ($subjects, $fallbackSubId): int {
            foreach ($preferredCodes as $c) {
                if (isset($subjects[$c])) {
                    return $subjects[$c];
                }
            }
            return $fallbackSubId;
        };

        $exams = [
            [
                'subject_id'       => $pickSubject(['CYB-401', 'CYB301']),
                'code'             => 'EX-CYB401-MID',
                'title'            => 'Network Security & Defense Fundamentals Exam',
                'description'      => 'Timed online evaluation covering OSI/TCP-IP layers, firewall rule design, intrusion detection, and network protocol hardening.',
                'duration_minutes' => 45,
                'total_marks'      => 50.00,
                'passing_marks'    => 20.00,
                'negative_marking' => 0.00,
                'max_attempts'     => 1,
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
                    [
                        'text' => 'Which OSI model layer is primarily responsible for logical IP addressing and packet routing across networks?',
                        'opts' => [['key' => 'A', 'text' => 'Data Link Layer (Layer 2)'], ['key' => 'B', 'text' => 'Network Layer (Layer 3)'], ['key' => 'C', 'text' => 'Transport Layer (Layer 4)'], ['key' => 'D', 'text' => 'Session Layer (Layer 5)']],
                        'ans'  => 'B',
                        'exp'  => 'Layer 3 (Network Layer) handles logical IP addressing and routing decisions between networks.',
                    ],
                    [
                        'text' => 'What is the exact sequence of TCP control flags during a standard TCP three-way handshake?',
                        'opts' => [['key' => 'A', 'text' => 'SYN → ACK → FIN'], ['key' => 'B', 'text' => 'SYN → SYN-ACK → ACK'], ['key' => 'C', 'text' => 'ACK → SYN → SYN-ACK'], ['key' => 'D', 'text' => 'SYN-ACK → SYN → ACK']],
                        'ans'  => 'B',
                        'exp'  => 'The client sends SYN, the server responds with SYN-ACK, and the client completes the handshake with ACK.',
                    ],
                    [
                        'text' => 'Unlike an Intrusion Detection System (IDS), what key capability does an inline Intrusion Prevention System (IPS) perform?',
                        'opts' => [['key' => 'A', 'text' => 'Only logs alerts passively for SOC analysts'], ['key' => 'B', 'text' => 'Actively drops or blocks malicious traffic in real time'], ['key' => 'C', 'text' => 'Replaces DNS resolution across VLANs'], ['key' => 'D', 'text' => 'Encrypts physical Ethernet frames at Layer 1']],
                        'ans'  => 'B',
                        'exp'  => 'An IPS sits inline and actively blocks/drops malicious packets matching signatures or anomaly policies.',
                    ],
                    [
                        'text' => 'Which port number does SSH (Secure Shell) listen on by default?',
                        'opts' => [['key' => 'A', 'text' => 'Port 21'], ['key' => 'B', 'text' => 'Port 22'], ['key' => 'C', 'text' => 'Port 23'], ['key' => 'D', 'text' => 'Port 443']],
                        'ans'  => 'B',
                        'exp'  => 'SSH uses TCP Port 22 by default, whereas Telnet uses Port 23 and FTP uses Port 21.',
                    ],
                    [
                        'text' => 'In a stateful packet-filtering firewall, what distinguishes it from a stateless firewall?',
                        'opts' => [['key' => 'A', 'text' => 'It inspects only MAC addresses'], ['key' => 'B', 'text' => 'It tracks active connection state tables across sessions'], ['key' => 'C', 'text' => 'It disables NAT translation on egress interfaces'], ['key' => 'D', 'text' => 'It operates solely offline on captured PCAP files']],
                        'ans'  => 'B',
                        'exp'  => 'Stateful firewalls maintain a state table to validate whether incoming packets belong to an established session.',
                    ],
                    [
                        'text' => 'Which attack involves sending falsified ARP replies over a local LAN to associate the attacker’s MAC address with the gateway IP?',
                        'opts' => [['key' => 'A', 'text' => 'BGP Hijacking'], ['key' => 'B', 'text' => 'ARP Spoofing / Cache Poisoning'], ['key' => 'C', 'text' => 'DNS Zone Transfer'], ['key' => 'D', 'text' => 'SYN Flood']],
                        'ans'  => 'B',
                        'exp'  => 'ARP spoofing poisons hosts’ ARP caches on a LAN segment to intercept traffic via Man-in-the-Middle.',
                    ],
                    [
                        'text' => 'What subnet mask corresponds to the CIDR notation /26?',
                        'opts' => [['key' => 'A', 'text' => '255.255.255.128'], ['key' => 'B', 'text' => '255.255.255.192'], ['key' => 'C', 'text' => '255.255.255.224'], ['key' => 'D', 'text' => '255.255.255.240']],
                        'ans'  => 'B',
                        'exp'  => '/26 borrows 2 bits from the last octet (128 + 64 = 192), yielding 255.255.255.192.',
                    ],
                    [
                        'text' => 'Which Linux command displays active listening sockets and their associated process IDs in modern distributions?',
                        'opts' => [['key' => 'A', 'text' => 'ss -tulnp'], ['key' => 'B', 'text' => 'df -h'], ['key' => 'C', 'text' => 'chmod 600'], ['key' => 'D', 'text' => 'tar -xzf']],
                        'ans'  => 'A',
                        'exp'  => '`ss -tulnp` inspects TCP/UDP listening sockets (`-tuln`) along with owning processes (`-p`).',
                    ],
                    [
                        'text' => 'Why should a firewall follow the "Default Deny" principle on inbound rules?',
                        'opts' => [['key' => 'A', 'text' => 'To speed up routing table convergence'], ['key' => 'B', 'text' => 'To block all traffic unless explicitly permitted by policy'], ['key' => 'C', 'text' => 'To allow ICMP echo floods on every interface'], ['key' => 'D', 'text' => 'To bypass TLS certificate verification']],
                        'ans'  => 'B',
                        'exp'  => 'Default Deny minimizes attack surface by dropping everything except explicitly authorized services.',
                    ],
                    [
                        'text' => 'Which Wireshark display filter isolates only HTTP POST requests in a packet capture?',
                        'opts' => [['key' => 'A', 'text' => 'tcp.port == 22'], ['key' => 'B', 'text' => 'http.request.method == "POST"'], ['key' => 'C', 'text' => 'dns.qry.type == 1'], ['key' => 'D', 'text' => 'arp.opcode == 2']],
                        'ans'  => 'B',
                        'exp'  => '`http.request.method == "POST"` matches HTTP POST request packets in Wireshark.',
                    ],
                ],
            ],
            [
                'subject_id'       => $pickSubject(['CYB302', 'CYB-401']),
                'code'             => 'EX-CYB302-APPSEC',
                'title'            => 'OWASP Top 10 & Web Exploitation Online Test',
                'description'      => 'Assess your understanding of web vulnerabilities, SQL injection defense, XSS mitigation, CSRF protection, and secure authentication.',
                'duration_minutes' => 30,
                'total_marks'      => 40.00,
                'passing_marks'    => 16.00,
                'negative_marking' => 1.00,
                'max_attempts'     => 1,
                'starts_at'        => date('Y-m-d H:i:s', strtotime('-3 days')),
                'ends_at'          => date('Y-m-d H:i:s', strtotime('+30 days')),
                'rules'            => [
                    'You have 30 minutes to complete 8 questions (5 marks each, 40 marks total).',
                    'Negative marking applies: 1.00 mark is deducted for each incorrect answer.',
                    'Passing threshold is 16 marks (40%).',
                    'Once started, the exam cannot be paused and submits automatically when time reaches 00:00.',
                ],
                'questions' => [
                    [
                        'text' => 'Which defensive coding practice is most effective at preventing SQL Injection (SQLi)?',
                        'opts' => [['key' => 'A', 'text' => 'Using prepared statements with parameterized queries'], ['key' => 'B', 'text' => 'Encoding SQL strings in Base64'], ['key' => 'C', 'text' => 'Hiding database error messages only in CSS'], ['key' => 'D', 'text' => 'Disabling HTTPS on login endpoints']],
                        'ans'  => 'A',
                        'exp'  => 'Prepared statements separate SQL structure from user-supplied parameters so input cannot alter query syntax.',
                    ],
                    [
                        'text' => 'Which HTTP cookie attribute prevents client-side JavaScript (`document.cookie`) from reading session tokens?',
                        'opts' => [['key' => 'A', 'text' => 'HttpOnly'], ['key' => 'B', 'text' => 'Max-Age'], ['key' => 'C', 'text' => 'Domain'], ['key' => 'D', 'text' => 'Path=/']],
                        'ans'  => 'A',
                        'exp'  => '`HttpOnly` blocks access to cookies via `document.cookie`, mitigating session theft via XSS.',
                    ],
                    [
                        'text' => 'What vulnerability occurs when an application checks authentication but fails to verify whether the user is authorized to access another user’s record ID?',
                        'opts' => [['key' => 'A', 'text' => 'IDOR (Insecure Direct Object Reference)'], ['key' => 'B', 'text' => 'DNS Rebinding'], ['key' => 'C', 'text' => 'Buffer Overflow'], ['key' => 'D', 'text' => 'Clickjacking']],
                        'ans'  => 'A',
                        'exp'  => 'IDOR / Broken Object Level Authorization lets attackers manipulate identifiers to access unauthorized records.',
                    ],
                    [
                        'text' => 'Which defense protects state-changing POST requests against Cross-Site Request Forgery (CSRF)?',
                        'opts' => [['key' => 'A', 'text' => 'Unpredictable per-session CSRF token validation'], ['key' => 'B', 'text' => 'Removing all HTML form labels'], ['key' => 'C', 'text' => 'Compressing payloads with gzip'], ['key' => 'D', 'text' => 'Using MD5 for asset filenames']],
                        'ans'  => 'A',
                        'exp'  => 'Validating a secret, unpredictable anti-CSRF token (alongside SameSite cookies) stops forged cross-origin requests.',
                    ],
                    [
                        'text' => 'Why is `PASSWORD_BCRYPT` or Argon2id preferred over raw SHA-256 for storing user passwords?',
                        'opts' => [['key' => 'A', 'text' => 'Bcrypt/Argon2 include automatic salting and configurable slow work factors'], ['key' => 'B', 'text' => 'SHA-256 cannot hash strings longer than 8 characters'], ['key' => 'C', 'text' => 'Bcrypt allows passwords to be decrypted cleanly'], ['key' => 'D', 'text' => 'Argon2 bypasses server-side verification']],
                        'ans'  => 'A',
                        'exp'  => 'Password hashing algorithms like Argon2id and bcrypt use unique salts and memory/CPU cost to resist brute-force cracking.',
                    ],
                    [
                        'text' => 'What security risk does Server-Side Request Forgery (SSRF) exploit?',
                        'opts' => [['key' => 'A', 'text' => 'Inducing a backend server to make HTTP/network requests to unintended internal destinations'], ['key' => 'B', 'text' => 'Injecting CSS rules into browser stylesheets'], ['key' => 'C', 'text' => 'Brute-forcing SSH keys directly over port 22'], ['key' => 'D', 'text' => 'Modifying local browser bookmarks']],
                        'ans'  => 'A',
                        'exp'  => 'SSRF tricks a server into fetching attacker-controlled URLs, often targeting internal metadata services or private IPs.',
                    ],
                    [
                        'text' => 'Which HTTP response header instructs browsers not to render a page inside an `<iframe>` on untrusted origins?',
                        'opts' => [['key' => 'A', 'text' => 'X-Frame-Options / CSP frame-ancestors'], ['key' => 'B', 'text' => 'Cache-Control: public'], ['key' => 'C', 'text' => 'Accept-Encoding: br'], ['key' => 'D', 'text' => 'Server: Apache']],
                        'ans'  => 'A',
                        'exp'  => '`X-Frame-Options` and CSP `frame-ancestors` defend against UI redressing / clickjacking.',
                    ],
                    [
                        'text' => 'Context-aware HTML output escaping (`htmlspecialchars` with `ENT_QUOTES`) primarily defends against:',
                        'opts' => [['key' => 'A', 'text' => 'Cross-Site Scripting (XSS)'], ['key' => 'B', 'text' => 'ARP Cache Poisoning'], ['key' => 'C', 'text' => 'ICMP Floods'], ['key' => 'D', 'text' => 'Hard drive failure']],
                        'ans'  => 'A',
                        'exp'  => 'Escaping `<`, `>`, `&`, `"`, and `\'` prevents untrusted data from being interpreted as executable HTML/JS.',
                    ],
                ],
            ],
            [
                'subject_id'       => $pickSubject(['CYB303', 'CYB-401']),
                'code'             => 'EX-CYB303-CRYPTO',
                'title'            => 'Applied Cryptography & PKI Final Assessment',
                'description'      => 'Scheduled online test covering symmetric encryption modes, asymmetric key exchange, digital signatures, and TLS PKI validation.',
                'duration_minutes' => 40,
                'total_marks'      => 30.00,
                'passing_marks'    => 12.00,
                'negative_marking' => 0.00,
                'max_attempts'     => 1,
                'starts_at'        => date('Y-m-d H:i:s', strtotime('+5 days')),
                'ends_at'          => date('Y-m-d H:i:s', strtotime('+25 days')),
                'rules'            => [
                    'This scheduled exam opens on the scheduled start window.',
                    'Duration: 40 minutes for 6 questions (5 marks each, 30 marks total).',
                    'Minimum 12 marks required to pass; no negative marking.',
                ],
                'questions' => [
                    [
                        'text' => 'Why does AES-GCM outperform AES-ECB for encrypting sensitive multi-block payloads?',
                        'opts' => [['key' => 'A', 'text' => 'AES-GCM provides authenticated encryption (confidentiality + integrity) and hides block patterns'], ['key' => 'B', 'text' => 'AES-ECB requires asymmetric RSA certificates per byte'], ['key' => 'C', 'text' => 'AES-GCM requires no initialization vector or nonce'], ['key' => 'D', 'text' => 'AES-ECB uses 1024-bit blocks only']],
                        'ans'  => 'A',
                        'exp'  => 'AES-ECB leaks identical plaintext blocks, whereas AES-GCM supplies AEAD confidentiality and tamper detection.',
                    ],
                    [
                        'text' => 'How is a digital signature created by the sender of a message?',
                        'opts' => [['key' => 'A', 'text' => 'Hashing the message and signing/encrypting the digest with the sender’s private key'], ['key' => 'B', 'text' => 'Encrypting the entire file using the sender’s public key'], ['key' => 'C', 'text' => 'Compressing the message with ZIP'], ['key' => 'D', 'text' => 'Encoding the username in Base64']],
                        'ans'  => 'A',
                        'exp'  => 'A digital signature signs a cryptographic hash with the sender’s private key so anyone can verify with the public key.',
                    ],
                    [
                        'text' => 'What property ensures past TLS session traffic cannot be decrypted even if the server’s long-term private key is later compromised?',
                        'opts' => [['key' => 'A', 'text' => 'Perfect Forward Secrecy (PFS) via ephemeral Diffie-Hellman (ECDHE)'], ['key' => 'B', 'text' => 'Static RSA key transport'], ['key' => 'C', 'text' => 'HTTP Keep-Alive'], ['key' => 'D', 'text' => 'DNSSEC caching']],
                        'ans'  => 'A',
                        'exp'  => 'Ephemeral key exchanges (ECDHE) generate unique session keys discarded after each session.',
                    ],
                    [
                        'text' => 'What is the role of a Certificate Authority (CA) in Public Key Infrastructure (PKI)?',
                        'opts' => [['key' => 'A', 'text' => 'Cryptographically signing digital certificates to bind public keys to verified identities'], ['key' => 'B', 'text' => 'Storing all users’ plaintext passwords'], ['key' => 'C', 'text' => 'Assigning private IPv4 addresses via DHCP'], ['key' => 'D', 'text' => 'Scanning ports on client laptops']],
                        'ans'  => 'A',
                        'exp'  => 'Trusted CAs issue and sign X.509 certificates so clients can verify server public keys authentically.',
                    ],
                    [
                        'text' => 'Which output size (in bits) does the SHA-256 cryptographic hash function produce?',
                        'opts' => [['key' => 'A', 'text' => '128 bits'], ['key' => 'B', 'text' => '256 bits'], ['key' => 'C', 'text' => '512 bits'], ['key' => 'D', 'text' => '1024 bits']],
                        'ans'  => 'B',
                        'exp'  => 'SHA-256 produces a fixed 256-bit (32-byte / 64 hex character) digest.',
                    ],
                    [
                        'text' => 'Which cryptographic primitive guarantees both message integrity and origin authenticity using a shared secret key?',
                        'opts' => [['key' => 'A', 'text' => 'HMAC (Hash-based Message Authentication Code)'], ['key' => 'B', 'text' => 'Plain CRC32 checksum'], ['key' => 'C', 'text' => 'ROT13 cipher'], ['key' => 'D', 'text' => 'Base64 URL encoding']],
                        'ans'  => 'A',
                        'exp'  => 'HMAC combines a cryptographic hash function with a secret key to verify both integrity and authenticity.',
                    ],
                ],
            ],
        ];

        $insExam = $db->prepare("
            INSERT INTO online_exams
                (subject_id, code, title, description, duration_minutes, total_marks, passing_marks, negative_marking, max_attempts, rules_json, starts_at, ends_at, status)
            VALUES
                (:sid, :code, :title, :descr, :dur, :tmarks, :pmarks, :neg, :maxa, :rules, :starts, :ends, 'published')
        ");

        $insQ = $db->prepare("
            INSERT INTO online_exam_questions
                (exam_id, question_order, question_text, options_json, correct_option, marks, explanation)
            VALUES
                (:eid, :ord, :qtext, :opts, :ans, :marks, :exp)
        ");

        foreach ($exams as $ex) {
            $insExam->execute([
                'sid'    => $ex['subject_id'],
                'code'   => $ex['code'],
                'title'  => $ex['title'],
                'descr'  => $ex['description'],
                'dur'    => $ex['duration_minutes'],
                'tmarks' => $ex['total_marks'],
                'pmarks' => $ex['passing_marks'],
                'neg'    => $ex['negative_marking'],
                'maxa'   => $ex['max_attempts'],
                'rules'  => json_encode($ex['rules'], JSON_UNESCAPED_UNICODE),
                'starts' => $ex['starts_at'],
                'ends'   => $ex['ends_at'],
            ]);
            $examId = (int)$db->lastInsertId();
            foreach ($ex['questions'] as $idx => $q) {
                $insQ->execute([
                    'eid'   => $examId,
                    'ord'   => $idx + 1,
                    'qtext' => $q['text'],
                    'opts'  => json_encode($q['opts'], JSON_UNESCAPED_UNICODE),
                    'ans'   => $q['ans'],
                    'marks' => 5.00,
                    'exp'   => $q['exp'],
                ]);
            }
        }
    }
}
