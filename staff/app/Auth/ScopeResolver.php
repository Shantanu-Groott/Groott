<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Db;

final class ScopeResolver
{
    /**
     * Resolves effective permissions and scopes for a staff user per Section 5.4:
     * 1) Active non-deleted user
     * 2) is_super => super access
     * 3) role_permissions ('all' or 'assigned' derived from active teaching_assignments)
     * 4) active access_policies within valid_from..valid_until (excluding is_admin_only)
     * 5) union per permission, dropping narrower scopes if ALL is present.
     */
    public static function resolveForUser(int $staffId): ?EffectiveAccess
    {
        $pdo = Db::staff();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.status, u.deleted_at, u.access_version, u.role_id, r.is_super
             FROM staff_users u
             JOIN staff_roles r ON r.id = u.role_id
             WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $staffId]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'active' || $user['deleted_at'] !== null) {
            return null;
        }

        $version = (int)$user['access_version'];
        if ((int)$user['is_super'] === 1) {
            return new EffectiveAccess($staffId, $version, true, []);
        }

        // Load active teaching assignments for today
        $taStmt = $pdo->prepare(
            "SELECT subject_id, class_id
             FROM teaching_assignments
             WHERE staff_id = :sid
               AND status = 'active'
               AND starts_on <= CURDATE()
               AND (ends_on IS NULL OR ends_on >= CURDATE())"
        );
        $taStmt->execute(['sid' => $staffId]);
        $assignments = $taStmt->fetchAll();

        $permsMap = [];

        // 3) Role template permissions
        $rpStmt = $pdo->prepare(
            'SELECT p.code, p.scope_dim, p.is_admin_only, rp.scope_mode
             FROM role_permissions rp
             JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = :rid'
        );
        $rpStmt->execute(['rid' => (int)$user['role_id']]);
        foreach ($rpStmt->fetchAll() as $rp) {
            if ((int)$rp['is_admin_only'] === 1) {
                continue;
            }
            $code = (string)$rp['code'];
            $dim = (string)$rp['scope_dim'];
            $mode = (string)$rp['scope_mode'];

            if ($mode === 'all') {
                self::addScope($permsMap, $code, ['scope_kind' => 'all', 'subject_id' => 0, 'class_id' => 0]);
            } elseif ($mode === 'assigned') {
                foreach ($assignments as $a) {
                    $subId = (int)$a['subject_id'];
                    $clsId = (int)$a['class_id'];
                    if ($dim === 'subject') {
                        self::addScope($permsMap, $code, ['scope_kind' => 'subject', 'subject_id' => $subId, 'class_id' => 0]);
                    } elseif ($dim === 'class') {
                        self::addScope($permsMap, $code, ['scope_kind' => 'class', 'subject_id' => 0, 'class_id' => $clsId]);
                    } elseif ($dim === 'subject_class') {
                        self::addScope($permsMap, $code, ['scope_kind' => 'subject_class', 'subject_id' => $subId, 'class_id' => $clsId]);
                    }
                }
            }
        }

        // 4) Active access policies within validity dates
        $polStmt = $pdo->prepare(
            "SELECT id FROM access_policies
             WHERE staff_id = :sid
               AND status = 'active'
               AND (valid_from IS NULL OR valid_from <= CURDATE())
               AND (valid_until IS NULL OR valid_until >= CURDATE())"
        );
        $polStmt->execute(['sid' => $staffId]);
        $policyIds = $polStmt->fetchAll(\PDO::FETCH_COLUMN);

        if ($policyIds) {
            $placeholders = implode(',', array_fill(0, count($policyIds), '?'));

            $ppStmt = $pdo->prepare(
                "SELECT app.policy_id, p.code, p.scope_dim, p.is_admin_only
                 FROM access_policy_permissions app
                 JOIN permissions p ON p.id = app.permission_id
                 WHERE app.policy_id IN ({$placeholders})"
            );
            $ppStmt->execute($policyIds);
            $policyPerms = [];
            foreach ($ppStmt->fetchAll() as $row) {
                if ((int)$row['is_admin_only'] === 1) {
                    continue;
                }
                $policyPerms[(int)$row['policy_id']][] = $row;
            }

            $psStmt = $pdo->prepare(
                "SELECT policy_id, scope_kind, subject_id, class_id
                 FROM access_policy_scopes
                 WHERE policy_id IN ({$placeholders})"
            );
            $psStmt->execute($policyIds);
            $policyScopes = [];
            foreach ($psStmt->fetchAll() as $row) {
                $policyScopes[(int)$row['policy_id']][] = [
                    'scope_kind' => (string)$row['scope_kind'],
                    'subject_id' => (int)$row['subject_id'],
                    'class_id'   => (int)$row['class_id'],
                ];
            }

            foreach ($policyIds as $pid) {
                $pid = (int)$pid;
                foreach ($policyPerms[$pid] ?? [] as $perm) {
                    $code = (string)$perm['code'];
                    $dim = (string)$perm['scope_dim'];
                    foreach ($policyScopes[$pid] ?? [] as $sc) {
                        if (PermissionCatalog::isCompatibleScope($dim, $sc['scope_kind'])) {
                            self::addScope($permsMap, $code, $sc);
                        }
                    }
                }
            }
        }

        // 5) Normalize: if ALL is present, collapse narrower scopes
        foreach ($permsMap as $code => $scopes) {
            foreach ($scopes as $sc) {
                if ($sc['scope_kind'] === 'all') {
                    $permsMap[$code] = [['scope_kind' => 'all', 'subject_id' => 0, 'class_id' => 0]];
                    break;
                }
            }
        }

        return new EffectiveAccess($staffId, $version, false, $permsMap);
    }

    private static function addScope(array &$map, string $code, array $scope): void
    {
        $key = $scope['scope_kind'] . ':' . $scope['subject_id'] . ':' . $scope['class_id'];
        $map[$code][$key] = $scope;
    }
}
