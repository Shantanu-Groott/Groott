<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Gate;
use App\Core\Session;
use App\Repositories\Staff\TeachingAssignmentRepository;
use App\Repositories\Student\AcademicStructureRepository;
use DomainException;

final class TeachingAssignmentService
{
    private TeachingAssignmentRepository $repo;
    private AcademicStructureRepository $academics;

    public function __construct(?TeachingAssignmentRepository $repo = null, ?AcademicStructureRepository $academics = null)
    {
        $this->repo = $repo ?? new TeachingAssignmentRepository();
        $this->academics = $academics ?? new AcademicStructureRepository();
    }

    public function listAll(): array
    {
        Gate::authorize('access.assignment.manage', [], false);
        $rows = $this->repo->all();

        $subjects = [];
        foreach ($this->academics->subjectsScoped(\App\Auth\ScopeFilter::all()) as $s) {
            $subjects[(int)$s['id']] = $s;
        }
        $classes = [];
        foreach ($this->academics->classesScoped(\App\Auth\ScopeFilter::all()) as $c) {
            $classes[(int)$c['id']] = $c;
        }
        $years = [];
        foreach ($this->academics->academicYears() as $y) {
            $years[(int)$y['id']] = $y;
        }

        foreach ($rows as &$r) {
            $sub = $subjects[(int)$r['subject_id']] ?? null;
            $cls = $classes[(int)$r['class_id']] ?? null;
            $yr = $years[(int)$r['academic_year_id']] ?? null;
            $r['subject_label'] = $sub ? ($sub['code'] . ' · ' . $sub['name']) : ('Subject #' . $r['subject_id']);
            $r['class_label'] = $cls ? ($cls['name'] . (!empty($cls['division']) ? ' ' . $cls['division'] : '')) : ('Class #' . $r['class_id']);
            $r['year_label'] = $yr ? $yr['label'] : ('Year #' . $r['academic_year_id']);
        }
        unset($r);

        return $rows;
    }

    public function assign(array $data): int
    {
        Gate::authorize('access.assignment.manage', [], false);
        $staffId = (int)($data['staff_id'] ?? 0);
        if ($staffId === Session::staffId()) {
            throw new DomainException('You cannot modify your own teaching assignments.');
        }

        $subjectId = (int)($data['subject_id'] ?? 0);
        $classId = (int)($data['class_id'] ?? 0);
        $yearId = (int)($data['academic_year_id'] ?? 0);

        if (!$this->academics->findSubject($subjectId)) {
            throw new DomainException('Selected subject does not exist in Student DB.');
        }
        if (!$this->academics->findClass($classId)) {
            throw new DomainException('Selected batch does not exist in Student DB.');
        }
        if (!$this->academics->findAcademicYear($yearId)) {
            throw new DomainException('Selected academic year does not exist in Student DB.');
        }

        $data['assigned_by'] = Session::staffId();
        $id = $this->repo->createOrReactivate($data);

        AuditService::log(
            'access.assignment.assign',
            'staff',
            'teaching_assignment',
            $id,
            null,
            ['staff_id' => $staffId, 'subject_id' => $subjectId, 'class_id' => $classId, 'academic_year_id' => $yearId]
        );

        return $id;
    }

    public function endAssignment(int $id): void
    {
        Gate::authorize('access.assignment.manage', [], false);
        $before = $this->repo->find($id);
        if (!$before) {
            return;
        }
        if ((int)$before['staff_id'] === Session::staffId()) {
            throw new DomainException('You cannot modify your own teaching assignments.');
        }
        $this->repo->endAssignment($id);
        AuditService::log('access.assignment.end', 'staff', 'teaching_assignment', $id, $before, ['status' => 'ended']);
    }
}
