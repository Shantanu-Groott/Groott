<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;

final class IntegrityChecker
{
    /** @return array{ok:bool, issues:array<int, array{severity:string, domain:string, detail:string}>, checked_at:string} */
    public function run(): array
    {
        $issues = [];
        $staffDb = Db::staff();
        $studentDb = Db::student();
        $contentDb = Db::content();

        $subjectIds = array_flip(array_map('intval', $studentDb->query('SELECT id FROM subjects')->fetchAll(\PDO::FETCH_COLUMN)));
        $classIds = array_flip(array_map('intval', $studentDb->query('SELECT id FROM classes')->fetchAll(\PDO::FETCH_COLUMN)));
        $yearIds = array_flip(array_map('intval', $studentDb->query('SELECT id FROM academic_years')->fetchAll(\PDO::FETCH_COLUMN)));
        $deptIds = array_flip(array_map('intval', $studentDb->query('SELECT id FROM departments')->fetchAll(\PDO::FETCH_COLUMN)));

        $subjectCodes = array_flip(array_map('strtoupper', $studentDb->query('SELECT code FROM subjects')->fetchAll(\PDO::FETCH_COLUMN)));

        // 1. Teaching assignments pointing to missing subject/class/academic year
        foreach ($staffDb->query('SELECT id, staff_id, subject_id, class_id, academic_year_id FROM teaching_assignments')->fetchAll() as $ta) {
            if (!isset($subjectIds[(int)$ta['subject_id']])) {
                $issues[] = ['severity' => 'error', 'domain' => 'teaching_assignments', 'detail' => "Assignment #{$ta['id']} references missing student.subjects.id={$ta['subject_id']}."];
            }
            if (!isset($classIds[(int)$ta['class_id']])) {
                $issues[] = ['severity' => 'error', 'domain' => 'teaching_assignments', 'detail' => "Assignment #{$ta['id']} references missing student.classes.id={$ta['class_id']}."];
            }
            if (!isset($yearIds[(int)$ta['academic_year_id']])) {
                $issues[] = ['severity' => 'error', 'domain' => 'teaching_assignments', 'detail' => "Assignment #{$ta['id']} references missing student.academic_years.id={$ta['academic_year_id']}."];
            }
        }

        // 2. Policy scopes pointing to missing subject/class
        foreach ($staffDb->query('SELECT id, policy_id, scope_kind, subject_id, class_id FROM access_policy_scopes')->fetchAll() as $sc) {
            if (in_array($sc['scope_kind'], ['subject', 'subject_class'], true) && !isset($subjectIds[(int)$sc['subject_id']])) {
                $issues[] = ['severity' => 'error', 'domain' => 'access_policy_scopes', 'detail' => "Scope #{$sc['id']} (policy #{$sc['policy_id']}) references missing student.subjects.id={$sc['subject_id']}."];
            }
            if (in_array($sc['scope_kind'], ['class', 'subject_class'], true) && !isset($classIds[(int)$sc['class_id']])) {
                $issues[] = ['severity' => 'error', 'domain' => 'access_policy_scopes', 'detail' => "Scope #{$sc['id']} (policy #{$sc['policy_id']}) references missing student.classes.id={$sc['class_id']}."];
            }
        }

        // 3. Staff profiles pointing to missing departments
        foreach ($staffDb->query('SELECT staff_id, department_id FROM staff_profiles WHERE department_id IS NOT NULL')->fetchAll() as $sp) {
            if (!isset($deptIds[(int)$sp['department_id']])) {
                $issues[] = ['severity' => 'warn', 'domain' => 'staff_profiles', 'detail' => "Staff #{$sp['staff_id']} references missing student.departments.id={$sp['department_id']}."];
            }
        }

        // 4. Published curricula without matching Student DB subject by code
        foreach ($contentDb->query("SELECT id, code, title FROM curricula WHERE status = 'published'")->fetchAll() as $cur) {
            $code = strtoupper(trim((string)$cur['code']));
            if (!isset($subjectCodes[$code])) {
                $issues[] = ['severity' => 'warn', 'domain' => 'curricula', 'detail' => "Published curriculum [{$code}] ({$cur['title']}) has no matching student.subjects row. Use Subject Provisioner."];
            }
        }

        // 5. Assessment submissions referencing missing content assignments
        $assignIds = array_flip($contentDb->query('SELECT id FROM assignments')->fetchAll(\PDO::FETCH_COLUMN));
        foreach ($studentDb->query('SELECT id, assignment_id FROM assessment_submissions')->fetchAll() as $sub) {
            if (!isset($assignIds[(string)$sub['assignment_id']])) {
                $issues[] = ['severity' => 'warn', 'domain' => 'assessment_submissions', 'detail' => "Submission #{$sub['id']} references missing content.assignments.id={$sub['assignment_id']}."];
            }
        }

        // 6. Job & project applications referencing missing content openings/projects
        $openingIds = array_flip(array_map('intval', $contentDb->query('SELECT id FROM career_openings')->fetchAll(\PDO::FETCH_COLUMN)));
        foreach ($studentDb->query('SELECT id, job_opening_id FROM job_applications')->fetchAll() as $ja) {
            if (!isset($openingIds[(int)$ja['job_opening_id']])) {
                $issues[] = ['severity' => 'warn', 'domain' => 'job_applications', 'detail' => "Job application #{$ja['id']} references missing content.career_openings.id={$ja['job_opening_id']}."];
            }
        }
        $projectIds = array_flip(array_map('intval', $contentDb->query('SELECT id FROM company_projects')->fetchAll(\PDO::FETCH_COLUMN)));
        foreach ($studentDb->query('SELECT id, project_id FROM project_applications')->fetchAll() as $pa) {
            if (!isset($projectIds[(int)$pa['project_id']])) {
                $issues[] = ['severity' => 'warn', 'domain' => 'project_applications', 'detail' => "Project application #{$pa['id']} references missing content.company_projects.id={$pa['project_id']}."];
            }
        }

        return [
            'ok'         => $issues === [],
            'issues'     => $issues,
            'checked_at' => gmdate('Y-m-d H:i:s') . ' UTC',
        ];
    }
}
