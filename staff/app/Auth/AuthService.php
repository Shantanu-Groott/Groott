<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Db;
use App\Core\Session;
use App\Services\AuditService;

final class AuthService
{
    public const GENERIC_LOGIN_ERROR = 'Invalid credentials or account unavailable.';

    // Valid dummy hash used when identifier is unknown so response timing stays constant.
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public static function hashPassword(string $plain): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($plain, $algo);
    }

    public static function needsRehash(string $hash): bool
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_needs_rehash($hash, $algo);
    }

    /**
     * Authenticates by email, username, or staff_code.
     * Always returns one generic error message to avoid user enumeration.
     *
     * @return array{ok:bool, error?:string, redirect?:string}
     */
    public function attemptLogin(string $identifier, string $password, string $ip): array
    {
        $normId = strtolower(trim($identifier));
        $idHash = hash('sha256', $normId);
        $pdo = Db::staff();
        $cfg = require dirname(__DIR__, 2) . '/config/auth.php';
        $maxAttempts = max(1, (int)($cfg['login_max_attempts'] ?? 5));
        $lockMinutes = max(1, (int)($cfg['login_lock_minutes'] ?? 15));

        if ($this->isThrottled($pdo, $idHash, $ip, $maxAttempts, $lockMinutes)) {
            password_verify($password, self::DUMMY_HASH);
            AuditService::log('login.failed', 'staff', 'staff_user', null, null, null, ['reason' => 'rate_limited'], null, $normId);
            return ['ok' => false, 'error' => self::GENERIC_LOGIN_ERROR];
        }

        $stmt = $pdo->prepare(
            'SELECT id, staff_code, email, username, password_hash, full_name, status,
                    must_change_password, failed_attempts, locked_until, deleted_at
             FROM staff_users
             WHERE (email = :email OR username = :username OR staff_code = :code)
               AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            'email'    => $normId,
            'username' => $normId,
            'code'     => strtoupper(trim($identifier)),
        ]);
        $user = $stmt->fetch();

        if (!$user) {
            password_verify($password, self::DUMMY_HASH);
            $this->recordAttempt($pdo, $idHash, $ip, false);
            AuditService::log('login.failed', 'staff', 'staff_user', null, null, null, ['reason' => 'unknown_user'], null, $normId);
            return ['ok' => false, 'error' => self::GENERIC_LOGIN_ERROR];
        }

        $staffId = (int)$user['id'];
        $lockedUntilTs = !empty($user['locked_until']) ? strtotime((string)$user['locked_until'] . ' UTC') : 0;
        if ($lockedUntilTs > time()) {
            password_verify($password, self::DUMMY_HASH);
            $this->recordAttempt($pdo, $idHash, $ip, false);
            AuditService::log('login.failed', 'staff', 'staff_user', $staffId, null, null, ['reason' => 'account_locked'], $staffId, (string)$user['full_name']);
            return ['ok' => false, 'error' => self::GENERIC_LOGIN_ERROR];
        }

        if ($user['status'] !== 'active') {
            password_verify($password, self::DUMMY_HASH);
            $this->recordAttempt($pdo, $idHash, $ip, false);
            AuditService::log('login.failed', 'staff', 'staff_user', $staffId, null, null, ['reason' => 'status_' . $user['status']], $staffId, (string)$user['full_name']);
            return ['ok' => false, 'error' => self::GENERIC_LOGIN_ERROR];
        }

        if (!password_verify($password, (string)$user['password_hash'])) {
            $this->recordAttempt($pdo, $idHash, $ip, false);
            $fails = (int)$user['failed_attempts'] + 1;
            $lockSql = $fails >= $maxAttempts ? "DATE_ADD(UTC_TIMESTAMP(), INTERVAL {$lockMinutes} MINUTE)" : 'NULL';
            $pdo->prepare("UPDATE staff_users SET failed_attempts = :f, locked_until = {$lockSql} WHERE id = :id")
                ->execute(['f' => min(255, $fails), 'id' => $staffId]);

            AuditService::log('login.failed', 'staff', 'staff_user', $staffId, null, null, ['reason' => 'bad_password', 'attempts' => $fails], $staffId, (string)$user['full_name']);
            return ['ok' => false, 'error' => self::GENERIC_LOGIN_ERROR];
        }

        // Upgrade legacy hashes transparently
        $newHashSql = '';
        $updateParams = ['ip' => $ip, 'id' => $staffId];
        if (self::needsRehash((string)$user['password_hash'])) {
            $newHashSql = ', password_hash = :new_hash';
            $updateParams['new_hash'] = self::hashPassword($password);
        }

        $pdo->prepare(
            "UPDATE staff_users
             SET failed_attempts = 0, locked_until = NULL, last_login_at = UTC_TIMESTAMP(), last_login_ip = :ip{$newHashSql}
             WHERE id = :id"
        )->execute($updateParams);

        $this->recordAttempt($pdo, $idHash, $ip, true);
        $mustChange = (int)$user['must_change_password'] === 1;
        Session::login($staffId, (string)$user['full_name'], $mustChange);
        Gate::reset();

        AuditService::log('login.success', 'staff', 'staff_user', $staffId, null, null, null, $staffId, (string)$user['full_name']);

        if ($mustChange) {
            return ['ok' => true, 'redirect' => '/account/password'];
        }

        $landing = Gate::firstAllowedPath() ?? '/';
        return ['ok' => true, 'redirect' => $landing];
    }

    public function changePassword(int $staffId, string $newPassword): void
    {
        $pdo = Db::staff();
        $pdo->prepare(
            'UPDATE staff_users
             SET password_hash = :hash, must_change_password = 0, password_changed_at = UTC_TIMESTAMP(),
                 access_version = access_version + 1
             WHERE id = :id'
        )->execute([
            'hash' => self::hashPassword($newPassword),
            'id'   => $staffId,
        ]);
        Session::clearMustChangePassword();
        Session::remove('_effective_access');
        Gate::reset();
        AuditService::log('auth.password.change', 'staff', 'staff_user', $staffId);
    }

    public function createToken(int $staffId, string $purpose = 'invite'): string
    {
        $cfg = require dirname(__DIR__, 2) . '/config/auth.php';
        $hours = $purpose === 'invite' ? (int)($cfg['invite_hours'] ?? 48) : 1;
        $minutes = $purpose === 'invite' ? ($hours * 60) : (int)($cfg['password_reset_minutes'] ?? 30);

        $raw = bin2hex(random_bytes(32));
        $hash = hash('sha256', $raw);

        Db::staff()->prepare(
            "INSERT INTO password_resets (staff_id, token_hash, purpose, expires_at)
             VALUES (:sid, :th, :purpose, DATE_ADD(UTC_TIMESTAMP(), INTERVAL {$minutes} MINUTE))"
        )->execute([
            'sid'     => $staffId,
            'th'      => $hash,
            'purpose' => $purpose === 'invite' ? 'invite' : 'reset',
        ]);

        return $raw;
    }

    public function consumeToken(string $rawToken, string $newPassword): bool
    {
        $hash = hash('sha256', trim($rawToken));
        $pdo = Db::staff();
        $stmt = $pdo->prepare(
            'SELECT pr.id, pr.staff_id, pr.purpose, u.status
             FROM password_resets pr
             JOIN staff_users u ON u.id = pr.staff_id
             WHERE pr.token_hash = :th
               AND pr.used_at IS NULL
               AND pr.expires_at >= UTC_TIMESTAMP()
               AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute(['th' => $hash]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }

        $staffId = (int)$row['staff_id'];
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id = :id')
                ->execute(['id' => (int)$row['id']]);

            $pdo->prepare(
                "UPDATE staff_users
                 SET password_hash = :hash,
                     status = IF(status = 'pending', 'active', status),
                     must_change_password = 0,
                     failed_attempts = 0,
                     locked_until = NULL,
                     password_changed_at = UTC_TIMESTAMP(),
                     access_version = access_version + 1
                 WHERE id = :id"
            )->execute([
                'hash' => self::hashPassword($newPassword),
                'id'   => $staffId,
            ]);

            Session::destroyAllForStaff($staffId);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        AuditService::log('auth.token.consumed', 'staff', 'staff_user', $staffId, null, null, ['purpose' => $row['purpose']], $staffId);
        return true;
    }

    private function isThrottled(\PDO $pdo, string $idHash, string $ip, int $maxAttempts, int $lockMinutes): bool
    {
        $stmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN identifier = :id AND success = 0 THEN 1 ELSE 0 END) AS id_fails,
                SUM(CASE WHEN ip_address = :ip AND success = 0 THEN 1 ELSE 0 END) AS ip_fails
             FROM login_attempts
             WHERE attempted_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL {$lockMinutes} MINUTE)"
        );
        $stmt->execute(['id' => $idHash, 'ip' => $ip]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        return ((int)$row['id_fails'] >= $maxAttempts) || ((int)$row['ip_fails'] >= ($maxAttempts * 3));
    }

    private function recordAttempt(\PDO $pdo, string $idHash, string $ip, bool $success): void
    {
        $pdo->prepare(
            'INSERT INTO login_attempts (identifier, ip_address, success, attempted_at) VALUES (:id, :ip, :s, UTC_TIMESTAMP())'
        )->execute([
            'id' => $idHash,
            'ip' => $ip,
            's'  => $success ? 1 : 0,
        ]);
    }
}
