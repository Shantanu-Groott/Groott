<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Reads shared CMS/syllabus/career/notices/settings content from the `content` database (`groott_o1_content`).
 */
class ContentCatalog
{
    private static ?array $settingsCache = null;
    private static bool $contentAvailable = true;

    public static function isAvailable(): bool
    {
        return self::$contentAvailable;
    }

    /**
     * Fetch published curricula along with modules, lessons, and assignments from `groott_o1_content`.
     * @return array<string, array> Keyed by uppercase curriculum code (e.g. 'CYB-401')
     */
    public static function getCurriculaByCode(): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::$contentAvailable = false;
            return [];
        }
        self::$contentAvailable = true;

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

            $lessonsByMod = [];
            foreach ($lessonsRaw as $l) {
                $lessonsByMod[$l['module_id']][] = $l;
            }

            $modsByCur = [];
            foreach ($modulesRaw as $m) {
                $m['lessons'] = $lessonsByMod[$m['id']] ?? [];
                $modsByCur[$m['curriculum_id']][] = $m;
            }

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
     * Keep student.subjects aligned with published content.curricula metadata (without auto-enrolling).
     */
    public static function syncCurriculaToSubjects(PDO $studentDb, array $curriculaByCode): void
    {
        if (empty($curriculaByCode)) {
            return;
        }

        try {
            $deptId = (int)($studentDb->query('SELECT id FROM departments ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 1);

            $checkSub = $studentDb->prepare('SELECT id, name, instructor_name, instructor_title FROM subjects WHERE code = :code LIMIT 1');
            $insertSub = $studentDb->prepare(
                'INSERT INTO subjects (department_id, code, name, credits, instructor_name, instructor_title)
                 VALUES (:dept, :code, :name, 6, :inst, :title)'
            );
            $updateSub = $studentDb->prepare(
                'UPDATE subjects SET name = :name, instructor_name = :inst, instructor_title = :title WHERE id = :id'
            );

            foreach ($curriculaByCode as $code => $cur) {
                $safeCode = mb_substr($code, 0, 64);
                $title = mb_substr((string)$cur['title'], 0, 150);
                $inst = mb_substr((string)($cur['instructor_name'] ?: 'Faculty Lead'), 0, 120);
                $instTitle = mb_substr((string)($cur['instructor_title'] ?: 'Lead Instructor'), 0, 80);

                $checkSub->execute(['code' => $safeCode]);
                $existing = $checkSub->fetch();

                if (!$existing) {
                    $insertSub->execute([
                        'dept'  => $deptId,
                        'code'  => $safeCode,
                        'name'  => $title,
                        'inst'  => $inst,
                        'title' => $instTitle,
                    ]);
                } elseif (
                    $existing['name'] !== $title ||
                    $existing['instructor_name'] !== $inst ||
                    $existing['instructor_title'] !== $instTitle
                ) {
                    $updateSub->execute([
                        'name'  => $title,
                        'inst'  => $inst,
                        'title' => $instTitle,
                        'id'    => (int)$existing['id'],
                    ]);
                }
            }
        } catch (\Throwable $e) {
            error_log('ContentCatalog::syncCurriculaToSubjects error: ' . $e->getMessage());
        }
    }

    public static function getPortalNotices(): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

        try {
            $rows = $cdb->query('SELECT * FROM portal_notices ORDER BY created_at DESC')->fetchAll();
            return array_map(static function (array $r): array {
                return [
                    'id'                => 'cms-' . $r['id'],
                    'title'             => $r['title'],
                    'body'              => $r['content'] ?? '',
                    'category_override' => $r['category'] ?? null,
                    'is_urgent_override'=> !empty($r['is_urgent']),
                    'author_name'       => $r['published_by'] ?: 'Administration',
                    'created_at'        => $r['created_at'],
                    'source'            => 'content_db',
                ];
            }, $rows);
        } catch (\Throwable $e) {
            error_log('ContentCatalog::getPortalNotices error: ' . $e->getMessage());
            return [];
        }
    }

    public static function getCareerOpenings(string $search = ''): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

        try {
            $sql = "SELECT * FROM career_openings WHERE status IN ('active', 'open')";
            $params = [];
            if ($search !== '') {
                $sql .= ' AND (company_name LIKE :s1 OR title LIKE :s2 OR skills LIKE :s3 OR description LIKE :s4)';
                $like = '%' . $search . '%';
                $params = ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like];
            }
            $sql .= ' ORDER BY created_at DESC, id DESC';

            $stmt = $cdb->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            error_log('ContentCatalog::getCareerOpenings error: ' . $e->getMessage());
            return [];
        }
    }

    public static function findCareerOpening(int $id): ?array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb || $id <= 0) {
            return null;
        }
        try {
            $stmt = $cdb->prepare('SELECT * FROM career_openings WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('ContentCatalog::findCareerOpening error: ' . $e->getMessage());
            return null;
        }
    }

    public static function getCompanyProjects(string $search = ''): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return [];
        }

        try {
            $sql = 'SELECT * FROM company_projects WHERE 1=1';
            $params = [];
            if ($search !== '') {
                $sql .= ' AND (company_name LIKE :s1 OR title LIKE :s2 OR skills LIKE :s3 OR description LIKE :s4)';
                $like = '%' . $search . '%';
                $params = ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like];
            }
            $sql .= " ORDER BY CASE status WHEN 'open' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'active' THEN 2 ELSE 3 END ASC, id DESC";

            $stmt = $cdb->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            error_log('ContentCatalog::getCompanyProjects error: ' . $e->getMessage());
            return [];
        }
    }

    public static function findCompanyProject(int $id): ?array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb || $id <= 0) {
            return null;
        }
        try {
            $stmt = $cdb->prepare('SELECT * FROM company_projects WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('ContentCatalog::findCompanyProject error: ' . $e->getMessage());
            return null;
        }
    }

    public static function getSettings(): array
    {
        if (self::$settingsCache !== null) {
            return self::$settingsCache;
        }

        $cdb = Database::getContentConnection();
        if (!$cdb) {
            return self::$settingsCache = [];
        }

        try {
            $rows = $cdb->query('SELECT setting_key, setting_value FROM portal_settings')->fetchAll();
            $out = [];
            foreach ($rows as $r) {
                $out[(string)$r['setting_key']] = (string)$r['setting_value'];
            }
            return self::$settingsCache = $out;
        } catch (\Throwable $e) {
            return self::$settingsCache = [];
        }
    }
}
