<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Repositories\Staff\OutboxRepository;

final class OutboxService
{
    private OutboxRepository $repo;

    public function __construct(?OutboxRepository $repo = null)
    {
        $this->repo = $repo ?? new OutboxRepository();
    }

    public function dispatch(string $event, array $payload, string $targetDb = 'student'): int
    {
        return $this->repo->enqueue($event, $payload, $targetDb);
    }

    /** Processes pending outbox events idempotently with retry/backoff. */
    public function processPending(int $batchSize = 50): array
    {
        $events = $this->repo->fetchPending($batchSize);
        $done = 0;
        $failed = 0;

        foreach ($events as $ev) {
            $id = (int)$ev['id'];
            $attempts = (int)$ev['attempts'];
            $payload = json_decode((string)$ev['payload'], true) ?: [];

            try {
                $this->handleEvent((string)$ev['event'], $payload);
                $this->repo->markDone($id);
                $done++;
            } catch (\Throwable $e) {
                $this->repo->markRetryOrFail($id, $attempts, $e->getMessage());
                $failed++;
            }
        }

        return ['processed' => count($events), 'done' => $done, 'failed' => $failed];
    }

    private function handleEvent(string $event, array $payload): void
    {
        switch ($event) {
            case 'curriculum.published':
                if (!empty($payload['curriculum_id'])) {
                    (new SubjectProvisioner())->provisionFromCurriculum((string)$payload['curriculum_id']);
                }
                break;

            case 'career.opening.published':
                $this->syncOpeningToStudentDb($payload);
                break;

            case 'career.project.published':
                $this->syncProjectToStudentDb($payload);
                break;

            default:
                // Unknown informational events are acknowledged idempotently
                break;
        }
    }

    private function syncOpeningToStudentDb(array $p): void
    {
        if (empty($p['title']) || empty($p['company_name'])) {
            return;
        }
        $db = Db::student();
        $chk = $db->prepare('SELECT id FROM job_openings WHERE title = :t AND company_name = :c LIMIT 1');
        $chk->execute(['t' => $p['title'], 'c' => $p['company_name']]);
        if ($chk->fetch()) {
            return;
        }
        $db->prepare(
            "INSERT INTO job_openings (company_name, title, employment_type, location, course_codes, deadline, skills, description, application_email, status)
             VALUES (:co, :ti, :et, :loc, :cc, :dl, :sk, :desc, :em, 'active')"
        )->execute([
            'co'   => mb_substr((string)$p['company_name'], 0, 120),
            'ti'   => mb_substr((string)$p['title'], 0, 150),
            'et'   => mb_substr((string)($p['employment_type'] ?: 'Full Time'), 0, 60),
            'loc'  => mb_substr((string)($p['location'] ?: 'Remote'), 0, 120),
            'cc'   => (string)($p['course_codes'] ?? 'ALL'),
            'dl'   => mb_substr((string)($p['deadline'] ?: 'Open'), 0, 60),
            'sk'   => (string)($p['skills'] ?? ''),
            'desc' => (string)($p['description'] ?? ''),
            'em'   => mb_substr((string)($p['application_email'] ?: 'careers@kalavanta.edu'), 0, 120),
        ]);
    }

    private function syncProjectToStudentDb(array $p): void
    {
        if (empty($p['title']) || empty($p['company_name'])) {
            return;
        }
        $db = Db::student();
        $chk = $db->prepare('SELECT id FROM student_projects WHERE title = :t AND company_name = :c LIMIT 1');
        $chk->execute(['t' => $p['title'], 'c' => $p['company_name']]);
        if ($chk->fetch()) {
            return;
        }
        $db->prepare(
            "INSERT INTO student_projects (company_name, title, project_type, location, course_codes, engagement, skills, description, contact_email, status)
             VALUES (:co, :ti, :pt, :loc, :cc, :eng, :sk, :desc, :em, 'open')"
        )->execute([
            'co'   => mb_substr((string)$p['company_name'], 0, 120),
            'ti'   => mb_substr((string)$p['title'], 0, 150),
            'pt'   => mb_substr((string)($p['project_type'] ?: 'Industry Practical Lab'), 0, 80),
            'loc'  => mb_substr((string)($p['location'] ?: 'Remote'), 0, 120),
            'cc'   => (string)($p['course_codes'] ?? 'ALL'),
            'eng'  => mb_substr((string)($p['engagement'] ?: '8 Weeks'), 0, 60),
            'sk'   => (string)($p['skills'] ?? ''),
            'desc' => (string)($p['description'] ?? ''),
            'em'   => mb_substr((string)($p['contact_email'] ?: 'projects@kalavanta.edu'), 0, 120),
        ]);
    }
}
