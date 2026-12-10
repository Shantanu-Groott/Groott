<?php
declare(strict_types=1);

namespace App\Repositories\Student;

use App\Auth\ScopeFilter;
use App\Core\Db;

class CertificateRepository
{
    public function allScoped(ScopeFilter $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }
        $params = [];
        $where = $scope->isAll() ? '' : 'WHERE ' . $scope->toSql('c.subject_id', 'st.class_id', 'subject_class', $params);
        $stmt = Db::student()->prepare(
            "SELECT c.*, st.roll_no, st.class_id, u.full_name AS student_name,
                    sub.code AS subject_code, sub.name AS subject_name
             FROM certificates c
             JOIN students st ON st.id = c.student_id
             JOIN users u ON u.id = st.user_id
             LEFT JOIN subjects sub ON sub.id = c.subject_id
             {$where}
             ORDER BY c.issued_on DESC, c.id DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function issue(array $data): int
    {
        $pdo = Db::student();
        $code = strtoupper(trim((string)($data['cert_code'] ?? '')));
        if ($code === '') {
            $code = 'KLVT-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        }

        $pdo->prepare(
            "INSERT INTO certificates (student_id, subject_id, title, description, category, cert_code, issued_on, issued_by, status)
             VALUES (:sid, :subid, :title, :desc, :cat, :code, :issued_on, :issued_by, 'active')"
        )->execute([
            'sid'       => (int)$data['student_id'],
            'subid'     => !empty($data['subject_id']) ? (int)$data['subject_id'] : null,
            'title'     => trim((string)$data['title']),
            'desc'      => trim((string)($data['description'] ?? '')),
            'cat'       => in_array($data['category'] ?? 'course', ['course', 'event', 'others'], true) ? $data['category'] : 'course',
            'code'      => mb_substr($code, 0, 64),
            'issued_on' => !empty($data['issued_on']) ? (string)$data['issued_on'] : date('Y-m-d'),
            'issued_by' => mb_substr(!empty($data['issued_by']) ? (string)$data['issued_by'] : 'Academic Dean', 0, 120),
        ]);
        return (int)$pdo->lastInsertId();
    }

    public function setStatus(int $id, string $status): void
    {
        $st = $status === 'revoked' ? 'revoked' : 'active';
        Db::student()->prepare('UPDATE certificates SET status = :st WHERE id = :id')
            ->execute(['st' => $st, 'id' => $id]);
    }
}
