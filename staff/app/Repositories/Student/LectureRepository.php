<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Auth\ScopeFilter;
use App\Core\Db;
use InvalidArgumentException;

class LectureRepository
{
    public function allScoped(ScopeFilter $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql('lc.subject_id', 'lc.class_id', 'subject_class', $params);
        $stmt = Db::student()->prepare(
            "SELECT lc.*, sub.code AS subject_code, sub.name AS subject_name, c.name AS class_name
             FROM live_classes lc
             LEFT JOIN subjects sub ON sub.id = lc.subject_id
             LEFT JOIN classes c ON c.id = lc.class_id
             {$where}
             ORDER BY FIELD(lc.status, 'live', 'scheduled', 'completed'), lc.scheduled_at DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = Db::student()->prepare('SELECT * FROM live_classes WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createWithConflictCheck(array $data): int
    {
        $pdo = Db::student();
        $pdo->beginTransaction();
        try {
            $start = (string)$data['scheduled_at'];
            $mins = max(15, (int)$data['duration_minutes']);
            $classId = (int)$data['class_id'];

            // Lock class rows to avoid concurrent overlap race
            if ($classId > 0) {
                $chk = $pdo->prepare(
                    "SELECT id FROM live_classes
                     WHERE class_id = :cid
                       AND status IN ('live', 'scheduled')
                       AND scheduled_at < DATE_ADD(:start1, INTERVAL {$mins} MINUTE)
                       AND DATE_ADD(scheduled_at, INTERVAL duration_minutes MINUTE) > :start2
                     FOR UPDATE"
                );
                $chk->execute(['cid' => $classId, 'start1' => $start, 'start2' => $start]);
                if ($chk->fetch()) {
                    throw new InvalidArgumentException('Another active or scheduled session overlaps this batch time slot.');
                }
            }

            $pdo->prepare(
                'INSERT INTO live_classes (title, subject_id, class_id, room_code, meeting_url, scheduled_at, duration_minutes, status, presenter_name, description, prerequisites)
                 VALUES (:title, :subject_id, :class_id, :room_code, :meeting_url, :scheduled_at, :duration_minutes, :status, :presenter_name, :description, :prerequisites)'
            )->execute([
                'title'            => $data['title'],
                'subject_id'       => (int)$data['subject_id'] > 0 ? (int)$data['subject_id'] : null,
                'class_id'         => $classId > 0 ? $classId : null,
                'room_code'        => $data['room_code'] ?: 'SEC-LAB-804',
                'meeting_url'      => $data['meeting_url'],
                'scheduled_at'     => $start,
                'duration_minutes' => $mins,
                'status'           => in_array($data['status'], ['live', 'scheduled', 'completed'], true) ? $data['status'] : 'scheduled',
                'presenter_name'   => $data['presenter_name'] ?: 'Faculty',
                'description'      => $data['description'] ?: null,
                'prerequisites'    => $data['prerequisites'] ?: null,
            ]);
            $id = (int)$pdo->lastInsertId();
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateStatus(int $id, string $status): void
    {
        if (!in_array($status, ['live', 'scheduled', 'completed'], true)) {
            return;
        }
        Db::student()->prepare('UPDATE live_classes SET status = :st WHERE id = :id')->execute(['st' => $status, 'id' => $id]);
    }
}
