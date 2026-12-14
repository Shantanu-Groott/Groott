<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Logger;
use PDO;

/**
 * Reads shared CMS/syllabus/career/notices/settings content from `content` DB (`groott_o1_content`).
 * Includes in-memory + atomic file TTL caching, soft-delete filtering (`deleted_at IS NULL`),
 * and graceful degradation when Content DB is unreachable.
 */
class ContentCatalog
{
    private static ?array $settingsCache = null;
    private static array $memCache = [];
    private static bool $contentAvailable = true;

    public static function isAvailable(): bool
    {
        return self::$contentAvailable;
    }

    /**
     * Clear in-process and disk TTL caches (called by seeders, tests, or CLI tools).
     */
    public static function clearCache(): void
    {
        self::$settingsCache = null;
        self::$memCache = [];
        $dir = self::cacheDir();
        if (is_dir($dir)) {
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
        }
    }

    /**
     * Fetch published curricula along with modules, lessons, and assignments from `groott_o1_content`.
     * @return array<string, array> Keyed by uppercase curriculum code (e.g. 'CYB-401')
     */
    public static function getCurriculaByCode(): array
    {
        $cached = self::cacheGet('curricula_by_code');
        if ($cached !== null) {
            return $cached;
        }

        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::markUnavailable('getCurriculaByCode');
            return [];
        }
        self::$contentAvailable = true;

