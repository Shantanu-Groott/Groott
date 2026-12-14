<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\ContentCatalog;

/**
 * Resolves configurable institutional grading schemes and achievement badge policies
 * from `groott_o1_content.portal_settings` (with safe defaults if not customized).
 */
final class PortalPolicyService
{
    public static function defaultGradingScheme(): array
    {
        return [
            'grades' => [
                ['min' => 90.0, 'grade' => 'A+', 'status' => 'Excellent',    'bucket' => '90_100'],
                ['min' => 85.0, 'grade' => 'A',  'status' => 'Good',         'bucket' => '80_90'],
                ['min' => 80.0, 'grade' => 'A-', 'status' => 'Good',         'bucket' => '80_90'],
                ['min' => 75.0, 'grade' => 'B+', 'status' => 'Passed',       'bucket' => '70_80'],
                ['min' => 70.0, 'grade' => 'B',  'status' => 'Passed',       'bucket' => '70_80'],
                ['min' => 0.0,  'grade' => 'C',  'status' => 'Needs Review', 'bucket' => 'under_70'],
            ],
            'buckets' => [
                ['key' => '90_100',   'label' => '90% – 100%', 'color' => '#2d6a4f'],
                ['key' => '80_90',    'label' => '80% – 90%',  'color' => '#52b788'],
                ['key' => '70_80',    'label' => '70% – 80%',  'color' => '#f59e0b'],
                ['key' => 'under_70', 'label' => '< 70%',      'color' => '#dc2626'],
            ],
        ];
    }

    public static function getGradingScheme(): array
    {
        $defaults = self::defaultGradingScheme();
        $settings = ContentCatalog::getSettings();
        $raw = $settings['grading_scheme'] ?? '';
        if (!is_string($raw) || trim($raw) === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['grades']) || !is_array($decoded['grades'])) {
            return $defaults;
        }

        $grades = [];
        foreach ($decoded['grades'] as $band) {
            if (!is_array($band) || !isset($band['min'], $band['grade'])) {
                continue;
            }
            $grades[] = [
                'min'    => (float)$band['min'],
                'grade'  => trim((string)$band['grade']),
                'status' => trim((string)($band['status'] ?? 'Evaluated')),
                'bucket' => trim((string)($band['bucket'] ?? 'under_70')),
            ];
        }
        if ($grades === []) {
            return $defaults;
        }
        usort($grades, static fn (array $a, array $b): int => $b['min'] <=> $a['min']);

        $buckets = [];
        if (!empty($decoded['buckets']) && is_array($decoded['buckets'])) {
            foreach ($decoded['buckets'] as $b) {
                if (is_array($b) && !empty($b['key']) && !empty($b['label'])) {
                    $buckets[] = [
                        'key'   => (string)$b['key'],
                        'label' => (string)$b['label'],
                        'color' => (string)($b['color'] ?? '#2d6a4f'),
                    ];
                }
            }
        }
        if ($buckets === []) {
            $buckets = $defaults['buckets'];
        }

        return ['grades' => $grades, 'buckets' => $buckets];
    }

    public static function evaluateScore(float $pct, ?array $scheme = null): array
    {
        $scheme ??= self::getGradingScheme();
        foreach ($scheme['grades'] as $band) {
            if ($pct >= (float)$band['min']) {
                return [
                    'grade'  => $band['grade'],
                    'status' => $band['status'],
                    'bucket' => $band['bucket'],
                ];
            }
        }
        $last = end($scheme['grades']);
        return [
            'grade'  => $last['grade'] ?? 'C',
            'status' => $last['status'] ?? 'Needs Review',
            'bucket' => $last['bucket'] ?? 'under_70',
        ];
    }

    public static function defaultAchievementPolicies(): array
    {
        return [
            'consistent_scholar' => [
                'enabled'            => true,
                'min_attendance_pct' => 75.0,
                'title'              => 'Consistent Scholar',
                'category'           => 'Attendance',
                'icon'               => 'shield',
                'badge_color'        => '#1c4b32',
                'badge_bg'           => '#d7e8db',
                'status'             => 'Verified Record',
            ],
            'honor_roll' => [
                'enabled'     => true,
                'min_avg_pct' => 85.0,
                'title'       => "Dean's Honor Roll",
                'category'    => 'Academic Excellence',
                'icon'        => 'trophy',
                'badge_color' => '#744210',
                'badge_bg'    => '#fef3c7',
                'status'      => 'Academic Award',
            ],
            'track_specialist' => [
                'enabled'              => true,
                'min_enrolled_courses' => 1,
                'title'                => 'Track Specialist',
                'icon'                 => 'key',
                'badge_color'          => '#2d6a4f',
                'badge_bg'             => '#e2ece4',
                'status'               => 'Active Enrollment',
            ],
            'subject_distinction' => [
                'enabled'       => true,
                'min_score_pct' => 90.0,
                'icon'          => 'target',
                'badge_color'   => '#1b4332',
                'badge_bg'      => '#d8f3dc',
                'status'        => 'Verified Score',
            ],
        ];
    }

    public static function getAchievementPolicies(): array
    {
        $defaults = self::defaultAchievementPolicies();
        $settings = ContentCatalog::getSettings();
        $raw = $settings['achievement_policies'] ?? '';
        if (!is_string($raw) || trim($raw) === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        foreach ($defaults as $k => $def) {
            if (isset($decoded[$k]) && is_array($decoded[$k])) {
                $defaults[$k] = array_merge($def, $decoded[$k]);
            }
        }
        return $defaults;
    }
}
