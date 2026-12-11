<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\Logger;
use SessionHandlerInterface;

final class DbSessionHandler implements SessionHandlerInterface
{
    private ?int $currentUserId = null;

    public function setUserId(?int $userId): void
    {
        $this->currentUserId = $userId;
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
            $stmt = Db::student()->prepare('SELECT data FROM sessions WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            return $row ? (string)$row['data'] : '';
        } catch (\Throwable $e) {
            Logger::error('session.read_failed', ['error' => $e->getMessage()]);
            error_log('Student session read failed: ' . $e->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $userId = $this->currentUserId ?? ($_SESSION['user_id'] ?? null);
            $userId = $userId !== null ? (int)$userId : null;
            $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

            Db::student()->prepare(
                'INSERT INTO sessions (id, user_id, data, ip_address, user_agent, last_activity)
                 VALUES (:id, :user_id, :data, :ip, :ua, :last_activity)
                 ON DUPLICATE KEY UPDATE
                   user_id = VALUES(user_id),
                   data = VALUES(data),
                   ip_address = VALUES(ip_address),
                   user_agent = VALUES(user_agent),
                   last_activity = VALUES(last_activity)'
            )->execute([
                'id'            => $id,
                'user_id'       => $userId,
                'data'          => $data,
                'ip'            => $ip,
                'ua'            => $ua,
                'last_activity' => time(),
            ]);
            return true;
        } catch (\Throwable $e) {
            Logger::error('session.write_failed', ['error' => $e->getMessage()]);
            error_log('Student session write failed: ' . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            Db::student()->prepare('DELETE FROM sessions WHERE id = :id')->execute(['id' => $id]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $cutoff = time() - $max_lifetime;
            $stmt = Db::student()->prepare('DELETE FROM sessions WHERE last_activity < :cutoff');
            $stmt->execute(['cutoff' => $cutoff]);
            return $stmt->rowCount();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
