<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Db;
use App\Core\Exceptions\HttpException;
use App\Core\Session;
use App\Services\AuditService;

final class Gate
{
    private static ?EffectiveAccess $cached = null;

    /** Ordered module landing routes for navigation & post-login landing */
    public const NAV_ROUTES = [
        'dashboard.view'     => '/',
        'students.view'      => '/students',
        'attendance.view'    => '/attendance',
        'lectures.view'      => '/lectures',
        'exams.view'         => '/exams',
        'marks.view'         => '/exams',
        'assignments.view'   => '/assignments',
        'curriculum.view'    => '/curriculum',
        'academics.view'     => '/academics',
        'announcements.view' => '/notices',
        'career.view'        => '/openings',
        'fees.view'          => '/fees',
        'certificates.view'  => '/certificates',
        'reports.attendance' => '/reports',
        'reports.academic'   => '/reports',
        'staff.view'         => '/staff',
        'access.policy.view' => '/access',
        'audit.view'         => '/audit',
        'settings.manage'    => '/settings',
    ];

    public static function setEffectiveAccess(?EffectiveAccess $access): void
    {
        self::$cached = $access;
    }

    public static function reset(): void
    {
        self::$cached = null;
    }

    public static function current(): ?EffectiveAccess
    {
        if (self::$cached !== null) {
            return self::$cached;
        }
        if (!Session::isAuthenticated()) {
            return null;
        }

        $staffId = Session::staffId();
        $sessData = Session::get('_effective_access');
        if (is_array($sessData) && (int)($sessData['staff_id'] ?? 0) === $staffId) {
            try {
                $stmt = Db::staff()->prepare('SELECT status, deleted_at, access_version FROM staff_users WHERE id = :id LIMIT 1');
                $stmt->execute(['id' => $staffId]);
                $row = $stmt->fetch();
                if (!$row || $row['status'] !== 'active' || $row['deleted_at'] !== null) {
                    return null;
                }
                if ((int)$row['access_version'] === (int)($sessData['v'] ?? -1) && (int)($sessData['expires_at'] ?? 0) >= time()) {
                    self::$cached = EffectiveAccess::fromArray($sessData);
                    return self::$cached;
                }
            } catch (\Throwable $e) {
                error_log('Access version check failed: ' . $e->getMessage());
            }
        }

        $resolved = ScopeResolver::resolveForUser($staffId);
        if ($resolved === null) {
            return null;
        }
        Session::set('_effective_access', $resolved->toArray());
        self::$cached = $resolved;
        return self::$cached;
    }

    public static function allows(string $permission, array $context = []): bool
    {
        $access = self::current();
        if ($access === null) {
            return false;
        }
        if ($access->isSuper) {
            return true;
        }
        if (!$access->hasPermission($permission)) {
            return false;
        }
        $dim = PermissionCatalog::scopeDimension($permission);
        if ($dim === 'none' || $context === []) {
            return true;
        }
        return $access->scopeFor($permission)->matches($context, $dim);
    }

    public static function authorize(string $permission, array $context = [], bool $asNotFound = true): void
    {
        if (self::allows($permission, $context)) {
            return;
        }

        AuditService::log(
            'access.denied',
            'staff',
            'permission',
            null,
            null,
            null,
            ['permission' => $permission, 'context' => $context]
        );

        throw new HttpException(
            $asNotFound ? 404 : 403,
            $asNotFound ? 'Record not found.' : 'You do not have permission to access this feature.'
        );
    }

    public static function scopeFor(string $permission): ScopeFilter
    {
        $access = self::current();
        if ($access === null) {
            return ScopeFilter::none();
        }
        return $access->scopeFor($permission);
    }

    public static function isSuper(): bool
    {
        $access = self::current();
        return $access !== null && $access->isSuper;
    }

    public static function firstAllowedPath(): ?string
    {
        foreach (self::NAV_ROUTES as $perm => $path) {
            if (self::allows($perm)) {
                return $path;
            }
        }
        return null;
    }
}
