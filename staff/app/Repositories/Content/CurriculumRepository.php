<?php
declare(strict_types=1);

namespace App\Repositories\Content;

use App\Core\Db;

class CurriculumRepository
{
    /** @param array<int, string>|null $allowedCodes Null = ALL */
    public function curriculaForCodes(?array $allowedCodes): array
    {
        if ($allowedCodes !== null && $allowedCodes === []) {
            return [];
        }
        if ($allowedCodes === null) {
            return Db::content()->query('SELECT * FROM curricula ORDER BY title ASC')->fetchAll();
        }
        $in = implode(',', array_fill(0, count($allowedCodes), '?'));
        $stmt = Db::content()->prepare("SELECT * FROM curricula WHERE UPPER(code) IN ({$in}) ORDER BY title ASC");
        $stmt->execute(array_map('strtoupper', array_values($allowedCodes)));
        return $stmt->fetchAll();
    }

    public function findById(string $id): ?array
    {
        $stmt = Db::content()->prepare('SELECT * FROM curricula WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findModule(string $moduleId): ?array
    {
        $stmt = Db::content()->prepare('SELECT * FROM curriculum_modules WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $moduleId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @param array<int, string>|null $curriculumIds */
    public function modulesForCurricula(?array $curriculumIds): array
    {
        if ($curriculumIds !== null && $curriculumIds === []) {
            return [];
        }
        $params = [];
        $extra = '';
        if ($curriculumIds !== null) {
            $in = implode(',', array_fill(0, count($curriculumIds), '?'));
            $extra = " AND m.curriculum_id IN ({$in})";
            $params = array_values($curriculumIds);
        }
        $stmt = Db::content()->prepare(
            "SELECT m.*, c.code AS curriculum_code
             FROM curriculum_modules m
             JOIN curricula c ON c.id = m.curriculum_id
             WHERE 1=1 {$extra}
             ORDER BY c.title ASC, m.display_order ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    public function lessonsGroupedByModule(?array $moduleIds = null): array
    {
        if ($moduleIds !== null && $moduleIds === []) {
            return [];
        }
        $params = [];
        $where = '';
        if ($moduleIds !== null) {
            $in = implode(',', array_fill(0, count($moduleIds), '?'));
            $where = "WHERE module_id IN ({$in})";
            $params = array_values($moduleIds);
        }
        $stmt = Db::content()->prepare("SELECT * FROM curriculum_lessons {$where} ORDER BY display_order ASC, id ASC");
        $stmt->execute($params);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(string)$row['module_id']][] = $row;
        }
        return $grouped;
    }

    public function saveCurriculum(array $data): void
    {
        Db::content()->prepare(
            'INSERT INTO curricula (id, code, title, description, level, duration_weeks, batch_timing, instructor_name, instructor_title, status)
             VALUES (:id, :code, :title, :description, :level, :duration_weeks, :batch_timing, :instructor_name, :instructor_title, :status)
             ON DUPLICATE KEY UPDATE
               code = VALUES(code),
               title = VALUES(title),
               description = VALUES(description),
               level = VALUES(level),
               duration_weeks = VALUES(duration_weeks),
               batch_timing = VALUES(batch_timing),
               instructor_name = VALUES(instructor_name),
               instructor_title = VALUES(instructor_title),
               status = VALUES(status)'
        )->execute([
            'id'               => $data['id'],
            'code'             => strtoupper(trim((string)$data['code'])),
            'title'            => trim((string)$data['title']),
            'description'      => $data['description'] ?? '',
            'level'            => $data['level'] ?? '',
            'duration_weeks'   => max(0, (int)($data['duration_weeks'] ?? 0)),
            'batch_timing'     => $data['batch_timing'] ?? '',
            'instructor_name'  => $data['instructor_name'] ?? '',
            'instructor_title' => $data['instructor_title'] ?? '',
            'status'           => in_array($data['status'] ?? 'published', ['draft', 'published', 'archived'], true) ? $data['status'] : 'published',
        ]);
    }

    public function setStatus(string $id, string $status): void
    {
        if (!in_array($status, ['draft', 'published', 'archived'], true)) {
            return;
        }
        Db::content()->prepare('UPDATE curricula SET status = :st WHERE id = :id')->execute(['st' => $status, 'id' => $id]);
    }

    public function addModule(array $data): string
    {
        $id = 'module-' . bin2hex(random_bytes(8));
        Db::content()->prepare(
            'INSERT INTO curriculum_modules (id, curriculum_id, title, subtitle, description, display_order, status)
             VALUES (:id, :cid, :title, :subtitle, :description, :ord, :st)'
        )->execute([
            'id'          => $id,
            'cid'         => $data['curriculum_id'],
            'title'       => $data['title'],
            'subtitle'    => $data['subtitle'] ?? '',
            'description' => $data['description'] ?? '',
            'ord'         => max(1, (int)($data['display_order'] ?? 1)),
            'st'          => 'published',
        ]);
        return $id;
    }

    public function addLesson(array $data): string
    {
        $id = 'lesson-' . bin2hex(random_bytes(8));
        Db::content()->prepare(
            'INSERT INTO curriculum_lessons (id, module_id, title, duration, notes_file, display_order, status)
             VALUES (:id, :mid, :title, :duration, :notes, :ord, :st)'
        )->execute([
            'id'       => $id,
            'mid'      => $data['module_id'],
            'title'    => $data['title'],
            'duration' => $data['duration'] ?? '2 hours',
            'notes'    => $data['notes_file'] ?? '',
            'ord'      => max(1, (int)($data['display_order'] ?? 1)),
            'st'       => 'published',
        ]);
        return $id;
    }
}
