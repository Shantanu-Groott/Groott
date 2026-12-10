<?php
declare(strict_types=1);

namespace App\Repositories\Staff;

use App\Core\Db;
use InvalidArgumentException;

class TeachingAssignmentRepository
{
    public function all(): array
    {
        return Db::staff()->query(
            'SELECT ta.*, u.full_name AS staff_name, u.staff_code
             FROM teaching_assignments ta
             JOIN staff_users u ON u.id = ta.staff_id
             WHERE u.deleted_at IS NULL
             ORDER BY ta.status ASC, ta.id DESC'
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = Db::staff()->prepare('SELECT * FROM teaching_assignments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createOrReactivate(array $data): int
    {
        $pdo = Db::staff();
        $staffId = (int)$data['staff_id'];
        $subjectId = (int)$data['subject_id'];
        $classId = (int)$data['class_id'];
        $yearId = (int)$data['academic_year_id'];

        if ($staffId <= 0 || $subjectId <= 0 || $classId <= 0 || $yearId <= 0) {
            throw new InvalidArgumentException('Staff, subject, batch, and academic year are required.');
        }

        $roleInCourse = in_array($data['role_in_course'] ?? 'primary', ['primary', 'co_teacher', 'lab_instructor', 'guest'], true)
            ? (string)$data['role_in_course']
            : 'primary';

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "INSERT INTO teaching_assignments (staff_id, subject_id, class_id, academic_year_id, role_in_course, status, starts_on, ends_on, assigned_by)
                 VALUES (:sid, :subid, :cid, :yid, :ric, 'active', :starts, :ends, :by)
                 ON DUPLICATE KEY UPDATE
                   role_in_course = VALUES(role_in_course),
                   status = 'active',
                   starts_on = VALUES(starts_on),
                   ends_on = VALUES(ends_on),
                   assigned_by = VALUES(assigned_by)"
            )->execute([
                'sid'    => $staffId,
                'subid'  => $subjectId,
                'cid'    => $classId,
                'yid'    => $yearId,
                'ric'    => $roleInCourse,
                'starts' => $data['starts_on'] ?: date('Y-m-d'),
                'ends'   => $data['ends_on'] ?: null,
                'by'     => $data['assigned_by'] ?? null,
            ]);

            $id = (int)$pdo->lastInsertId();
            if ($id === 0) {
                $chk = $pdo->prepare('SELECT id FROM teaching_assignments WHERE staff_id = ? AND subject_id = ? AND class_id = ? AND academic_year_id = ? LIMIT 1');
                $chk->execute([$staffId, $subjectId, $classId, $yearId]);
                $id = (int)$chk->fetchColumn();
            }

            $pdo->prepare('UPDATE staff_users SET access_version = access_version + 1 WHERE id = :sid')->execute(['sid' => $staffId]);
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function endAssignment(int $id): void
    {
        $pdo = Db::staff();
        $row = $this->find($id);
        if (!$row) {
            return;
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE teaching_assignments SET status = 'ended', ends_on = COALESCE(ends_on, CURDATE()) WHERE id = :id")
                ->execute(['id' => $id]);
            $pdo->prepare('UPDATE staff_users SET access_version = access_version + 1 WHERE id = :sid')
                ->execute(['sid' => (int)$row['staff_id']]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
