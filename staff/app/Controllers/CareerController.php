<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\Content\CareerRepository;
use App\Services\AuditService;

class CareerController
{
    public function openings(Request $request, Response $response): void
    {
        Gate::authorize('career.view', [], false);
        $repo = new CareerRepository();
        View::render('openings.index', [
            'title'        => 'Job & Internship Openings',
            'active'       => 'openings',
            'subtitle'     => 'Placement roles and internship tracks visible to students.',
            'openings'     => $repo->openings(),
            'applications' => $repo->jobApplications(),
            'canManage'    => Gate::allows('career.manage'),
            'message'      => (string)(Session::flash('success') ?? ''),
            'error'        => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function storeOpening(Request $request, Response $response): void
    {
        Gate::authorize('career.manage', [], false);
        $company = $request->postStr('company_name');
        $title = $request->postStr('title');
        $applyUrl = Validator::urlOrEmpty($request->post('application_url'));
        $applyEmail = $request->postStr('application_email');
        if ($applyEmail !== '' && Validator::email($applyEmail) === null) {
            $applyEmail = null;
        }
        if ($company === '' || $title === '' || $applyUrl === null) {
            Session::flash('error', 'Company name, role title, and valid URL are required.');
            $response->redirect('/openings');
        }

        try {
            $id = (new CareerRepository())->createOpening([
                'company_name'      => $company,
                'title'             => $title,
                'course_codes'      => $request->postStr('course_codes') ?: 'CYB-401',
                'employment_type'   => $request->postStr('employment_type') ?: 'Full-time',
                'location'          => $request->postStr('location') ?: 'Remote',
                'description'       => $request->postStr('description'),
                'skills'            => $request->postStr('skills'),
                'application_url'   => $applyUrl,
                'application_email' => $applyEmail ?? '',
                'deadline'          => Validator::dateYmd($request->post('deadline')),
            ]);
            AuditService::log('career.opening.create', 'content', 'career_opening', $id, null, ['company' => $company, 'title' => $title]);
            Session::flash('success', 'Opening posted.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'opening create failed', 'Could not post opening.'));
        }
        $response->redirect('/openings');
    }

    public function deleteOpening(Request $request, Response $response, string $id): void
    {
        Gate::authorize('career.manage', [], false);
        try {
            (new CareerRepository())->deleteOpening((int)$id);
            AuditService::log('career.opening.delete', 'content', 'career_opening', (int)$id);
            Session::flash('success', 'Opening removed.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'opening delete failed', 'Could not delete opening.'));
        }
        $response->redirect('/openings');
    }

    public function updateOpeningApplication(Request $request, Response $response, string $id): void
    {
        Gate::authorize('career.manage', [], false);
        $status = $request->postStr('status');
        try {
            (new CareerRepository())->updateJobApplicationStatus((int)$id, $status);
            AuditService::log('career.opening.application.update', 'student', 'job_application', (int)$id, null, ['status' => $status]);
            Session::flash('success', 'Applicant status updated.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'opening application update failed', $e->getMessage()));
        }
        $response->redirect('/openings');
    }

    public function projects(Request $request, Response $response): void
    {
        Gate::authorize('career.view', [], false);
        $repo = new CareerRepository();
        View::render('projects.index', [
            'title'        => 'Company Projects',
            'active'       => 'projects',
            'subtitle'     => 'Industry briefs and live capstone collaborations.',
            'projects'     => $repo->projects(),
            'applications' => $repo->projectApplications(),
            'canManage'    => Gate::allows('career.manage'),
            'message'      => (string)(Session::flash('success') ?? ''),
            'error'        => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function storeProject(Request $request, Response $response): void
    {
        Gate::authorize('career.manage', [], false);
        $company = $request->postStr('company_name');
        $title = $request->postStr('title');
        $contactUrl = Validator::urlOrEmpty($request->post('contact_url'));
        if ($company === '' || $title === '' || $contactUrl === null) {
            Session::flash('error', 'Partner name, project title, and valid contact URL are required.');
            $response->redirect('/projects');
        }

        try {
            $id = (new CareerRepository())->createProject([
                'company_name'  => $company,
                'title'         => $title,
                'course_codes'  => $request->postStr('course_codes') ?: 'CYB-401',
                'project_type'  => $request->postStr('project_type') ?: 'Live Project',
                'location'      => $request->postStr('location') ?: 'Remote',
                'description'   => $request->postStr('description'),
                'skills'        => $request->postStr('skills'),
                'engagement'    => $request->postStr('engagement') ?: 'Unpaid / Certificate',
                'contact_url'   => $contactUrl,
                'contact_email' => Validator::email($request->post('contact_email')) ?? '',
            ]);
            AuditService::log('career.project.create', 'content', 'company_project', $id, null, ['company' => $company, 'title' => $title]);
            Session::flash('success', 'Project posted.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'project create failed', 'Could not post project.'));
        }
        $response->redirect('/projects');
    }

    public function deleteProject(Request $request, Response $response, string $id): void
    {
        Gate::authorize('career.manage', [], false);
        try {
            (new CareerRepository())->deleteProject((int)$id);
            AuditService::log('career.project.delete', 'content', 'company_project', (int)$id);
            Session::flash('success', 'Project removed.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'project delete failed', 'Could not remove project.'));
        }
        $response->redirect('/projects');
    }

    public function updateProjectApplication(Request $request, Response $response, string $id): void
    {
        Gate::authorize('career.manage', [], false);
        $status = $request->postStr('status');
        try {
            (new CareerRepository())->updateProjectApplicationStatus((int)$id, $status);
            AuditService::log('career.project.application.update', 'student', 'project_application', (int)$id, null, ['status' => $status]);
            Session::flash('success', 'Project application status updated.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'project application update failed', $e->getMessage()));
        }
        $response->redirect('/projects');
    }
}
