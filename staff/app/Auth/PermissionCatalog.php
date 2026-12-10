<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * Single code-owned source of truth for all Staff ERP permissions,
 * their scope dimensions, admin-only restrictions, and faculty role defaults.
 */
final class PermissionCatalog
{
    /** @return array<int, array{code:string, module:string, label:string, scope_dim:string, is_admin_only:bool, sort_order:int}> */
    public static function all(): array
    {
        return [
            ['code' => 'dashboard.view', 'module' => 'dashboard', 'label' => 'View dashboard', 'scope_dim' => 'none', 'is_admin_only' => false, 'sort_order' => 10],

            ['code' => 'students.view', 'module' => 'students', 'label' => 'View students (basic)', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 20],
            ['code' => 'students.view_sensitive', 'module' => 'students', 'label' => 'View sensitive student fields', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 21],
            ['code' => 'students.create', 'module' => 'students', 'label' => 'Create students', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 22],
            ['code' => 'students.update', 'module' => 'students', 'label' => 'Update students', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 23],
            ['code' => 'students.delete', 'module' => 'students', 'label' => 'Archive/delete students', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 24],
            ['code' => 'students.export', 'module' => 'students', 'label' => 'Export student list', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 25],

            ['code' => 'staff.view', 'module' => 'staff', 'label' => 'View staff accounts', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 30],
            ['code' => 'staff.create', 'module' => 'staff', 'label' => 'Create staff accounts', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 31],
            ['code' => 'staff.update', 'module' => 'staff', 'label' => 'Update staff accounts', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 32],
            ['code' => 'staff.delete', 'module' => 'staff', 'label' => 'Archive/delete staff accounts', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 33],
            ['code' => 'access.policy.view', 'module' => 'access', 'label' => 'View access policies', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 34],
            ['code' => 'access.policy.manage', 'module' => 'access', 'label' => 'Manage access policies', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 35],
            ['code' => 'access.assignment.manage', 'module' => 'access', 'label' => 'Manage teaching assignments', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 36],

            ['code' => 'academics.view', 'module' => 'academics', 'label' => 'View academic structure', 'scope_dim' => 'none', 'is_admin_only' => false, 'sort_order' => 40],
            ['code' => 'batches.view', 'module' => 'academics', 'label' => 'View batches', 'scope_dim' => 'class', 'is_admin_only' => false, 'sort_order' => 41],
            ['code' => 'batches.manage', 'module' => 'academics', 'label' => 'Manage batches', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 42],
            ['code' => 'subjects.view', 'module' => 'academics', 'label' => 'View subjects', 'scope_dim' => 'subject', 'is_admin_only' => false, 'sort_order' => 43],
            ['code' => 'subjects.manage', 'module' => 'academics', 'label' => 'Provision & manage subjects', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 44],
            ['code' => 'enrollments.view', 'module' => 'academics', 'label' => 'View student enrollments', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 45],
            ['code' => 'enrollments.manage', 'module' => 'academics', 'label' => 'Manage student enrollments', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 46],

            ['code' => 'curriculum.view', 'module' => 'curriculum', 'label' => 'View curriculum & lessons', 'scope_dim' => 'subject', 'is_admin_only' => false, 'sort_order' => 50],
            ['code' => 'curriculum.create', 'module' => 'curriculum', 'label' => 'Create curricula', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 51],
            ['code' => 'curriculum.update', 'module' => 'curriculum', 'label' => 'Edit modules & lessons', 'scope_dim' => 'subject', 'is_admin_only' => false, 'sort_order' => 52],
            ['code' => 'curriculum.publish', 'module' => 'curriculum', 'label' => 'Publish curriculum content', 'scope_dim' => 'subject', 'is_admin_only' => false, 'sort_order' => 53],

            ['code' => 'lectures.view', 'module' => 'lectures', 'label' => 'View lecture sessions', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 60],
            ['code' => 'lectures.create', 'module' => 'lectures', 'label' => 'Schedule lecture sessions', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 61],
            ['code' => 'lectures.update', 'module' => 'lectures', 'label' => 'Update lecture sessions', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 62],
            ['code' => 'lectures.cancel', 'module' => 'lectures', 'label' => 'Cancel lecture sessions', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 63],

            ['code' => 'attendance.view', 'module' => 'attendance', 'label' => 'View attendance register', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 70],
            ['code' => 'attendance.mark', 'module' => 'attendance', 'label' => 'Mark attendance', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 71],
            ['code' => 'attendance.submit', 'module' => 'attendance', 'label' => 'Submit attendance register', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 72],
            ['code' => 'attendance.override', 'module' => 'attendance', 'label' => 'Override locked attendance', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 73],
            ['code' => 'attendance.export', 'module' => 'attendance', 'label' => 'Export attendance records', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 74],

            ['code' => 'exams.view', 'module' => 'exams', 'label' => 'View exams', 'scope_dim' => 'class', 'is_admin_only' => false, 'sort_order' => 80],
            ['code' => 'exams.create', 'module' => 'exams', 'label' => 'Create exams', 'scope_dim' => 'class', 'is_admin_only' => false, 'sort_order' => 81],
            ['code' => 'exams.update', 'module' => 'exams', 'label' => 'Update exams', 'scope_dim' => 'class', 'is_admin_only' => false, 'sort_order' => 82],

            ['code' => 'marks.view', 'module' => 'marks', 'label' => 'View exam marks', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 85],
            ['code' => 'marks.enter', 'module' => 'marks', 'label' => 'Enter exam marks', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 86],
            ['code' => 'marks.override', 'module' => 'marks', 'label' => 'Override marks with reason', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 87],

            ['code' => 'assignments.view', 'module' => 'assignments', 'label' => 'View assignments & submissions', 'scope_dim' => 'subject', 'is_admin_only' => false, 'sort_order' => 90],
            ['code' => 'assignments.create', 'module' => 'assignments', 'label' => 'Create & delete assignments', 'scope_dim' => 'subject', 'is_admin_only' => false, 'sort_order' => 91],
            ['code' => 'assignments.evaluate', 'module' => 'assignments', 'label' => 'Evaluate student submissions', 'scope_dim' => 'subject', 'is_admin_only' => false, 'sort_order' => 92],

            ['code' => 'announcements.view', 'module' => 'notices', 'label' => 'View notices & announcements', 'scope_dim' => 'none', 'is_admin_only' => false, 'sort_order' => 100],
            ['code' => 'announcements.create', 'module' => 'notices', 'label' => 'Create notices & announcements', 'scope_dim' => 'none', 'is_admin_only' => false, 'sort_order' => 101],
            ['code' => 'announcements.publish', 'module' => 'notices', 'label' => 'Publish/remove notices', 'scope_dim' => 'none', 'is_admin_only' => false, 'sort_order' => 102],

            ['code' => 'career.view', 'module' => 'career', 'label' => 'View openings & projects', 'scope_dim' => 'none', 'is_admin_only' => false, 'sort_order' => 110],
            ['code' => 'career.manage', 'module' => 'career', 'label' => 'Publish/remove openings & projects', 'scope_dim' => 'none', 'is_admin_only' => false, 'sort_order' => 111],

            ['code' => 'fees.view', 'module' => 'fees', 'label' => 'View fee invoices', 'scope_dim' => 'class', 'is_admin_only' => false, 'sort_order' => 115],
            ['code' => 'fees.manage', 'module' => 'fees', 'label' => 'Issue & remove fee invoices', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 116],

            ['code' => 'certificates.view', 'module' => 'certificates', 'label' => 'View issued student certificates', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 118],
            ['code' => 'certificates.manage', 'module' => 'certificates', 'label' => 'Issue & revoke student certificates', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 119],

            ['code' => 'reports.attendance', 'module' => 'reports', 'label' => 'View attendance reports', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 120],
            ['code' => 'reports.academic', 'module' => 'reports', 'label' => 'View academic & marks reports', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 121],
            ['code' => 'reports.export', 'module' => 'reports', 'label' => 'Export reports (CSV)', 'scope_dim' => 'subject_class', 'is_admin_only' => false, 'sort_order' => 122],

            ['code' => 'audit.view', 'module' => 'operations', 'label' => 'View staff audit log', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 130],
            ['code' => 'settings.manage', 'module' => 'operations', 'label' => 'Manage system & portal settings', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 131],
            ['code' => 'integrity.view', 'module' => 'operations', 'label' => 'Run cross-DB integrity checks', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 132],
            ['code' => 'outbox.manage', 'module' => 'operations', 'label' => 'Manage & retry outbox events', 'scope_dim' => 'none', 'is_admin_only' => true, 'sort_order' => 133],
        ];
    }

