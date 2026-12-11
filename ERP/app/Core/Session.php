<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    private static ?DbSessionHandler $handler = null;
    private const IDLE_TTL     = 1800;    // 30 min of inactivity
    private const ABSOLUTE_TTL = 28800;   // 8 h hard limit, even if active

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on')
            || str_contains((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"');
        $secure = $isHttps && (getenv('APP_ENV') !== 'local');

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_trans_sid', '0');
            ini_set('session.sid_length', '48');
            ini_set('session.sid_bits_per_character', '6');

            self::$handler = new DbSessionHandler();
            session_set_save_handler(self::$handler, true);

            session_name($secure ? '__Host-edulms_student_session' : 'edulms_student_session');
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_start();
        } elseif (!isset($_SESSION)) {
            $_SESSION = [];
        }

        self::enforceLifetime();
    }

    private static function enforceLifetime(): void
    {
        $now = time();
        $ua  = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');

        if (isset($_SESSION['_created'])) {
            $expired = ($now - (int)$_SESSION['_created'] > self::ABSOLUTE_TTL)
                || ($now - (int)($_SESSION['_seen'] ?? $now) > self::IDLE_TTL)
                || !hash_equals((string)($_SESSION['_ua'] ?? ''), $ua);

            if ($expired) {
                self::invalidate();
            }
        }

        if (!isset($_SESSION['_created'])) {
            $_SESSION['_created'] = $now;
            $_SESSION['_ua']      = $ua;
        }
        $_SESSION['_seen'] = $now;
    }

    /** Called after successful authentication: new ID (anti-fixation) + new CSRF token. */
    public static function login(int $userId, mixed $arg2 = false, mixed $arg3 = null, bool $mustChange = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        if (self::$handler !== null) {
            self::$handler->setUserId($userId);
        }
        $mustChangeVal = is_bool($arg2) ? $arg2 : (is_bool($arg3) ? $arg3 : $mustChange);
        $_SESSION['_must_change'] = $mustChangeVal;
        $_SESSION['user_id']      = $userId;
        $_SESSION['_created']     = time();
        $_SESSION['_seen']        = time();
        $_SESSION['_ua']          = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        $_SESSION['_csrf']        = bin2hex(random_bytes(32));
    }

    /** Destroys the session and immediately starts a clean one (so flash messages still work). */
    public static function invalidate(): void
    {
        if (self::$handler !== null) {
            self::$handler->setUserId(null);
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
        $_SESSION['_seen']    = time();
        $_SESSION['_ua']      = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    }

    public static function destroyAllForUser(int $userId): void
    {
        try {
            Db::student()->prepare('DELETE FROM sessions WHERE user_id = :uid')->execute(['uid' => $userId]);
        } catch (\Throwable $e) {
            error_log('Failed to destroy student sessions: ' . $e->getMessage());
        }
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
        return self::getFlash($key);
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        $val = $_SESSION['_flash'][$key] ?? $default;
        unset($_SESSION['_flash'][$key]);
        return $val;
    }

    public static function token(): string
    {
        return Csrf::token();
    }

    public static function regenerateToken(): string
    {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['_csrf'];
    }

    public static function destroy(): void
    {
        self::invalidate();
    }
}
