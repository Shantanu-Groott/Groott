<?php
declare(strict_types=1);

// ====================================================
// Kalavanta Edutech Student ERP - 2-Database Configuration
// Roles: 'student', 'content' (Strict isolation, zero Staff DB access)
// Targets: 'local' (Dev/Tests) & 'remote' (Production)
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

$localSslEnabled = filter_var($envVal('DB_LOCAL_SSL') ?: 'false', FILTER_VALIDATE_BOOLEAN);
$remoteSslEnabled = filter_var($envVal('EDULMS_DB_SSL') ?? 'true', FILTER_VALIDATE_BOOLEAN);
$remoteSslVerify  = filter_var($envVal('EDULMS_DB_SSL_VERIFY') ?? 'true', FILTER_VALIDATE_BOOLEAN);

$localConnections = [
    'student' => [
        'driver'    => $localDriver,
        'host'      => $localHost,
        'port'      => $localPort,
        'database'  => $envVal('DB_LOCAL_STUDENT_NAME') ?: ($envVal('DB_LOCAL_NAME') ?: ''),
        'username'  => $localUser,
        'password'  => $localPass,
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'ssl'       => [
            'enabled' => $localSslEnabled,
        ],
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
        'ssl'       => [
            'enabled' => $localSslEnabled,
        ],
    ],
];

$remoteConnections = [
    'student' => [
        'driver'    => $envVal('EDULMS_STUDENT_DB_DRIVER') ?: 'mysql',
        'host'      => $envVal('EDULMS_STUDENT_DB_HOST') ?: '',
        'port'      => $envVal('EDULMS_STUDENT_DB_PORT') ?: '3306',
        'database'  => $envVal('EDULMS_STUDENT_DB_NAME') ?: '',
        'username'  => $envVal('EDULMS_STUDENT_DB_USER') ?: '',
        'password'  => $envVal('EDULMS_STUDENT_DB_PASS') ?? '',
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'ssl'       => [
            'enabled'            => $remoteSslEnabled,
            'verify_server_cert' => $remoteSslVerify,
            'ca'                 => $envVal('EDULMS_STUDENT_DB_SSL_CA') ?: ($envVal('EDULMS_DB_SSL_CA') ?: null),
            'capath'             => $envVal('EDULMS_DB_SSL_CAPATH') ?: null,
            'cert'               => $envVal('EDULMS_DB_SSL_CERT') ?: null,
            'key'                => $envVal('EDULMS_DB_SSL_KEY') ?: null,
            'cipher'             => $envVal('EDULMS_DB_SSL_CIPHER') ?: 'DEFAULT',
        ],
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
        'ssl'       => [
            'enabled'            => $remoteSslEnabled,
            'verify_server_cert' => $remoteSslVerify,
            'ca'                 => $envVal('EDULMS_CONTENT_DB_SSL_CA') ?: ($envVal('EDULMS_DB_SSL_CA') ?: null),
            'capath'             => $envVal('EDULMS_DB_SSL_CAPATH') ?: null,
            'cert'               => $envVal('EDULMS_DB_SSL_CERT') ?: null,
            'key'                => $envVal('EDULMS_DB_SSL_KEY') ?: null,
            'cipher'             => $envVal('EDULMS_DB_SSL_CIPHER') ?: 'DEFAULT',
        ],
    ],
];

$activeRoles = $target === 'local' ? $localConnections : $remoteConnections;

return [
    'target'    => $target,
    'roles'     => $activeRoles,
    'targets'   => [
        'local'  => $localConnections,
        'remote' => $remoteConnections,
    ],
    // Backwards-compatibility keys for any legacy CLI script
    'driver'    => $activeRoles['student']['driver'],
    'host'      => $activeRoles['student']['host'],
    'port'      => $activeRoles['student']['port'],
    'database'  => $activeRoles['student']['database'],
    'username'  => $activeRoles['student']['username'],
    'password'  => $activeRoles['student']['password'],
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'options'   => [
        \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        \PDO::ATTR_EMULATE_PREPARES   => false,
        \PDO::ATTR_TIMEOUT            => max(2, (int)(getenv('DB_CONNECT_TIMEOUT') ?: 5)),
        \PDO::ATTR_PERSISTENT         => filter_var(getenv('DB_PERSISTENT') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    ],
];
