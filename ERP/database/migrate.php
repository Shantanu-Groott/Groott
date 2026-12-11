<?php
declare(strict_types=1);

/**
 * Dual-Database Version-Controlled Migration Runner
 *
 * Usage:
 *   php database/migrate.php [--role=all|student|content] [--target=local|remote] [--status]
 *
 * Maintains `schema_migrations` independently in each database (`student` & `content`).
 * Supports `.sql` files (multi-statement DDL/DML) and `.php` migration files returning callable(\PDO): void.
 */

define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/app/Core/Env.php';
\App\Core\Env::load(ROOT_PATH . '/.env');
require_once ROOT_PATH . '/app/Core/Db.php';
require_once ROOT_PATH . '/database/MigrationHelper.php';

use App\Core\Db;

$roleArg   = 'all';
$targetArg = null;
$statusOnly = false;

foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--role=')) {
        $roleArg = strtolower(trim(substr($arg, 7)));
    } elseif (str_starts_with($arg, '--target=')) {
        $targetArg = strtolower(trim(substr($arg, 9)));
    } elseif ($arg === '--status') {
        $statusOnly = true;
    }
}

$roles = match ($roleArg) {
    'student' => ['student'],
    'content' => ['content'],
    'all'     => ['content', 'student'],
    default   => (function () use ($roleArg) {
        fwrite(STDERR, "Invalid --role={$roleArg}. Expected: all|student|content\n");
        exit(1);
    })(),
};

$config = require ROOT_PATH . '/config/database.php';
$activeTarget = $targetArg ?: ($config['target'] ?? 'local');
if (!isset($config['targets'][$activeTarget])) {
    fwrite(STDERR, "Invalid target '{$activeTarget}'. Expected local or remote.\n");
    exit(1);
}

echo "============================================================\n";
echo "Kalavanta Dual-DB Migration Runner (target: {$activeTarget})\n";
echo "============================================================\n";

$exitCode = 0;

foreach ($roles as $role) {
    $roleCfg = $config['targets'][$activeTarget][$role] ?? null;
    $dbName  = $roleCfg['database'] ?? 'unknown';
    echo "\n[{$role}] Database: {$dbName}\n";

    try {
        $pdo = Db::connection($role, $activeTarget);
    } catch (\Throwable $e) {
        fwrite(STDERR, "  [ERROR] Connection failed: " . $e->getMessage() . "\n");
        $exitCode = 1;
        continue;
    }

    ensureMigrationsTable($pdo);

    $appliedStmt = $pdo->query("SELECT migration, batch, checksum, applied_at FROM schema_migrations ORDER BY id ASC");
    $appliedMap  = [];
    $maxBatch    = 0;
    foreach ($appliedStmt->fetchAll() as $row) {
        $appliedMap[$row['migration']] = $row;
        $maxBatch = max($maxBatch, (int)$row['batch']);
    }

    $dir = ROOT_PATH . '/database/migrations/' . $role;
    if (!is_dir($dir)) {
        echo "  No migrations directory found at {$dir}\n";
        continue;
    }

    $files = glob($dir . '/*.{sql,php}', GLOB_BRACE) ?: [];
    sort($files, SORT_STRING);

    if ($statusOnly) {
        foreach ($files as $file) {
            $name = basename($file);
            $hash = hash_file('sha256', $file);
            if (isset($appliedMap[$name])) {
                $drift = ($appliedMap[$name]['checksum'] !== $hash) ? ' [CHECKSUM CHANGED]' : '';
                echo "  [APPLIED] batch={$appliedMap[$name]['batch']} {$name}{$drift}\n";
            } else {
                echo "  [PENDING] {$name}\n";
            }
        }
        continue;
    }

    $nextBatch = $maxBatch + 1;
    $ranCount  = 0;

    foreach ($files as $file) {
        $name = basename($file);
        $hash = hash_file('sha256', $file);

        if (isset($appliedMap[$name])) {
            echo "  [SKIP]    {$name} (already applied)\n";
            continue;
        }

        echo "  [APPLY]   {$name} ... ";
        $start = microtime(true);

        try {
            if (str_ends_with($file, '.sql')) {
                runSqlMigration($pdo, $file);
            } else {
                $fn = require $file;
                if (!is_callable($fn)) {
                    throw new \RuntimeException("PHP migration {$name} must return a callable(PDO)");
                }
                $fn($pdo, $activeTarget);
            }

            $ins = $pdo->prepare("
                INSERT INTO schema_migrations (migration, batch, checksum)
                VALUES (:migration, :batch, :checksum)
            ");
            $ins->execute([
                'migration' => $name,
                'batch'     => $nextBatch,
                'checksum'  => $hash,
            ]);

            $ms = (int)round((microtime(true) - $start) * 1000);
            echo "OK ({$ms} ms)\n";
            $ranCount++;
        } catch (\Throwable $e) {
            echo "FAILED\n";
            fwrite(STDERR, "  [FATAL] Migration {$name} failed: " . $e->getMessage() . "\n");
            $exitCode = 1;
            break;
        }
    }

    echo "  Summary [{$role}]: {$ranCount} applied, " . (count($files) - $ranCount) . " skipped/remaining.\n";
}

exit($exitCode);

function ensureMigrationsTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `schema_migrations` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `migration` VARCHAR(191) NOT NULL UNIQUE,
          `batch` INT UNSIGNED NOT NULL,
          `checksum` CHAR(64) NOT NULL,
          `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function runSqlMigration(PDO $pdo, string $filePath): void
{
    $sql = file_get_contents($filePath);
    if ($sql === false) {
        throw new \RuntimeException("Unable to read {$filePath}");
    }

    // Strip `-- ...` line comments cleanly before splitting statements
    $lines = preg_split("/\r\n|\n|\r/", $sql) ?: [];
    $cleaned = [];
    foreach ($lines as $line) {
        $trimmed = ltrim($line);
        if (str_starts_with($trimmed, '--') || $trimmed === '') {
            continue;
        }
        $cleaned[] = $line;
    }

    $statements = splitSqlStatements(implode("\n", $cleaned));
    foreach ($statements as $stmt) {
        if (trim($stmt) !== '') {
            $pdo->exec($stmt);
        }
    }
}

/**
 * Split SQL script on `;` outside quoted string literals.
 * @return string[]
 */
function splitSqlStatements(string $sql): array
{
    $stmts = [];
    $buf   = '';
    $len   = strlen($sql);
    $quote = null;

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];

        if ($quote !== null) {
            $buf .= $ch;
            if ($ch === '\\' && $i + 1 < $len) {
                $buf .= $sql[++$i];
                continue;
            }
            if ($ch === $quote) {
                // Handle escaped '' inside single quotes
                if ($i + 1 < $len && $sql[$i + 1] === $quote) {
                    $buf .= $sql[++$i];
                } else {
                    $quote = null;
                }
            }
            continue;
        }

        if ($ch === "'" || $ch === '"' || $ch === '`') {
            $quote = $ch;
            $buf .= $ch;
            continue;
        }

        if ($ch === ';') {
            $trimmed = trim($buf);
            if ($trimmed !== '') {
                $stmts[] = $trimmed;
            }
            $buf = '';
            continue;
        }

        $buf .= $ch;
    }

    $trimmed = trim($buf);
    if ($trimmed !== '') {
        $stmts[] = $trimmed;
    }
    return $stmts;
}
