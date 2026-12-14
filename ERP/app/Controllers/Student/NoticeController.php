<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\ContentCatalog;
use App\Models\Student;
use App\Services\Logger;
use PDO;

class NoticeController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }

        $rawFilter = strtolower(trim((string)$request->input('filter', 'all')));
        $filter = in_array($rawFilter, ['all', 'exam', 'academic', 'event', 'system', 'urgent'], true) ? $rawFilter : 'all';
        $page = max(1, (int)$request->input('page', 1));
        $perPage = 12;

        $whereAnn = match ($filter) {
            'exam'     => "AND LOWER(TRIM(a.category)) IN ('exam', 'examinations', 'examination', 'assessment')",
            'event'    => "AND LOWER(TRIM(a.category)) IN ('event', 'events', 'placement', 'career', 'hackathon')",
            'system'   => "AND LOWER(TRIM(a.category)) IN ('system', 'maintenance', 'infrastructure')",
            'urgent'   => "AND a.is_urgent = 1",
            'academic' => "AND LOWER(TRIM(a.category)) NOT IN ('exam', 'examinations', 'examination', 'assessment', 'event', 'events', 'placement', 'career', 'hackathon', 'system', 'maintenance', 'infrastructure')",
            default    => '',
        };

        $studentRows = [];
        $studentCount = 0;
        $dbError = null;
        try {
            $db = Database::getConnection();
            $studentCount = (int)$db->query("SELECT COUNT(*) FROM announcements a WHERE a.audience IN ('all', 'students') {$whereAnn}")->fetchColumn();
            $cmsCount = ContentCatalog::countPortalNotices($filter);
            $totalCount = $studentCount + $cmsCount;

            $clampedPage = Paginator::clampPage($page, $totalCount, $perPage);
            $offset = ($clampedPage - 1) * $perPage;
            $windowLimit = $offset + $perPage;

            // SQL-bounded queries across both DBs: only fetch top ($offset + $perPage) sorted rows per DB
            $stmt = $db->prepare("
                SELECT a.*, u.full_name as author_name
                FROM announcements a
                LEFT JOIN users u ON a.author_id = u.id
                WHERE a.audience IN ('all', 'students') {$whereAnn}
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':lim', $windowLimit, PDO::PARAM_INT);
            $stmt->execute();
            $studentRows = $stmt->fetchAll();

            $cmsRows = ContentCatalog::getPortalNoticesSlice($windowLimit, $filter);
            $mergedWindow = array_merge($cmsRows, $studentRows);
            usort($mergedWindow, static function ($a, $b): int {
                return strtotime((string)($b['created_at'] ?? '')) <=> strtotime((string)($a['created_at'] ?? ''));
            });
            $pageRows = array_slice($mergedWindow, $offset, $perPage);
            $pagination = Paginator::fromSlice($pageRows, $totalCount, $clampedPage, $perPage);
        } catch (\Throwable $e) {
            Logger::error('notices.load_failed', ['student_id' => (int)$student['id'], 'error' => $e->getMessage()]);
            $response->setStatusCode(503);
            $dbError = 'Announcements are temporarily unavailable because the student database could not be reached.';
            $pageRows = [];
            $pagination = ['items' => [], 'total' => 0, 'per_page' => $perPage, 'page' => 1, 'total_pages' => 1, 'has_prev' => false, 'has_next' => false, 'from' => 0, 'to' => 0];
        }

        $catPalettes = [
            'exam'     => ['filter' => 'exam',     'defaultLabel' => 'Examination',    'bg' => '#eaf5ee', 'color' => '#1c4b32'],
            'event'    => ['filter' => 'event',    'defaultLabel' => 'Event & Career', 'bg' => '#f3e8ff', 'color' => '#6b21a8'],
            'system'   => ['filter' => 'system',   'defaultLabel' => 'System',         'bg' => '#fef3c7', 'color' => '#92400e'],
            'academic' => ['filter' => 'academic', 'defaultLabel' => 'Academic',       'bg' => '#e0f2fe', 'color' => '#0369a1'],
        ];

        $notices = [];
        foreach ($pageRows as $n) {
            $rawCat = trim((string)($n['category_override'] ?? $n['category'] ?? ''));
            $cKey = strtolower($rawCat);
            $filterSlug = match ($cKey) {
                'exam', 'examinations', 'examination', 'assessment' => 'exam',
                'event', 'events', 'placement', 'career', 'hackathon' => 'event',
                'system', 'maintenance', 'infrastructure' => 'system',
                default => 'academic',
            };

            $pal = $catPalettes[$filterSlug];
            $category = $pal['filter'];
            $categoryLabel = $rawCat !== '' ? $rawCat : $pal['defaultLabel'];
            if (strcasecmp($categoryLabel, 'exam') === 0) {
                $categoryLabel = 'Examination';
            }
            $badgeBg = $pal['bg'];
            $badgeColor = $pal['color'];
            $isUrgent = array_key_exists('is_urgent_override', $n)
                ? !empty($n['is_urgent_override'])
                : !empty($n['is_urgent']);

            $dateTs = !empty($n['created_at']) ? strtotime($n['created_at']) : time();

            $notices[] = [
                'id' => $n['id'],
                'title' => $n['title'],
                'body' => $n['body'],
                'created_at' => $n['created_at'],
                'formatted_date' => date('M d, Y', $dateTs),
                'month' => strtoupper(date('M', $dateTs)),
                'day' => date('d', $dateTs),
                'author_name' => $n['author_name'] ?? 'Administration',
                'category' => $category,
                'category_label' => $categoryLabel,
                'badge_bg' => $badgeBg,
                'badge_color' => $badgeColor,
                'is_urgent' => $isUrgent,
            ];
        }

        $pagination['items'] = $notices;

        View::render('student.notices', [
            'title'             => 'Notices - Kalavanta Edutech',
            'headerTitle'       => 'Notices',
            'headerSubtitle'    => 'Important campus announcements and academic notices',
            'headerIcon'        => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
            'searchPlaceholder' => 'Search notices...',
            'student'           => $student,
            'notices'           => $pagination['items'],
            'pagination'        => $pagination,
            'filter'            => $filter,
            'contentAvailable'  => ContentCatalog::isAvailable(),
            'dbUnavailableMsg'  => $dbError,
        ], 'student');
    }
}
