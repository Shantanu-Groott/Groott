<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Gate;
use App\Repositories\Student\AttendanceRepository;
use App\Repositories\Student\ExamMarkRepository;
use DomainException;
use InvalidArgumentException;

final class ExamMarkService
{
    private ExamMarkRepository $repo;
    private AttendanceRepository $rosterRepo;

    public function __construct(?ExamMarkRepository $repo = null, ?AttendanceRepository $rosterRepo = null)
    {
        $this->repo = $repo ?? new ExamMarkRepository();
        $this->rosterRepo = $rosterRepo ?? new AttendanceRepository();
    }

    public function listExamsScoped(): array
    {
        Gate::authorize('exams.view', [], false);
        return $this->repo->examsScoped(Gate::scopeFor('exams.view'));
    }

    public function createExam(int $classId, string $name, ?string $examDate): int
    {
        Gate::authorize('exams.create', ['class_id' => $classId], true);
        if (trim($name) === '') {
            throw new InvalidArgumentException('Exam name is required.');
        }
        $id = $this->repo->createExam($classId, $name, $examDate);
        AuditService::log('exam.create', 'student', 'exam', $id, null, ['class_id' => $classId, 'name' => $name, 'exam_date' => $examDate]);
        return $id;
    }

    public function rosterForExamSubject(int $examId, int $subjectId): array
    {
        $exam = $this->repo->findExam($examId);
        if (!$exam) {
            throw new DomainException('Exam not found.');
        }
        $classId = (int)$exam['class_id'];
        Gate::authorize('marks.view', ['subject_id' => $subjectId, 'class_id' => $classId], true);
        return ['exam' => $exam, 'roster' => $this->repo->rosterForExamSubject($examId, $subjectId, $classId)];
    }

    public function saveMark(int $examId, int $studentId, int $subjectId, float $obtained, float $max, string $overrideReason = ''): void
    {
        $exam = $this->repo->findExam($examId);
        if (!$exam) {
            throw new DomainException('Exam not found.');
        }
        $classId = (int)$exam['class_id'];

        if ($obtained < 0 || $max <= 0 || $obtained > $max) {
            throw new InvalidArgumentException('Marks must be non-negative and not exceed max marks.');
        }
        if (!$this->rosterRepo->isEnrolledInRoster($studentId, $subjectId, $classId)) {
            throw new DomainException('Student is not actively enrolled in this subject and batch.');
        }

        $existing = $this->repo->findMark($examId, $studentId, $subjectId);
        if ($existing) {
            Gate::authorize('marks.override', ['subject_id' => $subjectId, 'class_id' => $classId], false);
            if (trim($overrideReason) === '') {
                throw new InvalidArgumentException('Updating an existing mark requires an override reason.');
            }
        } else {
            Gate::authorize('marks.enter', ['subject_id' => $subjectId, 'class_id' => $classId], true);
        }

        $this->repo->saveMark($examId, $studentId, $subjectId, $obtained, $max);
        AuditService::log(
            $existing ? 'marks.override' : 'marks.enter',
            'student',
            'mark',
            $existing ? (int)$existing['id'] : null,
            $existing ? ['marks_obtained' => $existing['marks_obtained'], 'max_marks' => $existing['max_marks']] : null,
            ['exam_id' => $examId, 'student_id' => $studentId, 'subject_id' => $subjectId, 'marks_obtained' => $obtained, 'max_marks' => $max],
            $overrideReason !== '' ? ['reason' => $overrideReason] : null
        );
    }

    public function recentMarksScoped(int $limit = 40): array
    {
        Gate::authorize('marks.view', [], false);
        return $this->repo->recentMarksScoped(Gate::scopeFor('marks.view'), $limit);
    }
}
