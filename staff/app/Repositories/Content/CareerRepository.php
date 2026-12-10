<?php
declare(strict_types=1);

namespace App\Repositories\Content;

use App\Core\Db;
use InvalidArgumentException;

class CareerRepository
{
    public function openings(): array
    {
        return Db::content()->query('SELECT * FROM career_openings ORDER BY created_at DESC')->fetchAll();
    }

    public function activeOpeningsCount(): int
    {
        return (int)Db::content()->query(
            "SELECT COUNT(*) FROM career_openings WHERE status IN ('active', 'open') AND (deadline IS NULL OR deadline >= CURDATE())"
        )->fetchColumn();
    }

    public function createOpening(array $data): int
    {
        $pdo = Db::content();
        $pdo->prepare(
            "INSERT INTO career_openings (company_name, title, course_codes, employment_type, location, description, skills, application_url, application_email, deadline, status)
             VALUES (:co, :ti, :cc, :et, :loc, :desc, :sk, :url, :em, :dl, 'active')"
        )->execute([
            'co'   => $data['company_name'],
            'ti'   => $data['title'],
            'cc'   => $data['course_codes'],
            'et'   => $data['employment_type'],
            'loc'  => $data['location'],
            'desc' => $data['description'],
            'sk'   => $data['skills'],
            'url'  => $data['application_url'] ?: null,
            'em'   => $data['application_email'] ?: null,
            'dl'   => $data['deadline'] ?: null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public function deleteOpening(int $id): void
    {
        Db::content()->prepare('DELETE FROM career_openings WHERE id = :id')->execute(['id' => $id]);
    }

    public function jobApplications(): array
    {
        $apps = Db::student()->query(
            "SELECT ja.*, st.roll_no, u.full_name AS student_name
             FROM job_applications ja
             JOIN students st ON st.id = ja.student_id
             JOIN users u ON u.id = st.user_id
             ORDER BY ja.applied_at DESC, ja.id DESC
             LIMIT 100"
        )->fetchAll();

        if (!$apps) {
            return [];
        }

        $openMap = [];
        foreach ($this->openings() as $op) {
            $openMap[(int)$op['id']] = $op;
        }
        foreach ($apps as &$a) {
            $op = $openMap[(int)$a['job_opening_id']] ?? null;
            $a['opening_title'] = $op['title'] ?? ('Opening #' . $a['job_opening_id']);
            $a['company_name'] = $op['company_name'] ?? '';
        }
        unset($a);
        return $apps;
    }

    public function updateJobApplicationStatus(int $id, string $status): void
    {
        if (!in_array($status, ['submitted', 'shortlisted', 'rejected', 'withdrawn'], true)) {
            throw new InvalidArgumentException('Invalid application status.');
        }
        Db::student()->prepare('UPDATE job_applications SET status = :st WHERE id = :id')
            ->execute(['st' => $status, 'id' => $id]);
    }

    public function projects(): array
    {
        return Db::content()->query('SELECT * FROM company_projects ORDER BY created_at DESC')->fetchAll();
    }

    public function activeProjectsCount(): int
    {
        return (int)Db::content()->query(
            "SELECT COUNT(*) FROM company_projects WHERE status IN ('open', 'in_progress', 'active')"
        )->fetchColumn();
    }

    public function createProject(array $data): int
    {
        $pdo = Db::content();
        $pdo->prepare(
            "INSERT INTO company_projects (company_name, title, course_codes, project_type, location, description, skills, engagement, contact_url, contact_email, status)
             VALUES (:co, :ti, :cc, :pt, :loc, :desc, :sk, :eng, :url, :em, 'open')"
        )->execute([
            'co'   => $data['company_name'],
            'ti'   => $data['title'],
            'cc'   => $data['course_codes'],
            'pt'   => $data['project_type'],
            'loc'  => $data['location'],
            'desc' => $data['description'],
            'sk'   => $data['skills'],
            'eng'  => $data['engagement'],
            'url'  => $data['contact_url'] ?: null,
            'em'   => $data['contact_email'] ?: null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public function deleteProject(int $id): void
    {
        Db::content()->prepare('DELETE FROM company_projects WHERE id = :id')->execute(['id' => $id]);
    }

    public function projectApplications(): array
    {
        $apps = Db::student()->query(
            "SELECT pa.*, st.roll_no, u.full_name AS student_name
             FROM project_applications pa
             JOIN students st ON st.id = pa.student_id
             JOIN users u ON u.id = st.user_id
             ORDER BY pa.applied_at DESC, pa.id DESC
             LIMIT 100"
        )->fetchAll();

        if (!$apps) {
            return [];
        }

        $projMap = [];
        foreach ($this->projects() as $pr) {
            $projMap[(int)$pr['id']] = $pr;
        }
        foreach ($apps as &$a) {
            $pr = $projMap[(int)$a['project_id']] ?? null;
            $a['project_title'] = $pr['title'] ?? ('Project #' . $a['project_id']);
            $a['company_name'] = $pr['company_name'] ?? '';
        }
        unset($a);
        return $apps;
    }

    public function updateProjectApplicationStatus(int $id, string $status): void
    {
        if (!in_array($status, ['pending', 'approved', 'completed', 'rejected'], true)) {
            throw new InvalidArgumentException('Invalid project application status.');
        }
        Db::student()->prepare('UPDATE project_applications SET status = :st WHERE id = :id')
            ->execute(['st' => $status, 'id' => $id]);
    }
}
