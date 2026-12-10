<?php
declare(strict_types=1);

return [
    'name'             => getenv('APP_NAME') ?: 'Kalavanta Edutech ERP',
    'env'              => getenv('APP_ENV') ?: 'local',
    'debug'            => filter_var(getenv('APP_DEBUG') ?: false, FILTER_VALIDATE_BOOLEAN),
    'url'              => getenv('APP_URL') ?: 'http://localhost:8000',
    'key'              => getenv('APP_KEY') ?: '',
    'timezone'         => getenv('APP_TIMEZONE') ?: 'Asia/Kolkata',
    'session_lifetime' => (int)(getenv('SESSION_LIFETIME') ?: 120),
    'max_attempts'     => max(1, (int)(getenv('AUTH_MAX_ATTEMPTS') ?: 5)),
    'lockout_minutes'  => max(1, (int)(getenv('AUTH_LOCKOUT_MINUTES') ?: 15)),
];
