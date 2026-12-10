<?php
declare(strict_types=1);

namespace App\Repositories\Content;

use App\Core\Db;

class ContentAssignmentRepository
{
    /** @param array<int, string>|null $curriculumIds Null = ALL */
    public function forCurricula(?array $curriculumIds): array
    {
        if ($curriculumIds !== null && $curriculumIds === []) {
            return [];
        }
        if ($curriculumIds === null) {
            return Db::content()->query('SELECT * FROM assignments ORDER BY due_date ASC, title ASC')->fetchAll();
        }
        $in = implode(',', array_fill(0, count($curriculumIds), '?'));
        $stmt = Db::content()->prepare("SELECT * FROM assignments WHERE course_id IN ({$in}) ORDER BY due_date ASC, title ASC");
        $stmt->execute(array_values($curriculumIds));
        return $stmt->fetchAll();
    }

    public function find(string $id): ?array
    {
        $stmt = Db::content()->prepare('SELECT * FROM assignments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): string
    {
        $id = 'assign-' . bin2hex(random_bytes(8));
        Db::content()->prepare(
            "INSERT INTO assignments (id, course_id, title, module_title, instructions, due_date, max_score, status)
             VALUES (:id, :cid, :title, :mod, :inst, :due, :max, 'published')"
        )->execute([
            'id'    => $id,
            'cid'   => $data['course_id'],
            'title' => $data['title'],
            'mod'   => $data['module_title'],
            'inst'  => $data['instructions'],
            'due'   => $data['due_date'],
            'max'   => max(1, (int)$data['max_score']),
        ]);
        return $id;
    }

    public function delete(string $id): void
    {
        Db::content()->prepare('DELETE FROM assignments WHERE id = :id')->execute(['id' => $id]);
    }
}
