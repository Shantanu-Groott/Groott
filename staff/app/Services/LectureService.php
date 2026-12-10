<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Gate;
use App\Repositories\Student\LectureRepository;
use DomainException;

final class LectureService
{
    private LectureRepository $repo;

    public function __construct(?LectureRepository $repo = null)
    {
        $this->repo = $repo ?? new LectureRepository();
    }

    public function listScoped(): array
    {
        Gate::authorize('lectures.view', [], false);
        return $this->repo->allScoped(Gate::scopeFor('lectures.view'));
    }

    public function schedule(array $data): int
    {
        $subjectId = (int)($data['subject_id'] ?? 0);
        $classId = (int)($data['class_id'] ?? 0);
        Gate::authorize('lectures.create', ['subject_id' => $subjectId, 'class_id' => $classId], true);

        $id = $this->repo->createWithConflictCheck($data);
        AuditService::log('lecture.create', 'student', 'live_class', $id, null, [
            'title'      => $data['title'],
            'subject_id' => $subjectId,
            'class_id'   => $classId,
        ]);
        return $id;
    }

    public function updateStatus(int $id, string $status): void
    {
        $row = $this->repo->find($id);
        if (!$row) {
            throw new DomainException('Lecture session not found.');
        }

        $perm = $status === 'completed' ? 'lectures.update' : 'lectures.update';
        Gate::authorize($perm, [
            'subject_id' => (int)($row['subject_id'] ?? 0),
            'class_id'   => (int)($row['class_id'] ?? 0),
        ], true);

        $this->repo->updateStatus($id, $status);
        AuditService::log('lecture.status', 'student', 'live_class', $id, ['status' => $row['status']], ['status' => $status]);
    }
}
