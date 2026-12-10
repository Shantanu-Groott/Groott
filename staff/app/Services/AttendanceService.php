<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Gate;
use App\Core\Db;
use App\Repositories\Student\AttendanceRepository;
use DomainException;
use InvalidArgumentException;

final class AttendanceService
{
    private AttendanceRepository $repo;

    public function __construct(?AttendanceRepository $repo = null)
    {
        $this->repo = $repo ?? new AttendanceRepository();
    }

    public function rosterFor(int $subjectId, int $classId, string $date): array
    {
        Gate::authorize('attendance.view', ['subject_id' => $subjectId, 'class_id' => $classId], true);
        return $this->repo->rosterFor($subjectId, $classId, $date);
    }

    public function recentScoped(int $limit = 30): array
    {
        Gate::authorize('attendance.view', [], false);
        return $this->repo->recentScoped(Gate::scopeFor('attendance.view'), $limit);
    }

    /**
     * Marks attendance for a batch-subject roster, validating every student_id
     * against active student_enrollments and enforcing edit-window / override rules.
     *
     * @param array<int, string> $statuses student_id => status ('present'|'absent'|'late'|'excused')
     * @param array<int, string> $remarks student_id => remark
     */
    public function submitRoster(
        int $subjectId,
        int $classId,
        string $date,
        array $statuses,
        array $remarks = [],
        string $overrideReason = ''
    ): int {
        Gate::authorize('attendance.mark', ['subject_id' => $subjectId, 'class_id' => $classId], true);

        $windowDays = $this->editWindowDays();
        $daysAgo = (int)floor((strtotime(date('Y-m-d')) - strtotime($date)) / 86400);
        if ($daysAgo > $windowDays || $daysAgo < -1) {
            Gate::authorize('attendance.override', ['subject_id' => $subjectId, 'class_id' => $classId], false);
            if (trim($overrideReason) === '') {
                throw new InvalidArgumentException("Attendance older than {$windowDays} days requires an override reason.");
            }
        }

        $saved = 0;
        foreach ($statuses as $sid => $status) {
            $studentId = (int)$sid;
            if (!in_array($status, ['present', 'absent', 'late', 'excused'], true)) {
                throw new InvalidArgumentException("Invalid attendance status [{$status}].");
            }
            if (!$this->repo->isEnrolledInRoster($studentId, $subjectId, $classId)) {
                throw new DomainException("Student #{$studentId} is not actively enrolled in this subject and batch.");
            }

            $this->repo->upsertRecord(
                $studentId,
                $subjectId,
                $date,
                $status,
                (string)($remarks[$studentId] ?? '')
            );
            $saved++;
        }

        AuditService::log(
            $overrideReason !== '' ? 'attendance.override' : 'attendance.submit',
            'student',
            'attendance',
            null,
            null,
            ['subject_id' => $subjectId, 'class_id' => $classId, 'date' => $date, 'count' => $saved],
            $overrideReason !== '' ? ['reason' => $overrideReason] : null
        );

        return $saved;
    }

    private function editWindowDays(): int
    {
        try {
            $val = Db::staff()->query("SELECT setting_value FROM app_settings WHERE setting_key = 'attendance.edit_window_days' LIMIT 1")->fetchColumn();
            return $val !== false ? max(0, (int)$val) : 7;
        } catch (\Throwable $e) {
            return 7;
        }
    }
}
