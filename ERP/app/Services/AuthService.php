<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Session;
use PDO;

final class AuthService
{
    private const WINDOW_MIN        = 15;   // sliding window for throttling
    private const MAX_PER_IDENTITY  = 5;    // failed tries per (identifier + IP) per window
    private const MAX_PER_IP        = 20;   // failed tries per IP per window
    private const MAX_ACCOUNT_FAILS = 10;   // across all IPs, then the account locks
    private const LOCK_MIN          = 15;

    private const GENERIC   = 'Invalid credentials, or the account is unavailable.';
    private const THROTTLED = 'Too many attempts. Please wait a few minutes and try again.';

    /** @return array{success:bool, message?:string, must_change?:bool} */
    public static function attempt(?string $realm, string $identifier, string $password, string $ip): array
    {
        $pdo   = Db::student();
        $id    = mb_strtolower(trim($identifier));
        $table = 'users';

        if (self::throttled($pdo, $id, $ip)) {
            password_verify($password, self::dummyHash());
            AuditService::log(null, 'login.failed', 'auth', null, ['ip' => $ip, 'reason' => 'rate_limited']);
            return ['success' => false, 'message' => self::THROTTLED];
        }

        $user = self::findUser($pdo, $id);

        if (!$user) {
            password_verify($password, self::dummyHash());
            self::record($pdo, $id, $ip, false);
            AuditService::log(null, 'login.failed', 'auth', null, ['ip' => $ip, 'reason' => 'user_not_found']);
            return ['success' => false, 'message' => self::GENERIC];
        }

        if ((bool)$user['is_locked']) {
            password_verify($password, self::dummyHash());
            self::record($pdo, $id, $ip, false);
            AuditService::log((int)$user['id'], 'login.failed', 'auth', (int)$user['id'], ['ip' => $ip, 'reason' => 'account_locked']);
            return ['success' => false, 'message' => self::GENERIC];
        }

        if ($user['status'] !== 'active') {
            password_verify($password, self::dummyHash());
            self::record($pdo, $id, $ip, false);
            AuditService::log((int)$user['id'], 'login.failed', 'auth', (int)$user['id'], ['ip' => $ip, 'reason' => 'account_inactive']);
            return ['success' => false, 'message' => self::GENERIC];
        }

        if (!password_verify($password, (string)$user['password_hash'])) {
            $hasExpiredLock = (!empty($user['locked_until']) && strtotime((string)$user['locked_until'] . ' UTC') <= time());
            if ($hasExpiredLock) {
                $pdo->prepare("UPDATE {$table} SET failed_attempts = 1, locked_until = NULL WHERE id = :id")
                    ->execute(['id' => $user['id']]);
            } else {
                $stmtLock = $pdo->prepare(
                    "UPDATE {$table}
                        SET failed_attempts = failed_attempts + 1,
                            locked_until = CASE
                                WHEN failed_attempts + 1 >= :max THEN DATE_ADD(UTC_TIMESTAMP(), INTERVAL " . self::LOCK_MIN . " MINUTE)
                                ELSE locked_until
                            END
                      WHERE id = :id"
                );
                $stmtLock->execute(['max' => self::MAX_ACCOUNT_FAILS, 'id' => $user['id']]);
            }

            self::record($pdo, $id, $ip, false);
            AuditService::log((int)$user['id'], 'login.failed', 'auth', (int)$user['id'], ['ip' => $ip, 'reason' => 'invalid_password']);
            return ['success' => false, 'message' => self::GENERIC];
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        if (password_needs_rehash((string)$user['password_hash'], $algo)) {
            $pdo->prepare("UPDATE {$table} SET password_hash = :h WHERE id = :id")
                ->execute(['h' => password_hash($password, $algo), 'id' => $user['id']]);
        }

        $pdo->prepare("UPDATE {$table} SET failed_attempts = 0, locked_until = NULL, last_login_at = UTC_TIMESTAMP() WHERE id = :id")
            ->execute(['id' => $user['id']]);

        self::record($pdo, $id, $ip, true);
        Session::login((int)$user['id'], (bool)$user['must_change_password']);
        Session::set('user_role', 'student');
        Session::set('user_name', $user['full_name']);
        Session::set('user_email', $user['email']);
        Session::set('user_username', $user['username']);

        AuditService::log((int)$user['id'], 'login.success', 'auth', (int)$user['id'], ['ip' => $ip]);

        return ['success' => true, 'must_change' => (bool)$user['must_change_password']];
    }

    public static function changePassword(int $userId, string $newPassword): void
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        $hash = password_hash($newPassword, $algo);
        Db::student()->prepare(
            'UPDATE users SET password_hash = :h, must_change_password = 0 WHERE id = :id'
        )->execute(['h' => $hash, 'id' => $userId]);

        Session::set('_must_change', false);
        Session::regenerateToken();
        AuditService::log($userId, 'auth.password.changed', 'user', $userId);
    }

