<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\AuthService;
use App\Auth\Gate;
use App\Core\Db;
use App\Core\Session;
use App\Repositories\Staff\StaffUserRepository;
use DomainException;
use InvalidArgumentException;

final class StaffService
{
    private StaffUserRepository $repo;

    public function __construct(?StaffUserRepository $repo = null)
    {
        $this->repo = $repo ?? new StaffUserRepository();
    }

    public function listStaff(): array
    {
        Gate::authorize('staff.view', [], false);
        return $this->repo->all();
    }

    public function listRoles(): array
    {
        return $this->repo->roles();
    }

    public function findStaff(int $id): array
    {
        Gate::authorize('staff.view', [], false);
        $staff = $this->repo->findById($id);
        if (!$staff) {
            throw new DomainException('Staff account not found.');
        }
        return $staff;
    }

    /** @return array{staff_id:int, invite_token:string} */
    public function createStaff(array $data, string $actingPassword = ''): array
    {
        Gate::authorize('staff.create', [], false);

        $roleId = (int)($data['role_id'] ?? 0);
        if ($this->isSuperRole($roleId)) {
            $this->reconfirmActingAdminPassword($actingPassword);
        }

        $plainPass = (string)($data['password'] ?? '');
        $mustChange = false;
        if ($plainPass === '') {
            // Invite-based provisioning: random unusable initial secret until invite link is set
            $plainPass = bin2hex(random_bytes(24));
            $mustChange = true;
            $status = 'pending';
        } else {
            if (strlen($plainPass) < 8) {
                throw new InvalidArgumentException('Temporary password must be at least 8 characters.');
            }
            $mustChange = !empty($data['must_change_password']);
            $status = in_array($data['status'] ?? 'active', ['active', 'pending'], true) ? $data['status'] : 'active';
        }

        $staffId = $this->repo->create([
            'staff_code'           => $data['staff_code'],
            'email'                => $data['email'],
            'username'             => $data['username'],
            'password_hash'        => AuthService::hashPassword($plainPass),
            'full_name'            => $data['full_name'],
            'phone'                => $data['phone'] ?? '',
            'role_id'              => $roleId,
            'status'               => $status,
            'must_change_password' => $mustChange,
            'created_by'           => Session::staffId(),
            'designation'          => $data['designation'] ?? '',
            'department_id'        => $data['department_id'] ?? null,
            'qualification'        => $data['qualification'] ?? '',
            'employment_type'      => $data['employment_type'] ?? 'full_time',
            'joined_on'            => $data['joined_on'] ?? date('Y-m-d'),
            'bio'                  => $data['bio'] ?? '',
        ]);

        $token = (new AuthService())->createToken($staffId, 'invite');
        AuditService::log(
            'staff.create',
            'staff',
            'staff_user',
            $staffId,
            null,
            ['staff_code' => $data['staff_code'], 'email' => $data['email'], 'role_id' => $roleId, 'status' => $status]
        );

        return ['staff_id' => $staffId, 'invite_token' => $token];
    }

    public function updateStaff(int $id, array $data, string $actingPassword = ''): void
    {
        Gate::authorize('staff.update', [], false);
        $before = $this->repo->findById($id);
        if (!$before) {
            throw new DomainException('Staff account not found.');
        }

        $newRoleId = (int)($data['role_id'] ?? $before['role_id']);
        // Invariant #3: Nobody can change their own role
        if ($id === Session::staffId() && $newRoleId !== (int)$before['role_id']) {
            throw new DomainException('You cannot change your own access level.');
        }

        // Invariant #2: Promoting to admin requires password re-confirmation
        if ($newRoleId !== (int)$before['role_id'] && $this->isSuperRole($newRoleId)) {
            $this->reconfirmActingAdminPassword($actingPassword);
        }

        $this->repo->update($id, $data);

        AuditService::log(
            'staff.update',
            'staff',
            'staff_user',
            $id,
            ['role_id' => $before['role_id'], 'status' => $before['status'], 'full_name' => $before['full_name']],
            ['role_id' => $newRoleId, 'status' => $data['status'], 'full_name' => $data['full_name']]
        );
    }

    public function softDeleteStaff(int $id): void
    {
        Gate::authorize('staff.delete', [], false);
        if ($id === Session::staffId()) {
            throw new DomainException('You cannot delete your own active account.');
        }
        $before = $this->repo->findById($id);
        if (!$before) {
            throw new DomainException('Staff account not found.');
        }

        $this->repo->softDelete($id);
        AuditService::log(
            'staff.delete',
            'staff',
            'staff_user',
            $id,
            ['email' => $before['email'], 'status' => $before['status'], 'role_id' => $before['role_id']],
            ['status' => 'archived']
        );
    }

    private function isSuperRole(int $roleId): bool
    {
        $stmt = Db::staff()->prepare('SELECT is_super FROM staff_roles WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $roleId]);
        return (int)$stmt->fetchColumn() === 1;
    }

    private function reconfirmActingAdminPassword(string $plain): void
    {
        if ($plain === '') {
            throw new InvalidArgumentException('Re-enter your own password to grant administrator privileges.');
        }
        $stmt = Db::staff()->prepare('SELECT password_hash FROM staff_users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => Session::staffId()]);
        $hash = (string)$stmt->fetchColumn();
        if ($hash === '' || !password_verify($plain, $hash)) {
            throw new InvalidArgumentException('Password confirmation failed.');
        }
    }
}
