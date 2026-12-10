<?php
declare(strict_types=1);

namespace App\Repositories\Staff;

use App\Core\Db;

class OutboxRepository
{
    public function enqueue(string $event, array $payload, string $targetDb = 'student'): int
    {
        $stmt = Db::staff()->prepare(
            "INSERT INTO outbox_events (event, payload, target_db, status, attempts, available_at)
             VALUES (:event, :payload, :target_db, 'pending', 0, UTC_TIMESTAMP())"
        );
        $stmt->execute([
            'event'     => $event,
            'payload'   => json_encode($payload),
            'target_db' => in_array($targetDb, ['staff', 'student', 'content'], true) ? $targetDb : 'student',
        ]);
        return (int)Db::staff()->lastInsertId();
    }

    public function stats(): array
    {
        $rows = Db::staff()->query('SELECT status, COUNT(*) AS cnt FROM outbox_events GROUP BY status')->fetchAll();
        $out = ['pending' => 0, 'processing' => 0, 'done' => 0, 'failed' => 0];
        foreach ($rows as $r) {
            $out[(string)$r['status']] = (int)$r['cnt'];
        }
        return $out;
    }

    public function recent(int $limit = 40): array
    {
        $limit = max(1, min(200, $limit));
        return Db::staff()->query("SELECT * FROM outbox_events ORDER BY id DESC LIMIT {$limit}")->fetchAll();
    }

    public function fetchPending(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        return Db::staff()->query(
            "SELECT * FROM outbox_events
             WHERE status = 'pending' AND available_at <= UTC_TIMESTAMP()
             ORDER BY id ASC LIMIT {$limit}"
        )->fetchAll();
    }

    public function markDone(int $id): void
    {
        Db::staff()->prepare(
            "UPDATE outbox_events SET status = 'done', processed_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = :id"
        )->execute(['id' => $id]);
    }

    public function markRetryOrFail(int $id, int $attempts, string $error, int $maxAttempts = 8): void
    {
        $newAttempts = $attempts + 1;
        if ($newAttempts >= $maxAttempts) {
            Db::staff()->prepare(
                "UPDATE outbox_events SET status = 'failed', attempts = :att, last_error = :err WHERE id = :id"
            )->execute(['id' => $id, 'att' => $newAttempts, 'err' => substr($error, 0, 500)]);
            return;
        }
        $delay = 30 * (2 ** min(6, $attempts));
        Db::staff()->prepare(
            "UPDATE outbox_events
             SET status = 'pending', attempts = :att, last_error = :err,
                 available_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL {$delay} SECOND)
             WHERE id = :id"
        )->execute(['id' => $id, 'att' => $newAttempts, 'err' => substr($error, 0, 500)]);
    }

    public function retryFailed(int $id): void
    {
        Db::staff()->prepare(
            "UPDATE outbox_events SET status = 'pending', attempts = 0, available_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = :id"
        )->execute(['id' => $id]);
    }
}
