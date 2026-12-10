<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Request;
use App\Core\Session;

final class AuditService
{
    private const REDACTED_KEYS = ['password', 'password_hash', 'token', 'token_hash', 'secret', 'totp_secret_enc', '_csrf'];

    public static function log(
        string $action,
        string $targetDb,
        string $entity,
        ?int $entityId = null,
        ?array $before = null,
        ?array $after = null,
        ?array $meta = null,
        ?int $actorStaffId = null,
        ?string $actorLabel = null
    ): void {
        try {
            $staffId = $actorStaffId ?? (Session::isAuthenticated() ? Session::staffId() : null);
            $label = $actorLabel ?? (Session::isAuthenticated() ? Session::staffName() : 'system');

            $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

            Db::staff()->prepare(
                'INSERT INTO audit_logs (request_id, actor_staff_id, actor_label, action, target_db, entity, entity_id, before_json, after_json, meta, ip_address, user_agent)
                 VALUES (:req, :actor_id, :actor_label, :action, :target_db, :entity, :entity_id, :before_json, :after_json, :meta, :ip, :ua)'
            )->execute([
                'req'         => Request::requestId(),
                'actor_id'    => $staffId,
                'actor_label' => substr($label, 0, 120),
                'action'      => substr($action, 0, 80),
                'target_db'   => in_array($targetDb, ['staff', 'student', 'content'], true) ? $targetDb : 'staff',
                'entity'      => substr($entity, 0, 60),
                'entity_id'   => $entityId,
                'before_json' => $before !== null ? json_encode(self::redact($before)) : null,
                'after_json'  => $after !== null ? json_encode(self::redact($after)) : null,
                'meta'        => $meta !== null ? json_encode(self::redact($meta)) : null,
                'ip'          => $ip,
                'ua'          => $ua,
            ]);
        } catch (\Throwable $e) {
            error_log('AuditService::log failed: ' . $e->getMessage());
        }
    }

    private static function redact(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $keyLower = strtolower((string)$k);
            if (in_array($keyLower, self::REDACTED_KEYS, true)) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