    public static function logout(string $ip): void
    {
        $uid = Session::get('user_id');
        if (is_int($uid)) {
            AuditService::log($uid, 'logout', 'auth', $uid, ['ip' => $ip]);
        }
        Session::invalidate();
    }

    private static function hmacKey(): string
    {
        $raw = getenv('APP_KEY');
        if ($raw === false || $raw === '') {
            $raw = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? '';
        }
        $raw = trim((string)$raw);

        $disallowed = [
            '',
            'secret',
            'changeme',
            'kalavanta_erp_hmac_secret_2026',
            'base64_erp_random_secret_key_32chars_long_12345',
        ];
        if (in_array(strtolower($raw), $disallowed, true)) {
            throw new \RuntimeException('APP_KEY must be configured with a unique random secret before authentication.');
        }

        $key = $raw;
        if (str_starts_with($raw, 'base64:')) {
            $decoded = base64_decode(substr($raw, 7), true);
            if ($decoded === false) {
                throw new \RuntimeException('APP_KEY base64 encoding is invalid.');
            }
            $key = $decoded;
        }

        if (strlen($key) < 32) {
            throw new \RuntimeException('APP_KEY must be at least 32 bytes for login identifier HMACs.');
        }

        return $key;
    }

    public static function hashIdentifier(string $id): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($id)), self::hmacKey());
    }

    private static function findUser(PDO $pdo, string $id): ?array
    {
        $sql = 'SELECT u.id, u.full_name, u.email, u.username, u.password_hash, u.status, u.must_change_password,
                       u.failed_attempts, u.locked_until,
                       (u.locked_until IS NOT NULL AND u.locked_until > UTC_TIMESTAMP()) AS is_locked
                  FROM users u
             LEFT JOIN students s ON s.user_id = u.id
                 WHERE u.email = :a OR u.username = :b OR s.roll_no = :c LIMIT 1';

        $st = $pdo->prepare($sql);
        $st->execute(['a' => $id, 'b' => $id, 'c' => strtoupper($id)]);
        return $st->fetch() ?: null;
    }

    private static function throttled(PDO $pdo, string $id, string $ip): bool
    {
        $idHash = self::hashIdentifier($id);
        $st = $pdo->prepare(
            'SELECT COALESCE(SUM(identifier = :idHash), 0) AS by_identity,
                    COUNT(*) AS by_ip
               FROM login_attempts
              WHERE ip_address = :ip AND success = 0
                AND attempted_at > UTC_TIMESTAMP() - INTERVAL ' . self::WINDOW_MIN . ' MINUTE'
        );
        $st->execute(['idHash' => $idHash, 'ip' => $ip]);
        $row = $st->fetch();

        return (int)($row['by_identity'] ?? 0) >= self::MAX_PER_IDENTITY
            || (int)($row['by_ip'] ?? 0) >= self::MAX_PER_IP;
    }

    private static function record(PDO $pdo, string $id, string $ip, bool $success): void
    {
        $idHash = self::hashIdentifier($id);
        $pdo->prepare('INSERT INTO login_attempts (identifier, ip_address, success, attempted_at) VALUES (:i, :ip, :s, UTC_TIMESTAMP())')
            ->execute(['i' => $idHash, 'ip' => $ip, 's' => (int)$success]);

        if (random_int(1, 100) === 1) {
            $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 HOUR');
        }
    }

    private static function dummyHash(): string
    {
        static $hash = null;
        return $hash ??= (getenv('AUTH_DUMMY_HASH') ?: '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');
    }
}
