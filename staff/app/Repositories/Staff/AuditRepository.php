<?php
declare(strict_types=1);

namespace App\Repositories\Staff;

use App\Core\Db;

class AuditRepository
{
    public function recent(int $limit = 100, string $actionFilter = ''): array
    {
        $limit = max(1, min(500, $limit));
        $sql = 'SELECT * FROM audit_logs';
        $params = [];
        if ($actionFilter !== '') {
            $sql .= ' WHERE action LIKE :act';
            $params['act'] = '%' . $actionFilter . '%';
        }
        $sql .= " ORDER BY id DESC LIMIT {$limit}";
        $stmt = Db::staff()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
