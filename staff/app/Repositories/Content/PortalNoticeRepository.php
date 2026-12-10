<?php
declare(strict_types=1);

namespace App\Repositories\Content;

use App\Core\Db;

class PortalNoticeRepository
{
    public const CATEGORIES = ['Academic', 'Exam', 'Event', 'System', 'Placement', 'General'];

    public function all(): array
    {
        return Db::content()->query('SELECT * FROM portal_notices ORDER BY created_at DESC')->fetchAll();
    }

    public function count(): int
    {
        return (int)Db::content()->query('SELECT COUNT(*) FROM portal_notices')->fetchColumn();
    }

    public function create(string $title, string $category, string $content, bool $isUrgent, string $publishedBy): int
    {
        $pdo = Db::content();
        $pdo->prepare(
            'INSERT INTO portal_notices (title, category, content, is_urgent, published_by)
             VALUES (:t, :c, :body, :urg, :pub)'
        )->execute([
            't'    => $title,
            'c'    => $category,
            'body' => $content,
            'urg'  => $isUrgent ? 1 : 0,
            'pub'  => $publishedBy,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public function delete(int $id): void
    {
        Db::content()->prepare('DELETE FROM portal_notices WHERE id = :id')->execute(['id' => $id]);
    }
}
