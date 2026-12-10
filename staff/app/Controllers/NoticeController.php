<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\Content\PortalNoticeRepository;
use App\Services\AuditService;

class NoticeController
{
    public function index(Request $request, Response $response): void
    {
        $repo = new PortalNoticeRepository();
        View::render('notices.index', [
            'title'      => 'Notices & Announcements',
            'active'     => 'notices',
            'subtitle'   => 'Broadcast student portal announcements.',
            'notices'    => $repo->all(),
            'categories' => PortalNoticeRepository::CATEGORIES,
            'canPublish' => Gate::allows('announcements.publish'),
            'message'    => (string)(Session::flash('success') ?? ''),
            'error'      => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function store(Request $request, Response $response): void
    {
        Gate::authorize('announcements.publish', [], false);
        $title = $request->postStr('title');
        $category = $request->postStr('category');
        $content = $request->postStr('content');
        $isUrgent = $request->post('is_urgent') === '1';

        if (!in_array($category, PortalNoticeRepository::CATEGORIES, true)) {
            $category = 'General';
        }
        if ($title === '' || $content === '') {
            Session::flash('error', 'Notice title and content are required.');
            $response->redirect('/notices');
        }

        try {
            $id = (new PortalNoticeRepository())->create($title, $category, $content, $isUrgent, Session::staffName());
            AuditService::log('notice.publish', 'content', 'portal_notice', $id, null, [
                'title' => $title,
                'category' => $category,
                'is_urgent' => $isUrgent,
            ]);
            Session::flash('success', 'Notice published.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'notice create failed', 'Could not publish notice.'));
        }
        $response->redirect('/notices');
    }

    public function delete(Request $request, Response $response, string $id): void
    {
        Gate::authorize('announcements.publish', [], false);
        try {
            (new PortalNoticeRepository())->delete((int)$id);
            AuditService::log('notice.delete', 'content', 'portal_notice', (int)$id);
            Session::flash('success', 'Notice deleted.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'notice delete failed', 'Could not delete notice.'));
        }
        $response->redirect('/notices');
    }
}
