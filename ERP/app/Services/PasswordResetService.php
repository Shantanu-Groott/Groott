<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class PasswordResetService
{
    public const RESEND_COOLDOWN_SECONDS = 60;
    private const TOKEN_LIFETIME_HOURS   = 2;
    private const MAX_IP_WINDOW_MINUTES  = 15;
    private const MAX_IP_REQUESTS        = 5;
    private const AUDIT_ACTION           = 'auth.pwreset.request';
    private const GENERIC_SENT_MESSAGE   = 'If the account exists, recovery instructions have been sent. Please wait 60 seconds before requesting another email.';

    /**
     * Request a password reset email with a strict 60-second resend cooldown per account and per IP+identifier.
     *
     * @return array{sent:bool, rate_limited:bool, retry_after:int, message:string}
     */
    public static function request(string $realm, string $identifier, string $ip): array
    {
        $id = mb_strtolower(trim($identifier));
        if ($id === '') {
            return [
                'sent'         => false,
                'rate_limited' => false,
                'retry_after'  => 0,
                'message'      => 'Please enter your username or email address.',
            ];
        }

        try {
            $pdo = Database::getConnection();
            $idHash = AuthService::hashIdentifier('pwreset:' . $id);

            // 1. Anti-enumeration cooldown check for repeated POSTs from same IP for same identifier (60s)
            $recentPair = self::pairCooldownSeconds($pdo, $ip, $idHash);
            if ($recentPair > 0) {
                return [
                    'sent'         => false,
                    'rate_limited' => true,
                    'retry_after'  => $recentPair,
                    'message'      => "Please wait {$recentPair} seconds before requesting another password reset email.",
                ];
            }

            // 2. Network-level flood cap across distinct identifiers (max 5 per 15 min)
            $ipWait = self::ipWindowRemainingSeconds($pdo, $ip);
            if ($ipWait > 0) {
                return [
                    'sent'         => false,
                    'rate_limited' => true,
                    'retry_after'  => $ipWait,
                    'message'      => "Too many password reset requests. Please wait {$ipWait} seconds before trying again.",
                ];
            }

            // 3. Record this attempt marker BEFORE user lookup so non-existent emails get identical throttling
            self::recordRequestAudit($pdo, $ip, $idHash);

            // 4. Atomic per-user lock + DB 60-second cooldown check (prevents multi-IP inbox bombing)
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT id, email, full_name FROM users WHERE (email = :e OR username = :u) AND status = "active" LIMIT 1 FOR UPDATE');
            $stmt->execute(['e' => $id, 'u' => $id]);
            $user = $stmt->fetch();

            if (!$user) {
                $pdo->commit();
                return [
                    'sent'         => false,
                    'rate_limited' => false,
                    'retry_after'  => self::RESEND_COOLDOWN_SECONDS,
                    'message'      => self::GENERIC_SENT_MESSAGE,
                ];
            }

            $uid = (int)$user['id'];
            $thresholdSec = (self::TOKEN_LIFETIME_HOURS * 3600) - self::RESEND_COOLDOWN_SECONDS;
            $coolStmt = $pdo->prepare("
                SELECT TIMESTAMPDIFF(SECOND, DATE_ADD(UTC_TIMESTAMP(), INTERVAL {$thresholdSec} SECOND), expires_at) AS wait_sec
                FROM password_resets
                WHERE user_id = :uid
                  AND expires_at > DATE_ADD(UTC_TIMESTAMP(), INTERVAL {$thresholdSec} SECOND)
                ORDER BY expires_at DESC
                LIMIT 1
            ");
            $coolStmt->execute(['uid' => $uid]);
            $userWait = (int)($coolStmt->fetchColumn() ?: 0);

            if ($userWait > 0) {
                $pdo->commit();
                $wait = min(self::RESEND_COOLDOWN_SECONDS, max(1, $userWait));
                return [
                    'sent'         => false,
                    'rate_limited' => true,
                    'retry_after'  => $wait,
                    'message'      => "Please wait {$wait} seconds before requesting another password reset email.",
                ];
            }

            // Invalidate earlier unused tokens for this user before issuing the fresh token
            $pdo->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = :uid AND used_at IS NULL')
                ->execute(['uid' => $uid]);

            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);

            $ins = $pdo->prepare('
                INSERT INTO password_resets (user_id, token_hash, expires_at)
                VALUES (:uid, :th, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . self::TOKEN_LIFETIME_HOURS . ' HOUR))
            ');
            $ins->execute([
                'uid' => $uid,
                'th'  => $tokenHash,
            ]);

            $pdo->commit();

            $url = rtrim((string)(getenv('APP_URL') ?: 'http://localhost:8001'), '/') . "/reset-password?token={$rawToken}";
            $safeName = htmlspecialchars((string)$user['full_name'], ENT_QUOTES, 'UTF-8');
            $safeUrl  = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            MailService::send(
                $user['email'],
                'Password Reset Instructions - Kalavanta Edutech',
                "<p>Hello {$safeName},</p><p>Click below to reset your password:</p><p><a href='{$safeUrl}'>{$safeUrl}</a></p><p>This link expires in 2 hours.</p>"
            );

            return [
                'sent'         => true,
                'rate_limited' => false,
                'retry_after'  => self::RESEND_COOLDOWN_SECONDS,
                'message'      => self::GENERIC_SENT_MESSAGE,
            ];
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset request error: ' . $e->getMessage());
            return [
                'sent'         => false,
                'rate_limited' => false,
                'retry_after'  => self::RESEND_COOLDOWN_SECONDS,
                'message'      => self::GENERIC_SENT_MESSAGE,
            ];
        }
    }

    /**
     * Check remaining cooldown seconds for the current IP's latest password reset request.
     */
    public static function getActiveCooldownForIp(string $ip): int
    {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("
                SELECT GREATEST(0, " . self::RESEND_COOLDOWN_SECONDS . " - TIMESTAMPDIFF(SECOND, created_at, UTC_TIMESTAMP())) AS wait_sec
                FROM audit_logs
                WHERE action = :act
                  AND ip_address = :ip
                  AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::RESEND_COOLDOWN_SECONDS . " SECOND)
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute(['act' => self::AUDIT_ACTION, 'ip' => $ip]);
            return max(0, (int)($stmt->fetchColumn() ?: 0));
        } catch (Throwable $e) {
            return 0;
        }
    }

    private static function pairCooldownSeconds(PDO $pdo, string $ip, string $idHash): int
    {
        $stmt = $pdo->prepare("
            SELECT created_at, meta
            FROM audit_logs
            WHERE action = :act
              AND ip_address = :ip
              AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::RESEND_COOLDOWN_SECONDS . " SECOND)
            ORDER BY id DESC
            LIMIT 10
        ");
        $stmt->execute(['act' => self::AUDIT_ACTION, 'ip' => $ip]);
        $nowUtc = time();

        foreach ($stmt->fetchAll() as $row) {
            $meta = json_decode((string)($row['meta'] ?? ''), true);
            if (is_array($meta) && hash_equals((string)($meta['id_hash'] ?? ''), $idHash)) {
                $createdTs = strtotime((string)$row['created_at'] . ' UTC');
                if ($createdTs !== false) {
                    $rem = ($createdTs + self::RESEND_COOLDOWN_SECONDS) - $nowUtc;
                    if ($rem > 0) {
                        return min(self::RESEND_COOLDOWN_SECONDS, $rem);
                    }
                }
            }
        }
        return 0;
    }

    private static function ipWindowRemainingSeconds(PDO $pdo, string $ip): int
    {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS cnt, MIN(created_at) AS oldest_at
            FROM audit_logs
            WHERE action = :act
              AND ip_address = :ip
              AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::MAX_IP_WINDOW_MINUTES . " MINUTE)
        ");
        $stmt->execute(['act' => self::AUDIT_ACTION, 'ip' => $ip]);
        $row = $stmt->fetch();
        $cnt = (int)($row['cnt'] ?? 0);
        if ($cnt < self::MAX_IP_REQUESTS || empty($row['oldest_at'])) {
            return 0;
        }
        $oldestTs = strtotime((string)$row['oldest_at'] . ' UTC');
        if ($oldestTs === false) {
            return self::RESEND_COOLDOWN_SECONDS;
        }
        return max(1, ($oldestTs + (self::MAX_IP_WINDOW_MINUTES * 60)) - time());
    }

    private static function recordRequestAudit(PDO $pdo, string $ip, string $idHash): void
    {
        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (user_id, action, entity, entity_id, meta, ip_address, created_at)
            VALUES (NULL, :act, 'password_reset', NULL, :meta, :ip, UTC_TIMESTAMP())
        ");
        $stmt->execute([
            'act'  => self::AUDIT_ACTION,
            'meta' => json_encode(['id_hash' => $idHash]),
            'ip'   => $ip,
        ]);
    }

    /** @return array{success:bool, message:string} */
    public static function reset(string $realm, string $rawToken, string $newPassword): array
    {
        if (strlen($newPassword) < 8) {
            return ['success' => false, 'message' => 'Password must be at least 8 characters.'];
        }

        try {
            $pdo = Database::getConnection();
            $tokenHash = hash('sha256', $rawToken);

            $pdo->beginTransaction();

            $stmt = $pdo->prepare('
                SELECT pr.id, pr.user_id 
                FROM password_resets pr
                WHERE pr.token_hash = :th AND pr.used_at IS NULL AND pr.expires_at > UTC_TIMESTAMP()
                LIMIT 1
                FOR UPDATE
            ');
            $stmt->execute(['th' => $tokenHash]);
            $reset = $stmt->fetch();

            if (!$reset) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'This reset link is invalid or has expired.'];
            }

            $upToken = $pdo->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id = :id AND used_at IS NULL');
            $upToken->execute(['id' => $reset['id']]);

            if ($upToken->rowCount() !== 1) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'This reset link has already been used.'];
            }

            $hash = password_hash($newPassword, PASSWORD_ARGON2ID);
            $upUser = $pdo->prepare('UPDATE users SET password_hash = :h, must_change_password = 0, failed_attempts = 0, locked_until = NULL WHERE id = :uid');
            $upUser->execute(['h' => $hash, 'uid' => $reset['user_id']]);

            $pdo->commit();

            return ['success' => true, 'message' => 'Password successfully updated. You may now sign in.'];
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset execution error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to reset password. Please try again later.'];
        }
    }
}
