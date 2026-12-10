<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\Content\PortalSettingRepository;
use App\Repositories\Staff\OutboxRepository;
use App\Services\AuditService;
use App\Services\IntegrityChecker;
use App\Services\OutboxService;

class SettingsController
{
    public function index(Request $request, Response $response): void
    {
        if (!Gate::allows('settings.manage') && !Gate::allows('outbox.manage') && !Gate::allows('integrity.view')) {
            Gate::authorize('settings.manage', [], false);
        }

        $staffSettings = [];
        foreach (Db::staff()->query('SELECT setting_key, setting_value FROM app_settings')->fetchAll() as $row) {
            $staffSettings[(string)$row['setting_key']] = (string)$row['setting_value'];
        }

        $portalRepo = new PortalSettingRepository();
        $outboxRepo = new OutboxRepository();

        View::render('settings.index', [
            'title'            => 'Portal Settings & System Health',
            'active'           => 'settings',
            'subtitle'         => 'Operational configuration, outbox queue, and cross-DB integrity checks.',
            'attendanceWindow' => $staffSettings['attendance.edit_window_days'] ?? '7',
            'supportEmail'     => $portalRepo->get('support_email', 'support@groott.in'),
            'portalStatus'     => $portalRepo->get('portal_status', 'operational'),
            'bannerNotice'     => $portalRepo->get('banner_notice', ''),
            'canManageSettings'=> Gate::allows('settings.manage'),
            'canManageOutbox'  => Gate::allows('outbox.manage'),
            'canViewIntegrity' => Gate::allows('integrity.view'),
            'outboxStats'      => $outboxRepo->stats(),
            'outboxEvents'     => $outboxRepo->recent(30),
            'integrityReport'  => Gate::allows('integrity.view') ? (new IntegrityChecker())->run() : ['ok' => true, 'issues' => [], 'checked_at' => ''],
            'message'          => (string)(Session::flash('success') ?? ''),
            'error'            => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function update(Request $request, Response $response): void
    {
        Gate::authorize('settings.manage', [], false);
        $windowDays = Validator::intRange($request->post('attendance_edit_window_days', 7), 0, 90);
        $supportEmail = Validator::email($request->post('support_email'));
        $portalStatus = $request->postStr('portal_status');
        $bannerNotice = $request->postStr('banner_notice');

        if ($windowDays === null || $supportEmail === null || !in_array($portalStatus, ['operational', 'maintenance'], true)) {
            Session::flash('error', 'Enter a valid edit window (0-90 days), support email, and portal status.');
            $response->redirect('/settings');
        }

        try {
            Db::staff()->prepare(
                "INSERT INTO app_settings (setting_key, setting_value, updated_by)
                 VALUES ('attendance.edit_window_days', :val, :uid)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)"
            )->execute(['val' => (string)$windowDays, 'uid' => Session::staffId()]);

            $portalRepo = new PortalSettingRepository();
            $portalRepo->save('support_email', $supportEmail);
            $portalRepo->save('portal_status', $portalStatus);
            $portalRepo->save('banner_notice', $bannerNotice);

            AuditService::log('settings.update', 'staff', 'app_settings', null, null, [
                'attendance_edit_window_days' => $windowDays,
                'support_email' => $supportEmail,
                'portal_status' => $portalStatus,
            ]);
            Session::flash('success', 'Settings updated.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'settings update failed', 'Could not update settings.'));
        }
        $response->redirect('/settings');
    }

    public function processOutbox(Request $request, Response $response): void
    {
        Gate::authorize('outbox.manage', [], false);
        $result = (new OutboxService())->processPending(50);
        AuditService::log('outbox.process', 'staff', 'outbox_events', null, null, $result);
        Session::flash('success', "Processed outbox batch: {$result['done']} done, {$result['failed']} deferred/failed.");
        $response->redirect('/settings');
    }

    public function retryOutbox(Request $request, Response $response, string $id): void
    {
        Gate::authorize('outbox.manage', [], false);
        (new OutboxRepository())->retryFailed((int)$id);
        AuditService::log('outbox.retry', 'staff', 'outbox_events', (int)$id);
        Session::flash('success', "Outbox event #{$id} queued for retry.");
        $response->redirect('/settings');
    }
}
