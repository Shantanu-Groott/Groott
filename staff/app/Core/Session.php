<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    private static ?DbSessionHandler $handler = null;
    private static bool $started = false;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        $authCfg = require dirname(__DIR__, 2) . '/config/auth.php';
        $idleSeconds = max(300, (int)($authCfg['idle_minutes'] ?? 30) * 60);
        $absSeconds = max(600, (int)($authCfg['lifetime_minutes'] ?? 120) * 60);

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_trans_sid', '0');

            self::$handler = new DbSessionHandler();
            session_set_save_handler(self::$handler, true);

            session_name((string)($authCfg['cookie_name'] ?? 'edulms_staff_session'));
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_start();
        } elseif (!isset($_SESSION)) {
            $_SESSION = [];
        }

        self::$started = true;
        self::enforceLifetime($idleSeconds, $absSeconds);
    }

    private static function enforceLifetime(int $idleSeconds, int $absSeconds): void
    {
        $now = time();
        $uaHash = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));

        if (isset($_SESSION['_created'])) {
            $expired = (($now - (int)$_SESSION['_created']) > $absSeconds)
                || (($now - (int)($_SESSION['_seen'] ?? $now)) > $idleSeconds)
                || !hash_equals((string)($_SESSION['_ua'] ?? ''), $uaHash);

            if ($expired) {
                self::invalidate();
                return;
            }
        }

        if (!isset($_SESSION['_created'])) {
            $_SESSION['_created'] = $now;
            $_SESSION['_ua'] = $uaHash;
        }
        $_SESSION['_seen'] = $now;
    }

    public static function login(int $staffId, string $fullName, bool $mustChangePassword = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        if (self::$handler !== null) {
            self::$handler->setStaffId($staffId);
        }
        $_SESSION['staff_id'] = $staffId;
        $_SESSION['staff_name'] = $fullName !== '' ? $fullName : 'Staff';
        $_SESSION['_must_change'] = $mustChangePassword;
        $_SESSION['_created'] = time();
        $_SESSION['_seen'] = time();
        $_SESSION['_ua'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        unset($_SESSION['_effective_access']);
    }

    public static function logout(): void
    {
        self::invalidate();
    }

    public static function invalidate(): void
    {
        if (self::$handler !== null) {
            self::$handler->setStaffId(null);
        }
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'] ?? '/',
                'secure'   => (bool)($p['secure'] ?? false),
                'httponly' => true,
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
            session_destroy();
            session_start();
            session_regenerate_id(true);
        }
        $_SESSION['_created'] = time();
        $_SESSION['_seen'] = time();
        $_SESSION['_ua'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    /** Immediately destroys all active DB sessions for a given staff member (on suspend/delete/password reset). */
    public static function destroyAllForStaff(int $staffId): void
    {
        try {
            Db::staff()->prepare('DELETE FROM sessions WHERE staff_id = :sid')->execute(['sid' => $staffId]);
        } catch (\Throwable $e) {
            error_log('Failed to destroy staff sessions: ' . $e->getMessage());
        }
    }

    public static function isAuthenticated(): bool
    {
        return !empty($_SESSION['staff_id']) && (int)$_SESSION['staff_id'] > 0;
    }

    public static function staffId(): int
    {
        return (int)($_SESSION['staff_id'] ?? 0);
    }

    public static function staffName(): string
    {
        return (string)($_SESSION['staff_name'] ?? 'Staff');
    }

    public static function mustChangePassword(): bool
    {
        return !empty($_SESSION['_must_change']);
    }

    public static function clearMustChangePassword(): void
    {
        $_SESSION['_must_change'] = false;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function flash(string $key, mixed $value = null): mixed
    {
        if ($value !== null) {
            $_SESSION['_flash'][$key] = $value;
            return null;
        }
        $val = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return $val;
    }
}
