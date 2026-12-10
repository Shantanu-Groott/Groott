<?php
declare(strict_types=1);

namespace App\Repositories\Staff;

use App\Core\Db;
use App\Core\Session;
use DomainException;

class StaffUserRepository
{
    public function all(): array
    {
        return Db::staff()->query(
            'SELECT u.id, u.staff_code, u.email, u.username, u.full_name, u.phone,
                    u.role_id, u.status, u.must_change_password, u.last_login_at,
                    u.access_version, u.created_at,
                    r.code AS role_code, r.is_super,
                    p.designation, p.department_id, p.employment_type, p.joined_on
             FROM staff_users u
             JOIN staff_roles r ON r.id = u.role_id
             LEFT JOIN staff_profiles p ON p.staff_id = u.id
             WHERE u.deleted_at IS NULL
             ORDER BY u.id DESC'
        )->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = Db::staff()->prepare(
            'SELECT u.*, r.code AS role_code, r.is_super,
                    p.designation, p.department_id, p.qualification, p.employment_type, p.joined_on, p.bio
             FROM staff_users u
             JOIN staff_roles r ON r.id = u.role_id
             LEFT JOIN staff_profiles p ON p.staff_id = u.id
             WHERE u.id = :id AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function roles(): array
    {
        return Db::staff()->query('SELECT id, code, name, description, is_super FROM staff_roles ORDER BY id ASC')->fetchAll();
    }

    public function permissions(): array
    {
        return Db::staff()->query('SELECT id, code, module, label, scope_dim, is_admin_only FROM permissions ORDER BY sort_order ASC, id ASC')->fetchAll();
    }

    public function create(array $data): int
    {
        $pdo = Db::staff();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO staff_users
                    (staff_code, email, username, password_hash, full_name, phone, role_id, status, must_change_password, created_by)
                 VALUES
                    (:staff_code, :email, :username, :password_hash, :full_name, :phone, :role_id, :status, :must_change_password, :created_by)'
            );
            $stmt->execute([
                'staff_code'           => strtoupper(trim((string)$data['staff_code'])),
                'email'                => strtolower(trim((string)$data['email'])),
                'username'             => strtolower(trim((string)$data['username'])),
                'password_hash'        => (string)$data['password_hash'],
                'full_name'            => trim((string)$data['full_name']),
                'phone'                => ($data['phone'] ?? '') !== '' ? trim((string)$data['phone']) : null,
                'role_id'              => (int)$data['role_id'],
                'status'               => (string)($data['status'] ?? 'pending'),
                'must_change_password' => !empty($data['must_change_password']) ? 1 : 0,
                'created_by'           => $data['created_by'] ?? null,
            ]);
            $staffId = (int)$pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO staff_profiles (staff_id, designation, department_id, qualification, employment_type, joined_on, bio)
                 VALUES (:staff_id, :designation, :department_id, :qualification, :employment_type, :joined_on, :bio)'
            )->execute([
                'staff_id'        => $staffId,
                'designation'     => trim((string)($data['designation'] ?? '')),
                'department_id'   => !empty($data['department_id']) ? (int)$data['department_id'] : null,
                'qualification'   => trim((string)($data['qualification'] ?? '')),
                'employment_type' => (string)($data['employment_type'] ?? 'full_time'),
                'joined_on'       => !empty($data['joined_on']) ? (string)$data['joined_on'] : date('Y-m-d'),
                'bio'             => ($data['bio'] ?? '') !== '' ? trim((string)$data['bio']) : null,
            ]);

            $pdo->commit();
            return $staffId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update(int $id, array $data): void
    {
        $pdo = Db::staff();
        $pdo->beginTransaction();
        try {
            $existing = $this->lockUserRow($pdo, $id);
            $newRoleId = (int)$data['role_id'];
            $newStatus = (string)$data['status'];

            $this->assertNotRemovingLastActiveAdmin($pdo, $existing, $newRoleId, $newStatus);

            $pdo->prepare(
                'UPDATE staff_users
                 SET staff_code = :staff_code,
                     email = :email,
                     username = :username,
                     full_name = :full_name,
                     phone = :phone,
                     role_id = :role_id,
                     status = :status,
                     access_version = access_version + 1
                 WHERE id = :id'
            )->execute([
                'id'         => $id,
                'staff_code' => strtoupper(trim((string)$data['staff_code'])),
                'email'      => strtolower(trim((string)$data['email'])),
                'username'   => strtolower(trim((string)$data['username'])),
                'full_name'  => trim((string)$data['full_name']),
                'phone'      => ($data['phone'] ?? '') !== '' ? trim((string)$data['phone']) : null,
                'role_id'    => $newRoleId,
                'status'     => $newStatus,
            ]);

            $pdo->prepare(
                'INSERT INTO staff_profiles (staff_id, designation, department_id, qualification, employment_type, joined_on, bio)
                 VALUES (:staff_id, :designation, :department_id, :qualification, :employment_type, :joined_on, :bio)
                 ON DUPLICATE KEY UPDATE
                   designation = VALUES(designation),
                   department_id = VALUES(department_id),
                   qualification = VALUES(qualification),
                   employment_type = VALUES(employment_type),
                   joined_on = VALUES(joined_on),
                   bio = VALUES(bio)'
            )->execute([
                'staff_id'        => $id,
                'designation'     => trim((string)($data['designation'] ?? '')),
                'department_id'   => !empty($data['department_id']) ? (int)$data['department_id'] : null,
                'qualification'   => trim((string)($data['qualification'] ?? '')),
                'employment_type' => (string)($data['employment_type'] ?? 'full_time'),
                'joined_on'       => !empty($data['joined_on']) ? (string)$data['joined_on'] : null,
                'bio'             => ($data['bio'] ?? '') !== '' ? trim((string)$data['bio']) : null,
            ]);

            if ($newStatus !== 'active') {
                Session::destroyAllForStaff($id);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function softDelete(int $id): void
    {
        $pdo = Db::staff();
        $pdo->beginTransaction();
        try {
            $existing = $this->lockUserRow($pdo, $id);
            $this->assertNotRemovingLastActiveAdmin($pdo, $existing, (int)$existing['role_id'], 'archived');

            $suffix = '#deleted#' . $id;
            $pdo->prepare(
                "UPDATE staff_users
                 SET status = 'archived',
                     deleted_at = UTC_TIMESTAMP(),
                     email = CONCAT(LEFT(email, 170), :suf1),
                     username = CONCAT(LEFT(username, 40), :suf2),
                     staff_code = CONCAT(LEFT(staff_code, 16), :suf3),
                     access_version = access_version + 1
                 WHERE id = :id"
            )->execute([
                'id'   => $id,
                'suf1' => $suffix,
                'suf2' => $suffix,
                'suf3' => $suffix,
            ]);

            Session::destroyAllForStaff($id);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function bumpAccessVersion(int $id): void
    {
        Db::staff()->prepare('UPDATE staff_users SET access_version = access_version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    private function lockUserRow(\PDO $pdo, int $id): array
    {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.role_id, u.status, r.is_super
             FROM staff_users u
             JOIN staff_roles r ON r.id = u.role_id
             WHERE u.id = :id AND u.deleted_at IS NULL
             FOR UPDATE'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new DomainException('Staff account not found.');
        }
        return $row;
    }

    /** Section 5.6 invariant #2: at least one active admin must always remain. */
    private function assertNotRemovingLastActiveAdmin(\PDO $pdo, array $existing, int $newRoleId, string $newStatus): void
    {
        if ((int)$existing['is_super'] !== 1 || $existing['status'] !== 'active') {
            return;
        }

        $roleStmt = $pdo->prepare('SELECT is_super FROM staff_roles WHERE id = :rid LIMIT 1');
        $roleStmt->execute(['rid' => $newRoleId]);
        $targetIsSuper = (int)$roleStmt->fetchColumn() === 1;

        if ($targetIsSuper && $newStatus === 'active') {
            return;
        }

        $adminRows = $pdo->query(
            "SELECT u.id
             FROM staff_users u
             JOIN staff_roles r ON r.id = u.role_id
             WHERE r.is_super = 1 AND u.status = 'active' AND u.deleted_at IS NULL
             FOR UPDATE"
        )->fetchAll(\PDO::FETCH_COLUMN);

        if (count($adminRows) <= 1) {
            throw new DomainException('At least one active admin must remain in the system.');
        }
    }
}
