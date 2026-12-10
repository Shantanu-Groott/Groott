<?php
declare(strict_types=1);

namespace App\Repositories\Staff;

use App\Auth\PermissionCatalog;
use App\Core\Db;
use InvalidArgumentException;

class PolicyRepository
{
    public function all(): array
    {
        $pdo = Db::staff();
        $policies = $pdo->query(
            'SELECT ap.*, u.full_name AS staff_name, u.staff_code
             FROM access_policies ap
             JOIN staff_users u ON u.id = ap.staff_id
             WHERE u.deleted_at IS NULL
             ORDER BY ap.id DESC'
        )->fetchAll();

        if (!$policies) {
            return [];
        }

        $ids = array_map(static fn(array $p): int => (int)$p['id'], $policies);
        $in = implode(',', array_fill(0, count($ids), '?'));

        $pStmt = $pdo->prepare(
            "SELECT app.policy_id, p.id AS permission_id, p.code, p.label, p.scope_dim
             FROM access_policy_permissions app
             JOIN permissions p ON p.id = app.permission_id
             WHERE app.policy_id IN ({$in})
             ORDER BY p.sort_order ASC"
        );
        $pStmt->execute($ids);
        $permsByPolicy = [];
        foreach ($pStmt->fetchAll() as $r) {
            $permsByPolicy[(int)$r['policy_id']][] = $r;
        }

        $sStmt = $pdo->prepare(
            "SELECT * FROM access_policy_scopes WHERE policy_id IN ({$in}) ORDER BY id ASC"
        );
        $sStmt->execute($ids);
        $scopesByPolicy = [];
        foreach ($sStmt->fetchAll() as $r) {
            $scopesByPolicy[(int)$r['policy_id']][] = $r;
        }

        foreach ($policies as &$pol) {
            $pid = (int)$pol['id'];
            $pol['permissions'] = $permsByPolicy[$pid] ?? [];
            $pol['scopes'] = $scopesByPolicy[$pid] ?? [];
        }
        unset($pol);

        return $policies;
    }

    public function find(int $policyId): ?array
    {
        $stmt = Db::staff()->prepare('SELECT * FROM access_policies WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $policyId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @param array<int, int> $permissionIds
     * @param array<int, array{scope_kind:string, subject_id:int, class_id:int, label:string}> $scopes
     */
    public function create(
        int $staffId,
        string $name,
        string $note,
        ?string $validFrom,
        ?string $validUntil,
        string $status,
        int $createdBy,
        array $permissionIds,
        array $scopes
    ): int {
        $this->validatePermissionsAndScopes($permissionIds, $scopes);

        $pdo = Db::staff();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO access_policies (staff_id, name, note, valid_from, valid_until, status, created_by)
                 VALUES (:sid, :name, :note, :vf, :vu, :st, :cb)'
            )->execute([
                'sid'  => $staffId,
                'name' => $name,
                'note' => $note,
                'vf'   => $validFrom ?: null,
                'vu'   => $validUntil ?: null,
                'st'   => $status === 'disabled' ? 'disabled' : 'active',
                'cb'   => $createdBy,
            ]);
            $policyId = (int)$pdo->lastInsertId();

            $insP = $pdo->prepare('INSERT INTO access_policy_permissions (policy_id, permission_id) VALUES (:pid, :perm)');
            foreach (array_unique($permissionIds) as $permId) {
                $insP->execute(['pid' => $policyId, 'perm' => (int)$permId]);
            }

            $insS = $pdo->prepare(
                'INSERT IGNORE INTO access_policy_scopes (policy_id, scope_kind, subject_id, class_id, label)
                 VALUES (:pid, :kind, :sub, :cls, :lbl)'
            );
            foreach ($scopes as $sc) {
                $insS->execute([
                    'pid'  => $policyId,
                    'kind' => $sc['scope_kind'],
                    'sub'  => (int)$sc['subject_id'],
                    'cls'  => (int)$sc['class_id'],
                    'lbl'  => substr((string)$sc['label'], 0, 150),
                ]);
            }

            $pdo->prepare('UPDATE staff_users SET access_version = access_version + 1 WHERE id = :sid')->execute(['sid' => $staffId]);
            $pdo->commit();
            return $policyId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function setStatus(int $policyId, string $status): void
    {
        $pdo = Db::staff();
        $pol = $this->find($policyId);
        if (!$pol) {
            throw new InvalidArgumentException('Policy not found.');
        }
        $newStatus = $status === 'disabled' ? 'disabled' : 'active';
        $pdo->prepare('UPDATE access_policies SET status = :st WHERE id = :id')->execute(['st' => $newStatus, 'id' => $policyId]);
        $pdo->prepare('UPDATE staff_users SET access_version = access_version + 1 WHERE id = :sid')->execute(['sid' => (int)$pol['staff_id']]);
    }

    public function delete(int $policyId): void
    {
        $pdo = Db::staff();
        $pol = $this->find($policyId);
        if (!$pol) {
            return;
        }
        $pdo->prepare('DELETE FROM access_policies WHERE id = :id')->execute(['id' => $policyId]);
        $pdo->prepare('UPDATE staff_users SET access_version = access_version + 1 WHERE id = :sid')->execute(['sid' => (int)$pol['staff_id']]);
    }

    private function validatePermissionsAndScopes(array $permissionIds, array $scopes): void
    {
        if (!$permissionIds || !$scopes) {
            throw new InvalidArgumentException('Select at least one permission and one scope.');
        }

        $placeholders = implode(',', array_fill(0, count($permissionIds), '?'));
        $stmt = Db::staff()->prepare("SELECT id, code, scope_dim, is_admin_only FROM permissions WHERE id IN ({$placeholders})");
        $stmt->execute(array_values($permissionIds));
        $perms = $stmt->fetchAll();

        if (count($perms) !== count(array_unique($permissionIds))) {
            throw new InvalidArgumentException('Invalid permission selected.');
        }

        foreach ($perms as $p) {
            if ((int)$p['is_admin_only'] === 1) {
                throw new InvalidArgumentException("Permission [{$p['code']}] is admin-only and cannot be placed in a policy.");
            }
            $hasCompatible = false;
            foreach ($scopes as $sc) {
                if (PermissionCatalog::isCompatibleScope((string)$p['scope_dim'], (string)$sc['scope_kind'])) {
                    $hasCompatible = true;
                    break;
                }
            }
            if (!$hasCompatible) {
                throw new InvalidArgumentException("Permission [{$p['code']}] ({$p['scope_dim']}) has no compatible scope selected.");
            }
        }
    }
}
