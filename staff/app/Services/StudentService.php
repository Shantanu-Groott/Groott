<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Gate;
use App\Repositories\Student\StudentRepository;
use DomainException;

final class StudentService
{
    private StudentRepository $repo;

    public function __construct(?StudentRepository $repo = null)
    {
        $this->repo = $repo ?? new StudentRepository();
    }

    public function listScoped(): array
    {
        Gate::authorize('students.view', [], false);
        $scope = Gate::scopeFor('students.view');
        $includeSensitive = Gate::allows('students.view_sensitive');
        return $this->repo->allScoped($scope, $includeSensitive);
    }

    public function findScoped(int $studentId): array
    {
        Gate::authorize('students.view', [], false);
        $student = $this->repo->find($studentId, Gate::allows('students.view_sensitive'));
        if (!$student) {
            throw new \App\Core\Exceptions\HttpException(404, 'Student not found.');
        }

        if (!Gate::isSuper()) {
            $contexts = $this->repo->enrollmentContexts($studentId);
            $matched = false;
            foreach ($contexts as $ctx) {
                if (Gate::allows('students.view', $ctx)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                Gate::authorize('students.view', ['subject_id' => -1, 'class_id' => (int)$student['class_id']], true);
            }
        }

        return $student;
    }

    public function create(array $data): int
    {
        Gate::authorize('students.create', [], false);
        $id = $this->repo->create($data);
        AuditService::log('student.create', 'student', 'student', $id, null, [
            'roll_no'  => $data['roll_no'],
            'class_id' => $data['class_id'],
            'email'    => $data['email'],
        ]);
        return $id;
    }

    public function update(int $id, array $data): void
    {
        Gate::authorize('students.update', [], false);
        $before = $this->repo->find($id, false);
        if (!$before) {
            throw new DomainException('Student not found.');
        }
        $this->repo->update($id, $data);
        AuditService::log(
            'student.update',
            'student',
            'student',
            $id,
            ['roll_no' => $before['roll_no'], 'class_id' => $before['class_id'], 'email' => $before['email']],
            ['roll_no' => $data['roll_no'], 'class_id' => $data['class_id'], 'email' => $data['email']]
        );
    }

    public function archive(int $id): void
    {
        Gate::authorize('students.delete', [], false);
        $before = $this->repo->find($id, false);
        if (!$before) {
            throw new DomainException('Student not found.');
        }
        $this->repo->archive($id);
        AuditService::log('student.archive', 'student', 'student', $id, ['status' => $before['account_status']], ['status' => 'suspended']);
    }
}
