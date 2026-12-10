<?php
declare(strict_types=1);

return [
    'cookie_name'      => 'edulms_staff_session',
    'idle_minutes'     => (int)(getenv('SESSION_IDLE_MINUTES') ?: 30),
    'lifetime_minutes' => (int)(getenv('SESSION_LIFETIME') ?: 120),
    'login_max_attempts' => max(1, (int)(getenv('AUTH_MAX_ATTEMPTS') ?: 5)),
    'login_lock_minutes' => max(1, (int)(getenv('AUTH_LOCKOUT_MINUTES') ?: 15)),
    'password_reset_minutes' => 30,
    'invite_hours'     => 48,
];
