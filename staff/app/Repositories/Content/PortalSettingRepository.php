<?php
declare(strict_types=1);

namespace App\Repositories\Content;

use App\Core\Db;

class PortalSettingRepository
{
    public function get(string $key, string $default = ''): string
    {
        $stmt = Db::content()->prepare('SELECT setting_value FROM portal_settings WHERE setting_key = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $val = $stmt->fetchColumn();
        return $val === false ? $default : (string)$val;
    }

    public function save(string $key, string $value): void
    {
        Db::content()->prepare(
            'INSERT INTO portal_settings (setting_key, setting_value)
             VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        )->execute(['k' => $key, 'v' => $value]);
    }
}
