<?php

return [
    'name' => getenv('APP_NAME') ?: 'Kalavanta Edutech ERP',
    'env' => getenv('APP_ENV') ?: 'production',
    'debug' => filter_var(getenv('APP_DEBUG') ?: false, FILTER_VALIDATE_BOOLEAN),
    'url' => getenv('APP_URL') ?: 'http://localhost:8000',
    'key' => ($k = getenv('APP_KEY')) !== false && trim($k) !== '' ? trim($k) : null,
    'session_lifetime' => (int)(getenv('SESSION_LIFETIME') ?: 120),
];
