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

$httpHost = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '');
$isLocalDev = (
    empty($httpHost) ||
    str_contains($httpHost, 'localhost') ||
    str_starts_with($httpHost, '127.0.0.1') ||
    str_starts_with($httpHost, '::1')
);
$hasRemoteCreds = !empty($envVal('EDULMS_STUDENT_DB_HOST')) && !empty($envVal('EDULMS_STUDENT_DB_USER'));

$target = strtolower(trim((string)($envVal('DB_TARGET') ?: '')));
if ($target === '' || ($target === 'local' && !$isLocalDev && !empty($httpHost) && $hasRemoteCreds)) {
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

$isLoopbackHost = static function (string $h): bool {
    $norm = strtolower(trim($h));
    return $norm === '' || $norm === 'localhost' || $norm === '127.0.0.1' || $norm === '::1';
};

$localSslEnabled = filter_var($envVal('DB_LOCAL_SSL') ?: 'false', FILTER_VALIDATE_BOOLEAN);

$remoteStudentHost = $envVal('EDULMS_STUDENT_DB_HOST') ?: '';
$remoteContentHost = $envVal('EDULMS_CONTENT_DB_HOST') ?: '';
$remoteSslOverride = $envVal('EDULMS_DB_SSL');
$remoteSslStrict   = $remoteSslOverride !== null && filter_var($remoteSslOverride, FILTER_VALIDATE_BOOLEAN);
$remoteStudentSslEnabled = $remoteSslOverride !== null
    ? filter_var($remoteSslOverride, FILTER_VALIDATE_BOOLEAN)
    : !$isLoopbackHost($remoteStudentHost);
$remoteContentSslEnabled = $remoteSslOverride !== null
    ? filter_var($remoteSslOverride, FILTER_VALIDATE_BOOLEAN)
    : !$isLoopbackHost($remoteContentHost);

$remoteCaStudent = $envVal('EDULMS_STUDENT_DB_SSL_CA') ?: ($envVal('EDULMS_DB_SSL_CA') ?: null);
$remoteCaContent = $envVal('EDULMS_CONTENT_DB_SSL_CA') ?: ($envVal('EDULMS_DB_SSL_CA') ?: null);
$remoteCapath    = $envVal('EDULMS_DB_SSL_CAPATH') ?: null;
$remoteVerifyEnv = $envVal('EDULMS_DB_SSL_VERIFY');
$remoteVerifyStudent = $remoteVerifyEnv !== null
    ? filter_var($remoteVerifyEnv, FILTER_VALIDATE_BOOLEAN)
    : ($remoteCaStudent !== null || $remoteCapath !== null);
$remoteVerifyContent = $remoteVerifyEnv !== null
    ? filter_var($remoteVerifyEnv, FILTER_VALIDATE_BOOLEAN)
    : ($remoteCaContent !== null || $remoteCapath !== null);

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
        'host'      => $remoteStudentHost,
        'port'      => $envVal('EDULMS_STUDENT_DB_PORT') ?: '3306',
        'database'  => $envVal('EDULMS_STUDENT_DB_NAME') ?: '',
        'username'  => $envVal('EDULMS_STUDENT_DB_USER') ?: '',
        'password'  => $envVal('EDULMS_STUDENT_DB_PASS') ?? '',
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'ssl'       => [
            'enabled'            => $remoteStudentSslEnabled,
            'strict'             => $remoteSslStrict,
            'verify_server_cert' => $remoteVerifyStudent,
            'ca'                 => $remoteCaStudent,
            'capath'             => $remoteCapath,
            'cert'               => $envVal('EDULMS_DB_SSL_CERT') ?: null,
            'key'                => $envVal('EDULMS_DB_SSL_KEY') ?: null,
            'cipher'             => $envVal('EDULMS_DB_SSL_CIPHER') ?: 'DEFAULT',
        ],
    ],
    'content' => [
        'driver'    => $envVal('EDULMS_CONTENT_DB_DRIVER') ?: 'mysql',
        'host'      => $remoteContentHost,
        'port'      => $envVal('EDULMS_CONTENT_DB_PORT') ?: '3306',
        'database'  => $envVal('EDULMS_CONTENT_DB_NAME') ?: '',
        'username'  => $envVal('EDULMS_CONTENT_DB_USER') ?: '',
        'password'  => $envVal('EDULMS_CONTENT_DB_PASS') ?? '',
        'charset'   => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'ssl'       => [
            'enabled'            => $remoteContentSslEnabled,
            'strict'             => $remoteSslStrict,
            'verify_server_cert' => $remoteVerifyContent,
            'ca'                 => $remoteCaContent,
            'capath'             => $remoteCapath,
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
