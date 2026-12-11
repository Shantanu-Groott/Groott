<?php
declare(strict_types=1);

use App\Core\Db;
use Database\MigrationHelper;

return static function (PDO $pdo, string $target = 'local'): void {
    try {
        $cdb = Db::connection('content', $target);
    } catch (\Throwable $e) {
        // If content DB is unreachable in an offline unit test, skip cross-DB backfill cleanly
        fwrite(STDOUT, "\n    [WARN] Content DB unavailable during backfill; skipped cross-DB UIDs. ");
        return;
    }

    if (!MigrationHelper::hasTable($cdb, 'curricula') || !MigrationHelper::hasColumn($cdb, 'curricula', 'external_uid')) {
        return;
    }

    // Load Content catalogs in memory (safe batch lookup, zero cross-DB joins)
    $curByCode = [];
    foreach ($cdb->query("SELECT id, external_uid, code, title FROM curricula")->fetchAll() as $c) {
        $curByCode[strtoupper(trim((string)$c['code']))] = $c;
    }

    $lessonsByCourseAndId = [];
    $lessonsById = [];
    $lStmt = $cdb->query("
        SELECT l.id, l.external_uid, UPPER(c.code) AS course_code
        FROM curriculum_lessons l
        JOIN curriculum_modules m ON m.id = l.module_id
        JOIN curricula c ON c.id = m.curriculum_id
    ");
    foreach ($lStmt->fetchAll() as $l) {
        $lid = (string)$l['id'];
        $cc  = strtoupper(trim((string)$l['course_code']));
        $lessonsByCourseAndId[$cc . '|' . $lid] = $l['external_uid'];
        $lessonsById[$lid] = $l['external_uid'];
    }

    $assignById = [];
    $aStmt = $cdb->query("
        SELECT a.id, a.external_uid, a.title, a.max_score, a.due_date, UPPER(c.code) AS course_code
        FROM assignments a
        JOIN curricula c ON c.id = a.course_id
    ");
    foreach ($aStmt->fetchAll() as $a) {
        $assignById[(string)$a['id']] = $a;
    }

    $examById = [];
    foreach ($cdb->query("SELECT * FROM online_exams")->fetchAll() as $ex) {
        $examById[(int)$ex['id']] = $ex;
    }

    $questionsByExam = [];
    foreach ($cdb->query("SELECT * FROM online_exam_questions ORDER BY exam_id ASC, question_order ASC, id ASC")->fetchAll() as $q) {
        $opts = json_decode((string)$q['options_json'], true);
        if (!is_array($opts)) {
            $opts = [];
        }
        $questionsByExam[(int)$q['exam_id']][] = [
            'id'             => (int)$q['id'],
            'question_order' => (int)$q['question_order'],
            'question_text'  => (string)$q['question_text'],
            'options'        => $opts,
            'marks'          => (float)$q['marks'],
            'correct_option' => (string)$q['correct_option'],
            'explanation'    => (string)($q['explanation'] ?? ''),
        ];
    }

    $openingsById = [];
    foreach ($cdb->query("SELECT id, external_uid, title, company_name, employment_type, location FROM career_openings")->fetchAll() as $op) {
        $openingsById[(int)$op['id']] = $op;
    }

    $projectsById = [];
    foreach ($cdb->query("SELECT id, external_uid, title, company_name, project_type, engagement FROM company_projects")->fetchAll() as $pr) {
        $projectsById[(int)$pr['id']] = $pr;
    }

    // 1. Backfill student_enrollments (content_uid, course_title_snapshot, last_accessed_at)
    $enrollRows = $pdo->query("
        SELECT se.id, se.student_id, se.content_uid, se.course_title_snapshot, se.last_accessed_at, se.enrolled_at,
               UPPER(s.code) AS subject_code, s.name AS subject_name
        FROM student_enrollments se
        JOIN subjects s ON s.id = se.subject_id
    ")->fetchAll();
    $updEnroll = $pdo->prepare("
        UPDATE student_enrollments
        SET content_uid = COALESCE(content_uid, :cuid),
            course_title_snapshot = COALESCE(course_title_snapshot, :tsnap),
            last_accessed_at = COALESCE(last_accessed_at, :last_acc)
        WHERE id = :id
    ");
    $lastProgStmt = $pdo->prepare("SELECT MAX(updated_at) FROM student_lesson_progress WHERE student_id = :sid AND UPPER(subject_code) = :cc");
    foreach ($enrollRows as $er) {
        $cc = strtoupper(trim((string)$er['subject_code']));
        $cur = $curByCode[$cc] ?? null;
        $lastProgStmt->execute(['sid' => (int)$er['student_id'], 'cc' => $cc]);
        $maxLpAt = $lastProgStmt->fetchColumn();
        $updEnroll->execute([
            'cuid'     => $cur['external_uid'] ?? null,
            'tsnap'    => mb_substr((string)($cur['title'] ?? $er['subject_name']), 0, 180),
            'last_acc' => $maxLpAt ?: $er['enrolled_at'],
            'id'       => (int)$er['id'],
        ]);
    }

    // 2. Backfill student_lesson_progress (content_uid) & prune non-enrolled pre-CMS orphan fixture rows
    $activeEnrollPairs = [];
    foreach ($pdo->query("
        SELECT se.student_id, UPPER(s.code) AS subject_code
        FROM student_enrollments se
        JOIN subjects s ON s.id = se.subject_id
        WHERE se.status != 'dropped'
    ")->fetchAll() as $pair) {
        $activeEnrollPairs[(int)$pair['student_id'] . '|' . strtoupper(trim((string)$pair['subject_code']))] = true;
    }

    $lpRows = $pdo->query("SELECT id, student_id, subject_code, lesson_code, content_uid FROM student_lesson_progress")->fetchAll();
    $updLp = $pdo->prepare("UPDATE student_lesson_progress SET content_uid = :cuid WHERE id = :id");
    $delLp = $pdo->prepare("DELETE FROM student_lesson_progress WHERE id = :id");
    foreach ($lpRows as $lp) {
        $cc  = strtoupper(trim((string)$lp['subject_code']));
        $lc  = trim((string)$lp['lesson_code']);
        $uid = $lessonsByCourseAndId[$cc . '|' . $lc] ?? ($lessonsById[$lc] ?? null);

        if ($uid !== null) {
            if (empty($lp['content_uid'])) {
                $updLp->execute(['cuid' => $uid, 'id' => (int)$lp['id']]);
            }
        } else {
            // Only prune orphan pre-CMS rows if the student is NOT enrolled in that course code
            $enrKey = (int)$lp['student_id'] . '|' . $cc;
            if (!isset($activeEnrollPairs[$enrKey]) && !isset($curByCode[$cc])) {
                $delLp->execute(['id' => (int)$lp['id']]);
            }
        }
    }

    // 3. Backfill assessment_submissions (content_uid + snapshots)
    $subRows = $pdo->query("SELECT id, assignment_id, content_uid, assignment_title_snapshot FROM assessment_submissions")->fetchAll();
    $updSub = $pdo->prepare("
        UPDATE assessment_submissions
        SET content_uid = COALESCE(content_uid, :cuid),
            course_code = COALESCE(course_code, :ccode),
            assignment_title_snapshot = COALESCE(assignment_title_snapshot, :tsnap),
            max_score_snapshot = COALESCE(max_score_snapshot, :msnap),
            due_date_snapshot = COALESCE(due_date_snapshot, :dsnap)
        WHERE id = :id
    ");
    foreach ($subRows as $sr) {
        $a = $assignById[(string)$sr['assignment_id']] ?? null;
        if (!$a) {
            continue;
        }
        $updSub->execute([
            'cuid'  => $a['external_uid'] ?? null,
            'ccode' => strtoupper(trim((string)($a['course_code'] ?? ''))),
            'tsnap' => mb_substr((string)$a['title'], 0, 255),
            'msnap' => (int)($a['max_score'] ?? 100),
            'dsnap' => !empty($a['due_date']) ? (string)$a['due_date'] : null,
            'id'    => (int)$sr['id'],
        ]);
    }

    // 4. Backfill online_exam_attempts (content_uid + metadata & question snapshots)
    $attRows = $pdo->query("
        SELECT id, exam_id, content_uid, exam_title_snapshot, questions_snapshot_json
        FROM online_exam_attempts
    ")->fetchAll();
    $updAtt = $pdo->prepare("
        UPDATE online_exam_attempts
        SET content_uid = COALESCE(content_uid, :cuid),
            exam_code_snapshot = COALESCE(exam_code_snapshot, :ecode),
            exam_title_snapshot = COALESCE(exam_title_snapshot, :etitle),
            course_code_snapshot = COALESCE(course_code_snapshot, :ccode),
            passing_marks_snapshot = COALESCE(passing_marks_snapshot, :pmarks),
            duration_minutes_snapshot = COALESCE(duration_minutes_snapshot, :dmins),
            questions_snapshot_json = COALESCE(questions_snapshot_json, :qsnap)
        WHERE id = :id
    ");
    foreach ($attRows as $at) {
        $eid = (int)$at['exam_id'];
        $ex  = $examById[$eid] ?? null;
        if (!$ex) {
            continue;
        }
        $qList = $questionsByExam[$eid] ?? [];
        $updAtt->execute([
            'cuid'   => $ex['external_uid'] ?? null,
            'ecode'  => (string)($ex['code'] ?? ''),
            'etitle' => mb_substr((string)($ex['title'] ?? ''), 0, 200),
            'ccode'  => strtoupper(trim((string)($ex['course_code'] ?? ''))),
            'pmarks' => (float)($ex['passing_marks'] ?? 0),
            'dmins'  => max(1, (int)($ex['duration_minutes'] ?? 30)),
            'qsnap'  => !empty($qList) ? json_encode($qList, JSON_UNESCAPED_UNICODE) : null,
            'id'     => (int)$at['id'],
        ]);
    }

    // 5. Backfill job_applications & project_applications (any existing rows)
    $jobRows = $pdo->query("SELECT id, job_opening_id FROM job_applications WHERE content_uid IS NULL OR opening_title_snapshot IS NULL")->fetchAll();
    $updJob = $pdo->prepare("
        UPDATE job_applications
        SET content_uid = COALESCE(content_uid, :cuid),
            opening_title_snapshot = COALESCE(opening_title_snapshot, :tsnap),
            company_name_snapshot = COALESCE(company_name_snapshot, :csnap),
            employment_type_snapshot = COALESCE(employment_type_snapshot, :esnap),
            location_snapshot = COALESCE(location_snapshot, :lsnap)
        WHERE id = :id
    ");
    foreach ($jobRows as $jr) {
        $op = $openingsById[(int)$jr['job_opening_id']] ?? null;
        if (!$op) {
            continue;
        }
        $updJob->execute([
            'cuid'  => $op['external_uid'] ?? null,
            'tsnap' => mb_substr((string)$op['title'], 0, 255),
            'csnap' => mb_substr((string)$op['company_name'], 0, 255),
            'esnap' => mb_substr((string)($op['employment_type'] ?? ''), 0, 128),
            'lsnap' => mb_substr((string)($op['location'] ?? ''), 0, 255),
            'id'    => (int)$jr['id'],
        ]);
    }

    $projRows = $pdo->query("SELECT id, project_id FROM project_applications WHERE content_uid IS NULL OR project_title_snapshot IS NULL")->fetchAll();
    $updProj = $pdo->prepare("
        UPDATE project_applications
        SET content_uid = COALESCE(content_uid, :cuid),
            project_title_snapshot = COALESCE(project_title_snapshot, :tsnap),
            company_name_snapshot = COALESCE(company_name_snapshot, :csnap),
            project_type_snapshot = COALESCE(project_type_snapshot, :ptsnap),
            engagement_snapshot = COALESCE(engagement_snapshot, :engsnap)
        WHERE id = :id
    ");
    foreach ($projRows as $pr) {
        $cp = $projectsById[(int)$pr['project_id']] ?? null;
        if (!$cp) {
            continue;
        }
        $updProj->execute([
            'cuid'    => $cp['external_uid'] ?? null,
            'tsnap'   => mb_substr((string)$cp['title'], 0, 255),
            'csnap'   => mb_substr((string)$cp['company_name'], 0, 255),
            'ptsnap'  => mb_substr((string)($cp['project_type'] ?? ''), 0, 128),
            'engsnap' => mb_substr((string)($cp['engagement'] ?? ''), 0, 255),
            'id'      => (int)$pr['id'],
        ]);
    }
};
