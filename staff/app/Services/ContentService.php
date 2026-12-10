<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Gate;
use App\Core\Session;
use App\Repositories\Content\ContentAssignmentRepository;
use App\Repositories\Content\CurriculumRepository;
use App\Repositories\Student\AcademicStructureRepository;
use App\Repositories\Student\SubmissionRepository;
use DomainException;

final class ContentService
{
    private CurriculumRepository $curricula;
    private ContentAssignmentRepository $assignments;
    private AcademicStructureRepository $academics;
    private SubmissionRepository $submissions;

    public function __construct(
        ?CurriculumRepository $curricula = null,
        ?ContentAssignmentRepository $assignments = null,
        ?AcademicStructureRepository $academics = null,
        ?SubmissionRepository $submissions = null
    ) {
        $this->curricula = $curricula ?? new CurriculumRepository();
        $this->assignments = $assignments ?? new ContentAssignmentRepository();
        $this->academics = $academics ?? new AcademicStructureRepository();
        $this->submissions = $submissions ?? new SubmissionRepository();
    }

    /** Returns curriculum codes the caller is permitted to view/edit for $permission */
    public function allowedCurriculumCodes(string $permission): ?array
    {
        $scope = Gate::scopeFor($permission);
        if ($scope->isAll()) {
            return null;
        }
        $subjects = $this->academics->subjectsScoped($scope);
        return array_values(array_unique(array_map(static fn(array $s): string => strtoupper((string)$s['code']), $subjects)));
    }

    public function subjectIdForCurriculum(string $curriculumId): int
    {
        $cur = $this->curricula->findById($curriculumId);
        if (!$cur) {
            throw new DomainException('Curriculum not found.');
        }
        $sub = $this->academics->findSubjectByCode((string)$cur['code']);
        return $sub ? (int)$sub['id'] : 0;
    }

    public function listCurriculumTree(string $permission = 'curriculum.view'): array
    {
        Gate::authorize($permission, [], false);
        $codes = $this->allowedCurriculumCodes($permission);
        $curricula = $this->curricula->curriculaForCodes($codes);
        $curIds = array_map(static fn(array $c): string => (string)$c['id'], $curricula);
        $modules = $this->curricula->modulesForCurricula($curIds);
        $modIds = array_map(static fn(array $m): string => (string)$m['id'], $modules);
        $lessons = $this->curricula->lessonsGroupedByModule($modIds);

        return [
            'curricula' => $curricula,
            'modules'   => $modules,
            'lessons'   => $lessons,
        ];
    }

    public function saveCurriculum(array $data): void
    {
        Gate::authorize('curriculum.create', [], false);
        $this->curricula->saveCurriculum($data);
        AuditService::log('curriculum.save', 'content', 'curriculum', null, null, ['id' => $data['id'], 'code' => $data['code']]);
        if (($data['status'] ?? 'published') === 'published') {
            (new SubjectProvisioner())->provisionFromCurriculum((string)$data['id']);
            (new OutboxService())->dispatch('curriculum.published', ['curriculum_id' => $data['id'], 'code' => $data['code']], 'student');
        }
    }

    public function addModule(array $data): string
    {
        $subId = $this->subjectIdForCurriculum((string)$data['curriculum_id']);
        Gate::authorize('curriculum.update', ['subject_id' => $subId > 0 ? $subId : -1], true);
        $id = $this->curricula->addModule($data);
        AuditService::log('curriculum.module.add', 'content', 'curriculum_module', null, null, ['id' => $id, 'curriculum_id' => $data['curriculum_id']]);
        return $id;
    }

    public function addLesson(array $data): string
    {
        $mod = $this->curricula->findModule((string)$data['module_id']);
        if (!$mod) {
            throw new DomainException('Module not found.');
        }
        $subId = $this->subjectIdForCurriculum((string)$mod['curriculum_id']);
        Gate::authorize('curriculum.update', ['subject_id' => $subId > 0 ? $subId : -1], true);
        $id = $this->curricula->addLesson($data);
        AuditService::log('curriculum.lesson.add', 'content', 'curriculum_lesson', null, null, ['id' => $id, 'module_id' => $data['module_id']]);
        return $id;
    }

    public function listAssignmentsAndSubmissions(): array
    {
        Gate::authorize('assignments.view', [], false);
        $codes = $this->allowedCurriculumCodes('assignments.view');
        $curricula = $this->curricula->curriculaForCodes($codes);
        $curIds = $codes === null ? null : array_map(static fn(array $c): string => (string)$c['id'], $curricula);

        $assignments = $this->assignments->forCurricula($curIds);
        $assignIds = array_map(static fn(array $a): string => (string)$a['id'], $assignments);
        $counts = $this->submissions->countsByAssignment();
        $submissions = $this->submissions->recentForAssignments($curIds === null ? null : $assignIds, 50);

        $assignMap = [];
        foreach ($assignments as &$a) {
            $a['submission_count'] = $counts[(string)$a['id']] ?? 0;
            $assignMap[(string)$a['id']] = $a;
        }
        unset($a);

        foreach ($submissions as &$s) {
            $meta = $assignMap[(string)$s['assignment_id']] ?? null;
            $s['assignment_title'] = $meta['title'] ?? (string)$s['assignment_id'];
            $s['max_score'] = (int)($meta['max_score'] ?? 100);
        }
        unset($s);

        return [
            'curricula'   => $curricula,
            'assignments' => $assignments,
            'submissions' => $submissions,
        ];
    }

    public function createAssignment(array $data): string
    {
        $subId = $this->subjectIdForCurriculum((string)$data['course_id']);
        Gate::authorize('assignments.create', ['subject_id' => $subId > 0 ? $subId : -1], true);
        $id = $this->assignments->create($data);
        AuditService::log('assignment.create', 'content', 'assignment', null, null, ['id' => $id, 'course_id' => $data['course_id'], 'title' => $data['title']]);
        return $id;
    }

    public function deleteAssignment(string $id): void
    {
        $a = $this->assignments->find($id);
        if (!$a) {
            throw new DomainException('Assignment not found.');
        }
        $subId = $this->subjectIdForCurriculum((string)$a['course_id']);
        Gate::authorize('assignments.create', ['subject_id' => $subId > 0 ? $subId : -1], true);
        $this->assignments->delete($id);
        AuditService::log('assignment.delete', 'content', 'assignment', null, $a, null);
    }

    public function gradeSubmission(int $submissionId, int $score, string $grade, string $feedback): void
    {
        $sub = $this->submissions->find($submissionId);
        if (!$sub) {
            throw new DomainException('Submission not found.');
        }
        $assign = $this->assignments->find((string)$sub['assignment_id']);
        $subId = $assign ? $this->subjectIdForCurriculum((string)$assign['course_id']) : 0;
        Gate::authorize('assignments.evaluate', ['subject_id' => $subId > 0 ? $subId : -1], true);

        $this->submissions->grade($submissionId, $score, $grade, $feedback, Session::staffName());
        AuditService::log('assignment.evaluate', 'student', 'assessment_submission', $submissionId, ['score' => $sub['score'], 'grade' => $sub['grade']], ['score' => $score, 'grade' => $grade]);
    }
}
