<?php

namespace App\Controllers\Student;

use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\ContentCatalog;
use App\Models\Student;
use App\Core\Database;

class NoticeController
{
    public function index(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }

        $db = Database::getConnection();
        
        // Fetch announcements from student DB and merge portal_notices from content DB
        $stmt = $db->query("
            SELECT a.*, u.full_name as author_name
            FROM announcements a
            LEFT JOIN users u ON a.author_id = u.id
            WHERE a.audience IN ('all', 'students')
            ORDER BY a.created_at DESC
        ");
        $rawNotices = array_merge(ContentCatalog::getPortalNotices(), $stmt->fetchAll());
        usort($rawNotices, function ($a, $b) {
            return strtotime((string)($b['created_at'] ?? '')) <=> strtotime((string)($a['created_at'] ?? ''));
        });

        $catPalettes = [
            'exam'     => ['filter' => 'exam',     'defaultLabel' => 'Examination',    'bg' => '#eaf5ee', 'color' => '#1c4b32'],
            'event'    => ['filter' => 'event',    'defaultLabel' => 'Event & Career', 'bg' => '#f3e8ff', 'color' => '#6b21a8'],
            'system'   => ['filter' => 'system',   'defaultLabel' => 'System',         'bg' => '#fef3c7', 'color' => '#92400e'],
            'academic' => ['filter' => 'academic', 'defaultLabel' => 'Academic',       'bg' => '#e0f2fe', 'color' => '#0369a1'],
        ];

        $notices = [];
        foreach ($rawNotices as $n) {
            // Use explicit CMS/DB category & urgency fields — never infer from title words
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

        $pagination = Paginator::paginate($notices, max(1, (int)$request->input('page', 1)), 12);

        View::render('student.notices', [
            'title' => 'Notices - Kalavanta Edutech',
            'headerTitle' => 'Notices',
            'headerSubtitle' => 'Important campus announcements and academic notices',
            'headerIcon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
            'searchPlaceholder' => 'Search notices...',
            'student' => $student,
            'notices' => $pagination['items'],
            'pagination' => $pagination,
            'contentAvailable' => ContentCatalog::isAvailable(),
        ], 'student');
    }
}
