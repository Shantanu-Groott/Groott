<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;

final class Can
{
    public static function require(string $permission, bool $redirectHomeOnGet = false): callable
    {
        return static function (Request $request, Response $response) use ($permission, $redirectHomeOnGet): void {
            if (Gate::allows($permission)) {
                return;
            }
            if ($redirectHomeOnGet && $request->getMethod() === 'GET') {
                $fallback = Gate::firstAllowedPath();
                if ($fallback !== null && $fallback !== '/') {
                    $response->redirect($fallback);
                }
            }
            Gate::authorize($permission, [], false);
        };
    }

    /** @param array<int, string> $permissions */
    public static function requireAny(array $permissions, bool $redirectHomeOnGet = false): callable
    {
        return static function (Request $request, Response $response) use ($permissions, $redirectHomeOnGet): void {
            foreach ($permissions as $perm) {
                if (Gate::allows($perm)) {
                    return;
                }
            }
            if ($redirectHomeOnGet && $request->getMethod() === 'GET') {
                $fallback = Gate::firstAllowedPath();
                if ($fallback !== null) {
                    $response->redirect($fallback);
                }
            }
            Gate::authorize($permissions[0] ?? 'dashboard.view', [], false);
        };
    }
}
