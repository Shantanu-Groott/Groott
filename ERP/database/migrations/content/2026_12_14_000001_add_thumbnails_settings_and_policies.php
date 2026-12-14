<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $db): void {
    MigrationHelper::addColumnIfMissing(
        $db,
        'curricula',
        'thumbnail_url',
        'VARCHAR(255) NULL AFTER `description`'
    );

    $thumbs = [
        'CYB-401' => '/assets/img/course-network.png',
        'DSC-402' => '/assets/img/course-hacking.png',
        'OPS-403' => '/assets/img/course-crypto.png',
        'FLT-404' => '/assets/img/course-incident.png',
    ];
    $upThumb = $db->prepare(
        "UPDATE `curricula` SET `thumbnail_url` = :thumb WHERE UPPER(`code`) = :code AND (`thumbnail_url` IS NULL OR `thumbnail_url` = '')"
    );
    foreach ($thumbs as $code => $path) {
        $upThumb->execute(['thumb' => $path, 'code' => $code]);
    }

    $gradingScheme = json_encode([
        'grades' => [
            ['min' => 90, 'grade' => 'A+', 'status' => 'Excellent',    'bucket' => '90_100'],
            ['min' => 85, 'grade' => 'A',  'status' => 'Good',         'bucket' => '80_90'],
            ['min' => 80, 'grade' => 'A-', 'status' => 'Good',         'bucket' => '80_90'],
            ['min' => 75, 'grade' => 'B+', 'status' => 'Passed',       'bucket' => '70_80'],
            ['min' => 70, 'grade' => 'B',  'status' => 'Passed',       'bucket' => '70_80'],
            ['min' => 0,  'grade' => 'C',  'status' => 'Needs Review', 'bucket' => 'under_70'],
        ],
        'buckets' => [
            ['key' => '90_100',   'label' => '90% – 100%', 'color' => '#2d6a4f'],
            ['key' => '80_90',    'label' => '80% – 90%',  'color' => '#52b788'],
            ['key' => '70_80',    'label' => '70% – 80%',  'color' => '#f59e0b'],
            ['key' => 'under_70', 'label' => '< 70%',      'color' => '#dc2626'],
        ],
    ], JSON_UNESCAPED_UNICODE);

    $achievementPolicies = json_encode([
        'consistent_scholar' => [
            'enabled'            => true,
            'min_attendance_pct' => 75,
            'title'              => 'Consistent Scholar',
            'category'           => 'Attendance',
            'icon'               => 'shield',
            'badge_color'        => '#1c4b32',
            'badge_bg'           => '#d7e8db',
            'status'             => 'Verified Record',
        ],
        'honor_roll' => [
            'enabled'     => true,
            'min_avg_pct' => 85,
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
            'min_score_pct' => 90,
            'icon'          => 'target',
            'badge_color'   => '#1b4332',
            'badge_bg'      => '#d8f3dc',
            'status'        => 'Verified Score',
        ],
    ], JSON_UNESCAPED_UNICODE);

    $insSetting = $db->prepare('INSERT IGNORE INTO `portal_settings` (`setting_key`, `setting_value`) VALUES (:k, :v)');
    $insSetting->execute(['k' => 'grading_scheme', 'v' => $gradingScheme]);
    $insSetting->execute(['k' => 'achievement_policies', 'v' => $achievementPolicies]);
};
