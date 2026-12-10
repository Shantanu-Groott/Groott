<?php
declare(strict_types=1);

// ====================================================
// Kalavanta Edutech Staff ERP - 3-Database Configuration
// Roles: 'staff', 'student', 'content'
// Targets: 'local' (Tests) & 'remote' (Deployment)
// All credentials are read strictly from environment variables (.env).
// ====================================================

$envVal = static function (string $key, ?string $default = null): ?string {
    $val = getenv($key);
    if ($val === false) {
        return $default;
    }
    return $val;
};

$target = strtolower(trim((string)($envVal('DB_TARGET') ?: '')));
if ($target === '') {
    $httpHost = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '');
    $isLocalDev = (
        empty($httpHost) ||
        str_contains($httpHost, 'localhost') ||
        str_starts_with($httpHost, '127.0.0.1') ||
        str_starts_with($httpHost, '::1')
    );
    $target = ($envVal('APP_ENV') === 'production' || (!$isLocalDev && !empty($httpHost)))
        ? 'remote'
        : 'local';
}
if (!in_array($target, ['local', 'remote'], true)) {
    $target = 'local';
}

$localPass = $envVal('DB_LOCAL_PASS');
if ($localPass === null) {
    $localPass = $envVal('DB_PASSWORD', '');
}

$localHost   = $envVal('DB_LOCAL_HOST') ?: ($envVal('DB_HOST') ?: '127.0.0.1');
$localPort   = $envVal('DB_LOCAL_PORT') ?: ($envVal('DB_PORT') ?: '3306');
$localDriver = $envVal('DB_LOCAL_DRIVER') ?: ($envVal('DB_CONNECTION') ?: 'mysql');
$localUser   = $envVal('DB_LOCAL_USER') ?: ($envVal('DB_USERNAME') ?: '');

$localConnections = [
    'staff' => [
        'driver'    => $localDriver,
        'host'      => $localHost,
        'port'      => $localPort,
        'database'  => $envVal('DB_LOCAL_STAFF_NAME') ?: '',
        'username'  => $localUser,
        'password'  => $localPass,
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
    'student' => [
        'driver'    => $localDriver,
        'host'      => $localHost,
        'port'      => $localPort,
        'database'  => $envVal('DB_LOCAL_STUDENT_NAME') ?: '',
        'username'  => $localUser,
        'password'  => $localPass,
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
    'content' => [
        'driver'    => $localDriver,
        'host'      => $localHost,
        'port'      => $localPort,
        'database'  => $envVal('DB_LOCAL_CONTENT_NAME') ?: '',
        'username'  => $localUser,
        'password'  => $localPass,
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
];

$remoteConnections = [
    'staff' => [
        'driver'    => $envVal('EDULMS_STAFF_DB_DRIVER') ?: 'mysql',
        'host'      => $envVal('EDULMS_STAFF_DB_HOST') ?: '',
        'port'      => $envVal('EDULMS_STAFF_DB_PORT') ?: '3306',
        'database'  => $envVal('EDULMS_STAFF_DB_NAME') ?: '',
        'username'  => $envVal('EDULMS_STAFF_DB_USER') ?: '',
        'password'  => $envVal('EDULMS_STAFF_DB_PASS') ?? '',
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
    'student' => [
        'driver'    => $envVal('EDULMS_STUDENT_DB_DRIVER') ?: 'mysql',
        'host'      => $envVal('EDULMS_STUDENT_DB_HOST') ?: '',
        'port'      => $envVal('EDULMS_STUDENT_DB_PORT') ?: '3306',
        'database'  => $envVal('EDULMS_STUDENT_DB_NAME') ?: '',
        'username'  => $envVal('EDULMS_STUDENT_DB_USER') ?: '',
        'password'  => $envVal('EDULMS_STUDENT_DB_PASS') ?? '',
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
    'content' => [
        'driver'    => $envVal('EDULMS_CONTENT_DB_DRIVER') ?: 'mysql',
        'host'      => $envVal('EDULMS_CONTENT_DB_HOST') ?: '',
        'port'      => $envVal('EDULMS_CONTENT_DB_PORT') ?: '3306',
        'database'  => $envVal('EDULMS_CONTENT_DB_NAME') ?: '',
        'username'  => $envVal('EDULMS_CONTENT_DB_USER') ?: '',
        'password'  => $envVal('EDULMS_CONTENT_DB_PASS') ?? '',
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
];

$activeRoles = $target === 'local' ? $localConnections : $remoteConnections;

return [
    'target'  => $target,
    'roles'   => $activeRoles,
    'targets' => [
        'local'  => $localConnections,
        'remote' => $remoteConnections,
    ],
    'options' => [
        \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        \PDO::ATTR_EMULATE_PREPARES   => false,
    ],
];