        try {
            $curricula = $cdb->query("
                SELECT * FROM curricula
                WHERE status = 'published' AND deleted_at IS NULL
                ORDER BY created_at DESC
            ")->fetchAll();

            if (empty($curricula)) {
                return self::cachePut('curricula_by_code', []);
            }

            $modulesRaw = $cdb->query("
                SELECT * FROM curriculum_modules
                WHERE status = 'published' AND deleted_at IS NULL
                ORDER BY display_order ASC, id ASC
            ")->fetchAll();

            $lessonsRaw = $cdb->query("
                SELECT * FROM curriculum_lessons
                WHERE status = 'published' AND deleted_at IS NULL
                ORDER BY display_order ASC, id ASC
            ")->fetchAll();

            $assignmentsRaw = $cdb->query("
                SELECT * FROM assignments
                WHERE status = 'published' AND deleted_at IS NULL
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

            return self::cachePut('curricula_by_code', $result);
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'getCurriculaByCode', 'error' => $e->getMessage()]);
            self::$contentAvailable = false;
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
            Logger::error('content_db.sync_subjects_failed', ['error' => $e->getMessage()]);
        }
    }

    public static function getPortalNotices(): array
    {
        $cached = self::cacheGet('portal_notices');
        if ($cached !== null) {
            return $cached;
        }

        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::markUnavailable('getPortalNotices');
            return [];
        }

        try {
            $rows = $cdb->query('SELECT * FROM portal_notices WHERE deleted_at IS NULL ORDER BY created_at DESC')->fetchAll();
            $mapped = array_map(static function (array $r): array {
                return [
                    'id'                 => 'cms-' . $r['id'],
                    'external_uid'       => $r['external_uid'] ?? null,
                    'title'              => $r['title'],
                    'body'               => $r['content'] ?? '',
                    'category_override'  => $r['category'] ?? null,
                    'is_urgent_override' => !empty($r['is_urgent']),
                    'author_name'        => $r['published_by'] ?: 'Administration',
                    'created_at'         => $r['created_at'],
                    'source'             => 'content_db',
                ];
            }, $rows);
            return self::cachePut('portal_notices', $mapped);
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'getPortalNotices', 'error' => $e->getMessage()]);
            self::$contentAvailable = false;
            return [];
        }
    }

    /**
     * SQL COUNT(*) for CMS `portal_notices` matching an optional category/urgency filter.
     */
    public static function countPortalNotices(string $filter = 'all'): int
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::markUnavailable('countPortalNotices');
            return 0;
        }
        try {
            $where = self::noticeFilterSql($filter);
            return (int)$cdb->query("SELECT COUNT(*) FROM portal_notices WHERE deleted_at IS NULL {$where}")->fetchColumn();
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'countPortalNotices', 'error' => $e->getMessage()]);
            self::$contentAvailable = false;
            return 0;
        }
    }

    /**
     * Fetch bounded top-N sorted notices from Content DB for SQL-level cross-DB merge pagination.
     */
    public static function getPortalNoticesSlice(int $limit, string $filter = 'all'): array
    {
        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::markUnavailable('getPortalNoticesSlice');
            return [];
        }
        try {
            $where = self::noticeFilterSql($filter);
            $stmt = $cdb->prepare("SELECT * FROM portal_notices WHERE deleted_at IS NULL {$where} ORDER BY created_at DESC, id DESC LIMIT :lim");
            $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
            $stmt->execute();
            return array_map(static function (array $r): array {
                return [
                    'id'                 => 'cms-' . $r['id'],
                    'external_uid'       => $r['external_uid'] ?? null,
                    'title'              => $r['title'],
                    'body'               => $r['content'] ?? '',
                    'category_override'  => $r['category'] ?? null,
                    'is_urgent_override' => !empty($r['is_urgent']),
                    'author_name'        => $r['published_by'] ?: 'Administration',
                    'created_at'         => $r['created_at'],
                    'source'             => 'content_db',
                ];
            }, $stmt->fetchAll());
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'getPortalNoticesSlice', 'error' => $e->getMessage()]);
            self::$contentAvailable = false;
            return [];
        }
    }

    private static function noticeFilterSql(string $filter): string
    {
        return match (strtolower(trim($filter))) {
            'exam'     => "AND LOWER(TRIM(category)) IN ('exam', 'examinations', 'examination', 'assessment')",
            'event'    => "AND LOWER(TRIM(category)) IN ('event', 'events', 'placement', 'career', 'hackathon')",
            'system'   => "AND LOWER(TRIM(category)) IN ('system', 'maintenance', 'infrastructure')",
            'urgent'   => "AND is_urgent = 1",
            'academic' => "AND LOWER(TRIM(category)) NOT IN ('exam', 'examinations', 'examination', 'assessment', 'event', 'events', 'placement', 'career', 'hackathon', 'system', 'maintenance', 'infrastructure')",
            default    => '',
        };
    }

    public static function getCareerOpenings(string $search = ''): array
    {
        if ($search === '') {
            $cached = self::cacheGet('career_openings');
            if ($cached !== null) {
                return $cached;
            }
        }

        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::markUnavailable('getCareerOpenings');
            return [];
        }

        try {
            $sql = "SELECT * FROM career_openings WHERE deleted_at IS NULL AND status IN ('active', 'open')";
            $params = [];
            if ($search !== '') {
                $sql .= ' AND (company_name LIKE :s1 OR title LIKE :s2 OR skills LIKE :s3 OR description LIKE :s4)';
                $like = '%' . $search . '%';
                $params = ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like];
            }
            $sql .= ' ORDER BY created_at DESC, id DESC';

            $stmt = $cdb->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            if ($search === '') {
                return self::cachePut('career_openings', $rows);
            }
            return $rows;
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'getCareerOpenings', 'error' => $e->getMessage()]);
            self::$contentAvailable = false;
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
            $stmt = $cdb->prepare('SELECT * FROM career_openings WHERE id = :id AND deleted_at IS NULL LIMIT 1');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'findCareerOpening', 'error' => $e->getMessage()]);
            return null;
        }
    }

    public static function getCompanyProjects(string $search = ''): array
    {
        if ($search === '') {
            $cached = self::cacheGet('company_projects');
            if ($cached !== null) {
                return $cached;
            }
        }

        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::markUnavailable('getCompanyProjects');
            return [];
        }

        try {
            $sql = 'SELECT * FROM company_projects WHERE deleted_at IS NULL';
            $params = [];
            if ($search !== '') {
                $sql .= ' AND (company_name LIKE :s1 OR title LIKE :s2 OR skills LIKE :s3 OR description LIKE :s4)';
                $like = '%' . $search . '%';
                $params = ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like];
            }
            $sql .= " ORDER BY CASE status WHEN 'open' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'active' THEN 2 ELSE 3 END ASC, id DESC";

            $stmt = $cdb->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            if ($search === '') {
                return self::cachePut('company_projects', $rows);
            }
            return $rows;
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'getCompanyProjects', 'error' => $e->getMessage()]);
            self::$contentAvailable = false;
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
            $stmt = $cdb->prepare('SELECT * FROM company_projects WHERE id = :id AND deleted_at IS NULL LIMIT 1');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'findCompanyProject', 'error' => $e->getMessage()]);
            return null;
        }
    }

    public static function getSettings(): array
    {
        if (self::$settingsCache !== null) {
            return self::$settingsCache;
        }
        $cached = self::cacheGet('portal_settings');
        if ($cached !== null) {
            return self::$settingsCache = $cached;
        }

        $cdb = Database::getContentConnection();
        if (!$cdb) {
            self::markUnavailable('getSettings');
            return self::$settingsCache = [];
        }

        try {
            $rows = $cdb->query('SELECT setting_key, setting_value FROM portal_settings')->fetchAll();
            $out = [];
            foreach ($rows as $r) {
                $out[(string)$r['setting_key']] = (string)$r['setting_value'];
            }
            return self::$settingsCache = self::cachePut('portal_settings', $out);
        } catch (\Throwable $e) {
            Logger::error('content_db.query_failed', ['method' => 'getSettings', 'error' => $e->getMessage()]);
            self::$contentAvailable = false;
            return self::$settingsCache = [];
        }
    }

    private static function markUnavailable(string $method): void
    {
        self::$contentAvailable = false;
        Logger::warning('content_db.unavailable', ['method' => $method]);
    }

    private static function cacheTtl(): int
    {
        $envVal = getenv('CONTENT_CACHE_TTL');
        if ($envVal === false || $envVal === '') {
            return PHP_SAPI === 'cli' ? 0 : 60;
        }
        return max(0, (int)$envVal);
    }

    private static function cacheDir(): string
    {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        return $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'content';
    }

    private static function cacheGet(string $key): ?array
    {
        if (array_key_exists($key, self::$memCache)) {
            return self::$memCache[$key];
        }
        $ttl = self::cacheTtl();
        if ($ttl <= 0) {
            return null;
        }
        $path = self::cacheDir() . DIRECTORY_SEPARATOR . $key . '.json';
        if (!is_file($path)) {
            return null;
        }
        $mtime = @filemtime($path);
        if ($mtime === false || (time() - $mtime) > $ttl) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        return self::$memCache[$key] = $decoded;
    }

    private static function cachePut(string $key, array $data): array
    {
        self::$memCache[$key] = $data;
        $ttl = self::cacheTtl();
        if ($ttl <= 0) {
            return $data;
        }
        $dir = self::cacheDir();
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return $data;
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        if ($json !== false) {
            @file_put_contents($dir . DIRECTORY_SEPARATOR . $key . '.json', $json, LOCK_EX);
        }
        return $data;
    }
}
