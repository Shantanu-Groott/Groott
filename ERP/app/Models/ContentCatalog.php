<?php

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Reads shared CMS/syllabus/career/notices content from the `content` database (`groott_o1_content`).
 * Gracefully returns empty results if the content DB connection is unavailable (e.g. remote credentials pending).
 */
class ContentCatalog
{
    /**
     * Fetch published curricula along with modules, lessons, and assignments from `groott_o1_content`.
     * @return array<string, array> Keyed by curriculum code (e.g. 'CYB-401')
     */
    public static function getCurriculaByCode(): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

        try {
            $curricula = $cdb->query("
                SELECT * FROM curricula
                WHERE status = 'published'
                ORDER BY created_at DESC
            ")->fetchAll();

            if (empty($curricula)) {
                return [];
            }

            $modulesRaw = $cdb->query("
                SELECT * FROM curriculum_modules
                WHERE status = 'published'
                ORDER BY display_order ASC, id ASC
            ")->fetchAll();

            $lessonsRaw = $cdb->query("
                SELECT * FROM curriculum_lessons
                WHERE status = 'published'
                ORDER BY display_order ASC, id ASC
            ")->fetchAll();

            $assignmentsRaw = $cdb->query("
                SELECT * FROM assignments
                WHERE status = 'published'
                ORDER BY due_date ASC, id ASC
            ")->fetchAll();

            // Index lessons by module_id
            $lessonsByMod = [];
            foreach ($lessonsRaw as $l) {
                $lessonsByMod[$l['module_id']][] = $l;
            }

            // Index modules by curriculum_id
            $modsByCur = [];
            foreach ($modulesRaw as $m) {
                $m['lessons'] = $lessonsByMod[$m['id']] ?? [];
                $modsByCur[$m['curriculum_id']][] = $m;
            }

            // Index assignments by course_id (curriculum id)
            $assignByCur = [];
            foreach ($assignmentsRaw as $a) {
                $assignByCur[$a['course_id']][] = $a;
            }

            $result = [];
            foreach ($curricula as $c) {
                $cid = $c['id'];
                $code = strtoupper(trim((string)$c['code']));
                $c['modules'] = $modsByCur[$cid] ?? [];
                $c['assignments'] = $assignByCur[$cid] ?? [];
                $result[$code] = $c;
            }

            return $result;
        } catch (\Throwable $e) {
            error_log('ContentCatalog::getCurriculaByCode error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Ensure published CMS curricula exist in student DB `subjects` so relational enrollments work cleanly.
     */
    public static function syncCurriculaToSubjects(PDO $studentDb, array $curriculaByCode, int $autoEnrollStudentId = 0): void
    {
        if (empty($curriculaByCode)) {
            return;
        }

        try {
            $deptId = (int)($studentDb->query("SELECT id FROM departments ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);

            $checkSub = $studentDb->prepare("SELECT id FROM subjects WHERE code = :code LIMIT 1");
            $insertSub = $studentDb->prepare("
                INSERT INTO subjects (department_id, code, name, credits, instructor_name, instructor_title)
                VALUES (:dept, :code, :name, 6, :inst, :title)
            ");
            $enrollStmt = $studentDb->prepare("
                INSERT IGNORE INTO student_enrollments (student_id, subject_id, status, progress_pct)
                VALUES (:sid, :subid, 'enrolled', 0)
            ");

            foreach ($curriculaByCode as $code => $cur) {
                $checkSub->execute(['code' => $code]);
                $existingSubId = $checkSub->fetchColumn();

                if (!$existingSubId) {
                    $insertSub->execute([
                        'dept' => $deptId,
                        'code' => mb_substr($code, 0, 20),
                        'name' => mb_substr((string)$cur['title'], 0, 150),
                        'inst' => mb_substr((string)($cur['instructor_name'] ?: 'Faculty Lead'), 0, 120),
                        'title' => mb_substr((string)($cur['instructor_title'] ?: 'Lead Instructor'), 0, 80),
                    ]);
                    $newSubId = (int)$studentDb->lastInsertId();

                    if ($autoEnrollStudentId > 0 && $newSubId > 0) {
                        $enrollStmt->execute(['sid' => $autoEnrollStudentId, 'subid' => $newSubId]);
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('ContentCatalog::syncCurriculaToSubjects error: ' . $e->getMessage());
        }
    }

    /**
     * Fetch portal notices from `groott_o1_content.portal_notices`.
     */
    public static function getPortalNotices(): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

        try {
            $rows = $cdb->query("SELECT * FROM portal_notices ORDER BY created_at DESC")->fetchAll();
            return array_map(function ($r) {
                return [
                    'id' => 'cms-' . $r['id'],
                    'title' => $r['title'],
                    'body' => $r['content'] ?? '',
                    'category_override' => $r['category'] ?? null,
                    'is_urgent_override' => !empty($r['is_urgent']),
                    'author_name' => $r['published_by'] ?: 'Administration',
                    'created_at' => $r['created_at'],
                    'source' => 'content_db',
                ];
            }, $rows);
        } catch (\Throwable $e) {
            error_log('ContentCatalog::getPortalNotices error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Fetch published career openings from `groott_o1_content.career_openings`
     * and sync new entries into `job_openings` if present.
     */
    public static function syncCareerOpenings(PDO $studentDb): void
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return;
        }

        try {
            $rows = $cdb->query("SELECT * FROM career_openings WHERE status = 'active' ORDER BY id DESC")->fetchAll();
            if (empty($rows)) {
                return;
            }

            $chk = $studentDb->prepare("SELECT id FROM job_openings WHERE title = :t AND company_name = :c LIMIT 1");
            $ins = $studentDb->prepare("
                INSERT INTO job_openings (company_name, title, employment_type, location, course_codes, deadline, skills, description, application_email, status)
                VALUES (:co, :ti, :et, :loc, :cc, :dl, :sk, :desc, :em, 'active')
            ");

            foreach ($rows as $r) {
                $chk->execute(['t' => $r['title'], 'c' => $r['company_name']]);
                if (!$chk->fetch()) {
                    $ins->execute([
                        'co' => mb_substr((string)$r['company_name'], 0, 120),
                        'ti' => mb_substr((string)$r['title'], 0, 150),
                        'et' => mb_substr((string)($r['employment_type'] ?: 'Full Time'), 0, 60),
                        'loc' => mb_substr((string)($r['location'] ?: 'Remote'), 0, 120),
                        'cc' => $r['course_codes'] ?? 'ALL',
                        'dl' => mb_substr((string)($r['deadline'] ?: 'Open'), 0, 60),
                        'sk' => (string)($r['skills'] ?? ''),
                        'desc' => (string)($r['description'] ?? ''),
                        'em' => mb_substr((string)($r['application_email'] ?: 'careers@kalavanta.edu'), 0, 120),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            error_log('ContentCatalog::syncCareerOpenings error: ' . $e->getMessage());
        }
    }

    /**
     * Fetch published company projects from `groott_o1_content.company_projects`
     * and sync new entries into `student_projects` if present.
     */
    public static function syncCompanyProjects(PDO $studentDb): void
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return;
        }

        try {
            $rows = $cdb->query("SELECT * FROM company_projects ORDER BY id DESC")->fetchAll();
            if (empty($rows)) {
                return;
            }

            $chk = $studentDb->prepare("SELECT id FROM student_projects WHERE title = :t AND company_name = :c LIMIT 1");
            $ins = $studentDb->prepare("
                INSERT INTO student_projects (company_name, title, project_type, location, course_codes, engagement, skills, description, contact_email, status)
                VALUES (:co, :ti, :pt, :loc, :cc, :eng, :sk, :desc, :em, :st)
            ");

            foreach ($rows as $r) {
                $chk->execute(['t' => $r['title'], 'c' => $r['company_name']]);
                if (!$chk->fetch()) {
                    $st = in_array($r['status'] ?? '', ['open', 'in_progress', 'completed'], true) ? $r['status'] : 'open';
                    $ins->execute([
                        'co' => mb_substr((string)$r['company_name'], 0, 120),
                        'ti' => mb_substr((string)$r['title'], 0, 150),
                        'pt' => mb_substr((string)($r['project_type'] ?: 'Industry Practical Lab'), 0, 80),
                        'loc' => mb_substr((string)($r['location'] ?: 'Remote'), 0, 120),
                        'cc' => $r['course_codes'] ?? 'ALL',
                        'eng' => mb_substr((string)($r['engagement'] ?: '8 Weeks'), 0, 60),
                        'sk' => (string)($r['skills'] ?? ''),
                        'desc' => (string)($r['description'] ?? ''),
                        'em' => mb_substr((string)($r['contact_email'] ?: 'projects@kalavanta.edu'), 0, 120),
                        'st' => $st,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            error_log('ContentCatalog::syncCompanyProjects error: ' . $e->getMessage());
        }
    }

    /**
     * Fetch key-value settings from `groott_o1_content.portal_settings`.
     */
    public static function getSettings(): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

        try {
            $rows = $cdb->query("SELECT setting_key, setting_value FROM portal_settings")->fetchAll();
            $out = [];
            foreach ($rows as $r) {
                $out[$r['setting_key']] = $r['setting_value'];
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }
}
