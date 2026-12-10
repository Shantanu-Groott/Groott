<?php
declare(strict_types=1);

namespace App\Core;

use SessionHandlerInterface;

final class DbSessionHandler implements SessionHandlerInterface
{
    private ?int $currentStaffId = null;

    public function setStaffId(?int $staffId): void
    {
        $this->currentStaffId = $staffId;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = Db::staff()->prepare('SELECT data FROM sessions WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            return $row ? (string)$row['data'] : '';
        } catch (\Throwable $e) {
            error_log('Session read failed: ' . $e->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $staffId = $this->currentStaffId ?? ($_SESSION['staff_id'] ?? null);
            $staffId = $staffId !== null ? (int)$staffId : null;
            $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

            Db::staff()->prepare(
                'INSERT INTO sessions (id, staff_id, data, ip_address, user_agent, last_activity)
                 VALUES (:id, :staff_id, :data, :ip, :ua, :last_activity)
                 ON DUPLICATE KEY UPDATE
                   staff_id = VALUES(staff_id),
                   data = VALUES(data),
                   ip_address = VALUES(ip_address),
                   user_agent = VALUES(user_agent),
                   last_activity = VALUES(last_activity)'
            )->execute([
                'id'            => $id,
                'staff_id'      => $staffId,
                'data'          => $data,
                'ip'            => $ip,
                'ua'            => $ua,
                'last_activity' => time(),
            ]);
            return true;
        } catch (\Throwable $e) {
            error_log('Session write failed: ' . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            Db::staff()->prepare('DELETE FROM sessions WHERE id = :id')->execute(['id' => $id]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $cutoff = time() - $max_lifetime;
            $stmt = Db::staff()->prepare('DELETE FROM sessions WHERE last_activity < :cutoff');
            $stmt->execute(['cutoff' => $cutoff]);
            return $stmt->rowCount();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
