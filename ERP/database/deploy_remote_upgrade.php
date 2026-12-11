#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * One-Shot Remote Deployment Database Upgrade Utility
 *
 * Safely upgrades both `content` (`groott_o1_content`) and `student` (`groott_o1_student`)
 * databases on the remote target:
 *   1. Checks connectivity for both remote DBs
 *   2. Applies all versioned dual-DB migrations (Content 1..4 then Student 1..4)
 *      - Creates missing tables (`online_exams`, `online_exam_questions`, `certificates`, `online_exam_attempts`)
 *      - Drops deprecated duplicate student tables (`job_openings`, `student_projects`, `student_attendance`)
 *      - Converts all `latin1_swedish_ci` and `utf8mb4_general_ci` tables to `utf8mb4_unicode_ci`
 *      - Enforces FKs, adds `external_uid`/`content_uid`/snapshot columns & indexes, and backfills existing rows
 *   3. Clears stale ContentCatalog cache
 *   4. Optionally runs `seed_full_portal.php` when `--seed` is supplied
 *   5. Prints post-upgrade `switch_db.php health remote` report
 *
 * Usage:
 *   php database/deploy_remote_upgrade.php [--seed] [--target=remote]
 */

$root = dirname(__DIR__);
$target = 'remote';
$withSeed = false;

foreach ($argv ?? [] as $arg) {
    if ($arg === '--seed') {
        $withSeed = true;
    } elseif (str_starts_with($arg, '--target=')) {
        $target = strtolower(trim(substr($arg, 9)));
    }
}

$php = PHP_BINARY;

$runStep = static function (string $label, string $cmd): int {
    echo "\n>>> {$label}\n";
    passthru($cmd, $exitCode);
    return (int)$exitCode;
};

echo "============================================================\n";
echo "Kalavanta Remote Database Upgrade (target: {$target})\n";
echo "============================================================\n";

$migCmd = escapeshellarg($php) . ' ' . escapeshellarg($root . '/database/migrate.php')
    . ' --role=all --target=' . escapeshellarg($target);
$code = $runStep('Applying Dual-DB Migrations (Content -> Student)', $migCmd);
if ($code !== 0) {
    fwrite(STDERR, "\n[ABORT] Migrations failed (exit {$code}). Check .env remote credentials and connectivity.\n");
    exit($code);
}

if ($withSeed) {
    putenv('DB_TARGET=' . $target);
    $_ENV['DB_TARGET'] = $target;
    $_SERVER['DB_TARGET'] = $target;

    $seedCmd = escapeshellarg($php) . ' ' . escapeshellarg($root . '/database/seed_full_portal.php');
    $code = $runStep('Running Portal Seeder (`seed_full_portal.php`)', $seedCmd);
    if ($code !== 0) {
        fwrite(STDERR, "\n[ABORT] Seeder failed (exit {$code}).\n");
        exit($code);
    }
}

// Clear catalog file cache cleanly
require_once $root . '/app/Core/Env.php';
\App\Core\Env::load($root . '/.env');
require_once $root . '/app/Core/Db.php';
require_once $root . '/app/Core/Database.php';
require_once $root . '/app/Services/Logger.php';
require_once $root . '/app/Models/ContentCatalog.php';
\App\Models\ContentCatalog::clearCache();
echo "\n[OK] Cleared ContentCatalog cache.\n";

$healthCmd = escapeshellarg($php) . ' ' . escapeshellarg($root . '/database/switch_db.php')
    . ' health ' . escapeshellarg($target);
$code = $runStep("Verifying Post-Upgrade DB Health ({$target})", $healthCmd);

exit($code);
