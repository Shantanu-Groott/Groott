<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Auth\ScopeFilter;
use App\Core\Db;
use InvalidArgumentException;

class StudentRepository
{
    public function allScoped(ScopeFilter $scope, bool $includeSensitive = false): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $pdo = Db::student();
        $sensitiveCols = $includeSensitive
            ? ', s.dob, s.guardian_name, s.guardian_phone'
            : '';

        $params = [];
        $where = '';
        if (!$scope->isAll()) {
            $subWhere = $scope->toSql('se.subject_id', 's.class_id', 'subject_class', $params);
            $where = "WHERE EXISTS (
                SELECT 1 FROM student_enrollments se
                WHERE se.student_id = s.id AND se.status = 'enrolled' AND {$subWhere}
            )";
        }

        $stmt = $pdo->prepare(
            "SELECT s.id, s.user_id, s.roll_no, s.class_id, s.track_enrolled, s.admitted_on{$sensitiveCols},
                    u.full_name AS name, u.email, u.username, u.phone, u.status AS account_status,
                    c.name AS class_name, c.division
             FROM students s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN classes c ON c.id = s.class_id
             {$where}
             ORDER BY s.id DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findRaw(int $id): ?array
    {
        $stmt = Db::student()->prepare('SELECT * FROM students WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function find(int $id, bool $includeSensitive = false): ?array
    {
        $sensitiveCols = $includeSensitive
            ? ', s.dob, s.guardian_name, s.guardian_phone, s.bio, s.github_url, s.linkedin_url'
            : '';

        $stmt = Db::student()->prepare(
            "SELECT s.id, s.user_id, s.roll_no, s.class_id, s.track_enrolled, s.admitted_on{$sensitiveCols},
                    u.full_name AS name, u.email, u.username, u.phone, u.status AS account_status,
                    c.name AS class_name, c.division
             FROM students s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE s.id = :id LIMIT 1"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int, array{subject_id:int, class_id:int}> */
    public function enrollmentContexts(int $studentId): array
    {
        $stmt = Db::student()->prepare(
            "SELECT se.subject_id, s.class_id
             FROM student_enrollments se
             JOIN students s ON s.id = se.student_id
             WHERE se.student_id = :sid AND se.status = 'enrolled'"
        );
        $stmt->execute(['sid' => $studentId]);
        return array_map(static fn(array $r): array => [
            'subject_id' => (int)$r['subject_id'],
            'class_id'   => (int)$r['class_id'],
        ], $stmt->fetchAll());
    }

    public function create(array $data): int
    {
        $pdo = Db::student();
        $pdo->beginTransaction();
        try {
            $usernameBase = strtolower(preg_replace('/[^a-z0-9]+/i', '', explode('@', (string)$data['email'])[0]) ?: 'student');
            $username = substr($usernameBase, 0, 50) . '_' . substr(bin2hex(random_bytes(3)), 0, 4);

            $pdo->prepare(
                'INSERT INTO users (username, email, full_name, phone, password_hash, status, must_change_password)
                 VALUES (:username, :email, :full_name, :phone, :password_hash, :status, 1)'
            )->execute([
                'username'      => $username,
                'email'         => strtolower(trim((string)$data['email'])),
                'full_name'     => trim((string)$data['name']),
                'phone'         => ($data['phone'] ?? '') !== '' ? trim((string)$data['phone']) : null,
                'password_hash' => password_hash((string)$data['password'], PASSWORD_DEFAULT),
                'status'        => in_array($data['account_status'] ?? 'active', ['active', 'suspended', 'pending'], true) ? $data['account_status'] : 'active',
            ]);
            $userId = (int)$pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO students (user_id, roll_no, class_id, dob, guardian_name, guardian_phone, track_enrolled, admitted_on)
                 VALUES (:user_id, :roll_no, :class_id, :dob, :g_name, :g_phone, :track, :admitted)'
            )->execute([
                'user_id'  => $userId,
                'roll_no'  => trim((string)$data['roll_no']),
                'class_id' => (int)$data['class_id'],
                'dob'      => !empty($data['dob']) ? $data['dob'] : null,
                'g_name'   => ($data['guardian_name'] ?? '') !== '' ? trim((string)$data['guardian_name']) : null,
                'g_phone'  => ($data['guardian_phone'] ?? '') !== '' ? trim((string)$data['guardian_phone']) : null,
                'track'    => ($data['track_enrolled'] ?? '') !== '' ? trim((string)$data['track_enrolled']) : 'Cybersecurity',
                'admitted' => !empty($data['admitted_on']) ? $data['admitted_on'] : date('Y-m-d'),
            ]);
            $studentId = (int)$pdo->lastInsertId();

            if (!empty($data['subject_id'])) {
                $pdo->prepare(
                    "INSERT IGNORE INTO student_enrollments (student_id, subject_id, status, progress_pct)
                     VALUES (:sid, :subid, 'enrolled', 0)"
                )->execute(['sid' => $studentId, 'subid' => (int)$data['subject_id']]);
            }

            $pdo->commit();
            return $studentId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update(int $id, array $data): void
    {
        $pdo = Db::student();
        $existing = $this->find($id, true);
        if (!$existing) {
            throw new InvalidArgumentException('Student not found.');
        }

        $pdo->beginTransaction();
        try {
            $uFields = ['full_name = :full_name', 'email = :email', 'phone = :phone', 'status = :status'];
            $uParams = [
                'id'        => (int)$existing['user_id'],
                'full_name' => trim((string)$data['name']),
                'email'     => strtolower(trim((string)$data['email'])),
                'phone'     => ($data['phone'] ?? '') !== '' ? trim((string)$data['phone']) : null,
                'status'    => in_array($data['account_status'] ?? 'active', ['active', 'suspended', 'pending'], true) ? $data['account_status'] : 'active',
            ];
            if (!empty($data['password'])) {
                $uFields[] = 'password_hash = :password_hash';
                $uParams['password_hash'] = password_hash((string)$data['password'], PASSWORD_DEFAULT);
            }
            $pdo->prepare('UPDATE users SET ' . implode(', ', $uFields) . ' WHERE id = :id')->execute($uParams);

            $pdo->prepare(
                'UPDATE students
                 SET roll_no = :roll_no, class_id = :class_id, track_enrolled = :track,
                     dob = :dob, guardian_name = :g_name, guardian_phone = :g_phone
                 WHERE id = :id'
            )->execute([
                'id'       => $id,
                'roll_no'  => trim((string)$data['roll_no']),
                'class_id' => (int)$data['class_id'],
                'track'    => ($data['track_enrolled'] ?? '') !== '' ? trim((string)$data['track_enrolled']) : 'Cybersecurity',
                'dob'      => !empty($data['dob']) ? $data['dob'] : null,
                'g_name'   => ($data['guardian_name'] ?? '') !== '' ? trim((string)$data['guardian_name']) : null,
                'g_phone'  => ($data['guardian_phone'] ?? '') !== '' ? trim((string)$data['guardian_phone']) : null,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function archive(int $id): void
    {
        $pdo = Db::student();
        $existing = $this->find($id, false);
        if (!$existing) {
            throw new InvalidArgumentException('Student not found.');
        }
        $userId = (int)$existing['user_id'];
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE users SET status = 'suspended' WHERE id = :uid")->execute(['uid' => $userId]);
            $pdo->prepare('DELETE FROM sessions WHERE user_id = :uid')->execute(['uid' => $userId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
