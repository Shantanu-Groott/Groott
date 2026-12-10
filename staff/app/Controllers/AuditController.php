<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\View;
use App\Repositories\Staff\AuditRepository;
use App\Core\Response;

class AuditController
{
    public function index(Request $request, Response $response): void
    {
        Gate::authorize('audit.view', [], false);
        $actionFilter = $request->getStr('action');
        $logs = (new AuditRepository())->recent(120, $actionFilter);

        View::render('audit.index', [
            'title'        => 'Audit Logs',
            'active'       => 'audit',
            'subtitle'     => 'Immutable operational, security, and cross-database access trail.',
            'logs'         => $logs,
            'actionFilter' => $actionFilter,
        ], 'app');
    }
}