    /** @return array<string, string> permission_code => scope_mode ('all' | 'assigned') for Faculty role template */
    public static function facultyTemplate(): array
    {
        return [
            'dashboard.view'     => 'all',
            'students.view'      => 'assigned',
            'academics.view'     => 'all',
            'batches.view'       => 'assigned',
            'subjects.view'      => 'assigned',
            'enrollments.view'   => 'assigned',
            'curriculum.view'    => 'assigned',
            'curriculum.update'  => 'assigned',
            'lectures.view'      => 'assigned',
            'lectures.create'    => 'assigned',
            'lectures.update'    => 'assigned',
            'lectures.cancel'    => 'assigned',
            'attendance.view'    => 'assigned',
            'attendance.mark'    => 'assigned',
            'attendance.submit'  => 'assigned',
            'exams.view'         => 'assigned',
            'marks.view'         => 'assigned',
            'marks.enter'        => 'assigned',
            'assignments.view'   => 'assigned',
            'assignments.evaluate' => 'assigned',
            'reports.attendance' => 'assigned',
            'reports.academic'   => 'assigned',
        ];
    }

    /** @return array<string, array{code:string, module:string, label:string, scope_dim:string, is_admin_only:bool, sort_order:int}> */
    public static function indexed(): array
    {
        $map = [];
        foreach (self::all() as $perm) {
            $map[$perm['code']] = $perm;
        }
        return $map;
    }

    public static function scopeDimension(string $code): string
    {
        return self::indexed()[$code]['scope_dim'] ?? 'none';
    }

    public static function isCompatibleScope(string $scopeDim, string $scopeKind): bool
    {
        return match ($scopeDim) {
            'none'          => $scopeKind === 'all',
            'subject'       => in_array($scopeKind, ['all', 'subject'], true),
            'class'         => in_array($scopeKind, ['all', 'class'], true),
            'subject_class' => in_array($scopeKind, ['all', 'subject', 'class', 'subject_class'], true),
            default         => false,
        };
    }
}
