<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\EffectiveAccess;
use App\Auth\Gate;
use App\Auth\PermissionCatalog;
use App\Auth\ScopeResolver;
use App\Core\Session;
use App\Repositories\Staff\PolicyRepository;
use App\Repositories\Student\AcademicStructureRepository;
use DomainException;

final class AccessPolicyService
{
    private PolicyRepository $policies;
    private AcademicStructureRepository $academics;

    public function __construct(?PolicyRepository $policies = null, ?AcademicStructureRepository $academics = null)
    {
        $this->policies = $policies ?? new PolicyRepository();
        $this->academics = $academics ?? new AcademicStructureRepository();
    }

    public function listAll(): array
    {
        Gate::authorize('access.policy.view', [], false);
        return $this->policies->all();
    }

    public function createPolicy(
        int $staffId,
        string $name,
        string $note,
        ?string $validFrom,
        ?string $validUntil,
        array $permissionIds,
        array $scopeRequests
    ): int {
        Gate::authorize('access.policy.manage', [], false);
        if ($staffId === Session::staffId()) {
            throw new DomainException('You cannot modify your own access policies.');
        }

        $scopes = $this->resolveScopeLabels($scopeRequests);
        $policyId = $this->policies->create(
            $staffId,
            $name,
            $note,
            $validFrom,
            $validUntil,
            'active',
            Session::staffId(),
            $permissionIds,
            $scopes
        );

        AuditService::log(
            'access.policy.create',
            'staff',
            'access_policy',
            $policyId,
            null,
            ['staff_id' => $staffId, 'name' => $name, 'permissions' => $permissionIds, 'scopes' => $scopes]
        );

        return $policyId;
    }

    public function toggleStatus(int $policyId, string $status): void
    {
        Gate::authorize('access.policy.manage', [], false);
        $before = $this->policies->find($policyId);
        if (!$before) {
            throw new DomainException('Policy not found.');
        }
        if ((int)$before['staff_id'] === Session::staffId()) {
            throw new DomainException('You cannot modify your own access policies.');
        }

        $this->policies->setStatus($policyId, $status);
        AuditService::log(
            'access.policy.status',
            'staff',
            'access_policy',
            $policyId,
            ['status' => $before['status']],
            ['status' => $status]
        );
    }

    public function deletePolicy(int $policyId): void
    {
        Gate::authorize('access.policy.manage', [], false);
        $before = $this->policies->find($policyId);
        if (!$before) {
            return;
        }
        if ((int)$before['staff_id'] === Session::staffId()) {
            throw new DomainException('You cannot modify your own access policies.');
        }

        $this->policies->delete($policyId);
        AuditService::log('access.policy.delete', 'staff', 'access_policy', $policyId, $before, null);
    }

    public function previewEffectiveAccess(int $staffId): ?EffectiveAccess
    {
        Gate::authorize('access.policy.view', [], false);
        return ScopeResolver::resolveForUser($staffId);
    }

    /** @return array<int, array{scope_kind:string, subject_id:int, class_id:int, label:string}> */
    private function resolveScopeLabels(array $requests): array
    {
        $resolved = [];
        foreach ($requests as $req) {
            $kind = (string)($req['scope_kind'] ?? 'all');
            $subId = (int)($req['subject_id'] ?? 0);
            $clsId = (int)($req['class_id'] ?? 0);

            if ($kind === 'all') {
                $resolved[] = ['scope_kind' => 'all', 'subject_id' => 0, 'class_id' => 0, 'label' => 'ALL'];
            } elseif ($kind === 'subject' && $subId > 0) {
                $sub = $this->academics->findSubject($subId);
                if (!$sub) {
                    throw new DomainException("Subject #{$subId} does not exist.");
                }
                $resolved[] = ['scope_kind' => 'subject', 'subject_id' => $subId, 'class_id' => 0, 'label' => $sub['code'] . ' · ' . $sub['name']];
            } elseif ($kind === 'class' && $clsId > 0) {
                $cls = $this->academics->findClass($clsId);
                if (!$cls) {
                    throw new DomainException("Batch #{$clsId} does not exist.");
                }
                $lbl = $cls['name'] . (!empty($cls['division']) ? ' ' . $cls['division'] : '');
                $resolved[] = ['scope_kind' => 'class', 'subject_id' => 0, 'class_id' => $clsId, 'label' => $lbl];
            } elseif ($kind === 'subject_class' && $subId > 0 && $clsId > 0) {
                $sub = $this->academics->findSubject($subId);
                $cls = $this->academics->findClass($clsId);
                if (!$sub || !$cls) {
                    throw new DomainException('Selected subject or batch does not exist.');
                }
                $lbl = $sub['code'] . ' @ ' . $cls['name'] . (!empty($cls['division']) ? ' ' . $cls['division'] : '');
                $resolved[] = ['scope_kind' => 'subject_class', 'subject_id' => $subId, 'class_id' => $clsId, 'label' => $lbl];
            }
        }
        return $resolved;
    }

    /** Returns a matrix preview of permission codes vs compatible scopes */
    public static function compatibilityMatrix(array $permissionRows): array
    {
        $matrix = [];
        foreach ($permissionRows as $p) {
            if ((int)$p['is_admin_only'] === 1) {
                continue;
            }
            $dim = (string)$p['scope_dim'];
            $matrix[] = [
                'id'         => (int)$p['id'],
                'code'       => (string)$p['code'],
                'module'     => (string)$p['module'],
                'label'      => (string)$p['label'],
                'scope_dim'  => $dim,
                'compat_all' => PermissionCatalog::isCompatibleScope($dim, 'all'),
                'compat_sub' => PermissionCatalog::isCompatibleScope($dim, 'subject'),
                'compat_cls' => PermissionCatalog::isCompatibleScope($dim, 'class'),
                'compat_sc'  => PermissionCatalog::isCompatibleScope($dim, 'subject_class'),
            ];
        }
        return $matrix;
    }
}
