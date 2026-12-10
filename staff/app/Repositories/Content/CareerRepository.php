<?php
declare(strict_types=1);

namespace App\Repositories\Content;

use App\Core\Db;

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
}
