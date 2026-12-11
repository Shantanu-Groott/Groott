<?php
declare(strict_types=1);

/**
 * Dual-Database Target Switcher & Health Check CLI Utility
 * Supports the 2-DB architecture (student + content) in config/database.php.
 *
 * Usage:
 *   php database/switch_db.php status
 *   php database/switch_db.php health
 *   php database/switch_db.php local
 *   php database/switch_db.php remote
 */

define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/app/Core/Env.php';
\App\Core\Env::load(ROOT_PATH . '/.env');
require_once ROOT_PATH . '/app/Core/Db.php';

$command = strtolower(trim($argv[1] ?? 'status'));
$envPath = ROOT_PATH . '/.env';

if ($command === 'status') {
    $config = require ROOT_PATH . '/config/database.php';
    $activeTarget = $config['target'] ?? 'local';

    echo "==================================================\n";
    echo "Kalavanta 2-DB Status (active target: {$activeTarget})\n";
    echo "==================================================\n";

    foreach (['student', 'content'] as $role) {
        $c = $config['roles'][$role] ?? [];
        echo "  [{$role}]\n";
        echo "    Host     : " . ($c['host'] ?? '') . ':' . ($c['port'] ?? 3306) . "\n";
        echo "    Database : " . ($c['database'] ?? '') . "\n";
        echo "    Username : " . ($c['username'] ?? '') . "\n";
        echo "    Charset  : " . ($c['charset'] ?? 'utf8mb4') . "\n";
    }
    echo "--------------------------------------------------\n";
    exit(0);
}

if ($command === 'health') {
    $config = require ROOT_PATH . '/config/database.php';
    $activeTarget = $config['target'] ?? 'local';
    $targetToCheck = isset($argv[2]) && isset($config['targets'][strtolower($argv[2])])
        ? strtolower($argv[2])
        : $activeTarget;

    echo "==================================================\n";
    echo "Kalavanta 2-DB Health Check (target: {$targetToCheck})\n";
    echo "==================================================\n";

    $overallOk = true;
    foreach (['student', 'content'] as $role) {
        $cfg = $config['targets'][$targetToCheck][$role] ?? [];
        $t0 = microtime(true);
        try {
            $pdo = \App\Core\Db::connection($role, $targetToCheck);
            $latencyMs = round((microtime(true) - $t0) * 1000, 1);

            $ver = (string)$pdo->query("SELECT VERSION()")->fetchColumn();
            $tz  = (string)$pdo->query("SELECT @@session.time_zone")->fetchColumn();
            $sslRow = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(\PDO::FETCH_NUM);
            $sslCipher = !empty($sslRow[1]) ? (string)$sslRow[1] : 'none';
            $sslCfgEnabled = !empty($cfg['ssl']['enabled']) ? 'required' : 'disabled';
            $tblCount = (int)$pdo->query("
                SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
            ")->fetchColumn();

            $nonUnicode = (int)$pdo->query("
                SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
                  AND TABLE_COLLATION != 'utf8mb4_unicode_ci'
            ")->fetchColumn();

            $migCount = 0;
            $hasMigTable = (int)$pdo->query("
                SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations'
            ")->fetchColumn() > 0;
            if ($hasMigTable) {
                $migCount = (int)$pdo->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn();
            }

            echo "[OK]   [{$role}] db=" . ($cfg['database'] ?? '') . " host=" . ($cfg['host'] ?? '')
                . " latency={$latencyMs}ms mysql={$ver} tz={$tz} tls_cfg={$sslCfgEnabled} ssl_cipher={$sslCipher}"
                . " tables={$tblCount} migrations={$migCount} non_unicode_tables={$nonUnicode}\n";

            if ($nonUnicode > 0 || !$hasMigTable) {
                echo "       [WARN] Run `php database/migrate.php --role={$role} --target={$targetToCheck}`\n";
            }
        } catch (\Throwable $e) {
            $overallOk = false;
            echo "[FAIL] [{$role}] db=" . ($cfg['database'] ?? '') . " host=" . ($cfg['host'] ?? '')
                . " error: " . $e->getMessage() . "\n";
        }
    }

    exit($overallOk ? 0 : 1);
}

if (!in_array($command, ['local', 'remote'], true)) {
    echo "Usage: php database/switch_db.php [status|health [local|remote]|local|remote]\n";
    exit(1);
}

if (!file_exists($envPath)) {
    fwrite(STDERR, "ERROR: .env file not found at {$envPath}\n");
    exit(1);
}

// Verify connectivity for BOTH student and content on the requested target before switching
$config = require ROOT_PATH . '/config/database.php';
echo "Verifying connectivity to '{$command}' 2-DB target before updating .env...\n";

foreach (['student', 'content'] as $role) {
    $targetCfg = $config['targets'][$command][$role] ?? null;
    if (!$targetCfg || empty($targetCfg['database']) || empty($targetCfg['username'])) {
        fwrite(STDERR, "ERROR: Missing {$command}.{$role} credentials in .env\n");
        exit(1);
    }

    try {
        \App\Core\Db::connection($role, $command);
        echo "  [OK] {$role} ({$targetCfg['database']} @ {$targetCfg['host']})\n";
    } catch (\Throwable $e) {
        fwrite(STDERR, "  [FAIL] Cannot connect to {$command}.{$role}: " . $e->getMessage() . "\n");
        fwrite(STDERR, "Aborting .env update to prevent broken configuration.\n");
        exit(1);
    }
}

$envContent = file_get_contents($envPath);
if ($envContent === false) {
    fwrite(STDERR, "ERROR: Failed to read .env\n");
    exit(1);
}

if (preg_match('/^DB_TARGET=.*$/m', $envContent)) {
    $envContent = (string)preg_replace('/^DB_TARGET=.*$/m', "DB_TARGET={$command}", $envContent);
} else {
    $envContent = rtrim($envContent) . "\nDB_TARGET={$command}\n";
}

if (file_put_contents($envPath, $envContent) === false) {
    fwrite(STDERR, "ERROR: Failed to write .env\n");
    exit(1);
}

echo "[SUCCESS] Switched active 2-DB target to: {$command}\n";
exit(0);
