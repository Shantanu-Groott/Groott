<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Csrf;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\ContentCatalog;
use App\Models\Student;
use App\Services\AuditService;
use App\Services\Logger;

class CareerController
{
    public function openings(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $search = trim((string)$request->input('q', ''));

        $rawOpenings = ContentCatalog::getCareerOpenings($search);
        $contentAvailable = ContentCatalog::isAvailable();

        $db = Database::getConnection();
        $appliedMap = [];
        $allAppliedRows = [];
        $dbError = null;
        try {
            $appStmt = $db->prepare('SELECT * FROM job_applications WHERE student_id = :sid');
            $appStmt->execute(['sid' => $studentId]);
            $allAppliedRows = $appStmt->fetchAll();
            foreach ($allAppliedRows as $app) {
                $appliedMap[(int)$app['job_opening_id']] = $app;
            }
        } catch (\Throwable $e) {
            Logger::error('career.openings_apps_fetch_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $response->setStatusCode(503);
            $dbError = 'Saved application statuses could not be loaded from the student database.';
        }

        $seenIds = [];
        $openings = array_map(static function (array $op) use ($appliedMap, &$seenIds): array {
            $opId = (int)$op['id'];
            $seenIds[$opId] = true;
            $titleLower = strtolower((string)$op['title']);
            $typeLower = strtolower((string)($op['employment_type'] ?? ''));

            if (str_contains($titleLower, 'volunteer') || str_contains($typeLower, 'part-time') || str_contains($typeLower, 'part time')) {
                $category = 'part-time';
                $roleLabel = str_contains($titleLower, 'volunteer') ? 'Volunteer' : 'Part-Time';
                $icon = 'users';
            } elseif (str_contains($titleLower, 'intern') || str_contains($typeLower, 'intern')) {
                $category = 'internship';
                $roleLabel = 'Internship';
                $icon = 'laptop';
            } else {
                $category = 'full-time';
                $roleLabel = 'Full-Time';
                $icon = 'desktop';
            }

            $op['category'] = $category;
            $op['role_label'] = $roleLabel;
            $op['icon_type'] = $icon;
            $op['employment_type'] = $op['employment_type'] ?: $roleLabel;
            $op['deadline'] = $op['deadline'] ?: 'Open';
            $op['application_email'] = !empty($op['application_email']) ? (string)$op['application_email'] : null;
            $op['has_applied'] = isset($appliedMap[$opId]);
            $op['application_status'] = $appliedMap[$opId]['status'] ?? null;
            $op['applied_at'] = $appliedMap[$opId]['applied_at'] ?? null;
            return $op;
        }, $rawOpenings);

        // Include snapshot cards for applied jobs even if the opening was archived/closed or Content DB is down
        foreach ($allAppliedRows as $app) {
            $jid = (int)$app['job_opening_id'];
            if (isset($seenIds[$jid])) {
                continue;
            }
            $titleSnap = (string)($app['opening_title_snapshot'] ?: ('Archived Opportunity #' . $jid));
            $compSnap  = (string)($app['company_name_snapshot'] ?: 'Partner Organization');
            if ($search !== '' && !str_contains(strtolower($titleSnap . ' ' . $compSnap), strtolower($search))) {
                continue;
            }
            $openings[] = [
                'id'                 => $jid,
                'title'              => $titleSnap,
                'company_name'       => $compSnap,
                'employment_type'    => (string)($app['employment_type_snapshot'] ?: 'Opportunity'),
                'location'           => (string)($app['location_snapshot'] ?: 'Remote'),
                'description'        => 'Application history preserved from snapshot.',
                'skills'             => '',
                'deadline'           => 'Closed / Archived',
                'application_email'  => null,
                'status'             => 'closed',
                'category'           => 'full-time',
                'role_label'         => (string)($app['employment_type_snapshot'] ?: 'Archived'),
                'icon_type'          => 'desktop',
                'has_applied'        => true,
                'application_status' => $app['status'] ?? 'submitted',
                'applied_at'         => $app['applied_at'] ?? null,
            ];
        }

        $pagination = Paginator::paginate($openings, max(1, (int)$request->input('page', 1)), 12);

        View::render('student.openings', [
            'title'             => 'Openings - Kalavanta Edutech',
            'headerTitle'       => 'Openings',
            'headerSubtitle'    => 'Explore latest opportunities and apply',
            'headerIcon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>',
            'searchPlaceholder' => 'Search openings, companies, skills...',
            'student'           => $student,
            'openings'          => $pagination['items'],
            'pagination'        => $pagination,
            'search'            => $search,
            'contentAvailable'  => $contentAvailable,
            'dbUnavailableMsg'  => $dbError,
        ], 'student');
    }

    public function applyOpening(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired. Please refresh and try again.'], 419);
            return;
        }

        $student = Student::requireCurrent($response, true);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));

        $jobId = (int)$request->input('job_id', 0);
        $email = trim((string)$request->input('applicant_email', ''));
        $portfolioRaw = trim((string)$request->input('portfolio_url', ''));
        $coverNote = trim((string)$request->input('cover_note', ''));

        if ($jobId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $response->json(['success' => false, 'message' => 'Please provide a valid contact email and opening ID.'], 422);
            return;
        }

        $portfolioUrl = Validator::safeHttpUrl($portfolioRaw);
        if ($portfolioRaw !== '' && $portfolioUrl === null) {
            $response->json(['success' => false, 'message' => 'Portfolio/GitHub URL must be a valid http:// or https:// link.'], 422);
            return;
        }

        $job = ContentCatalog::findCareerOpening($jobId);
        if (!$job || !in_array((string)$job['status'], ['active', 'open'], true)) {
            $response->json(['success' => false, 'message' => 'This opening is no longer accepting applications.'], 404);
            return;
        }

        $db = Database::getConnection();
        try {
            $ins = $db->prepare("
                INSERT INTO job_applications (
                    job_opening_id, content_uid, student_id,
                    opening_title_snapshot, company_name_snapshot, employment_type_snapshot, location_snapshot,
                    applicant_email, portfolio_url, cover_note, status
                )
                VALUES (
                    :jid, :cuid, :sid,
                    :tsnap, :csnap, :etSnap, :locSnap,
                    :email, :url, :note, 'submitted'
                )
            ");
            $ins->execute([
                'jid'     => $jobId,
                'cuid'    => $job['external_uid'] ?? null,
                'sid'     => $studentId,
                'tsnap'   => mb_substr((string)$job['title'], 0, 255),
                'csnap'   => mb_substr((string)$job['company_name'], 0, 255),
                'etSnap'  => mb_substr((string)($job['employment_type'] ?? ''), 0, 128),
                'locSnap' => mb_substr((string)($job['location'] ?? ''), 0, 255),
                'email'   => mb_strtolower($email),
                'url'     => ($portfolioUrl !== null && $portfolioUrl !== '') ? mb_substr($portfolioUrl, 0, 255) : null,
                'note'    => $coverNote !== '' ? $coverNote : null,
            ]);
            $appId = (int)$db->lastInsertId();
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                $response->json(['success' => false, 'message' => 'You have already applied for this opportunity.'], 409);
                return;
            }
            Logger::error('career.apply_opening_failed', ['student_id' => $studentId, 'job_id' => $jobId, 'error' => $e->getMessage()]);
            $response->json(['success' => false, 'message' => 'Unable to record application right now.'], 500);
            return;
        }

        AuditService::log($userId, 'opening.applied', 'job_application', $appId, ['job_opening_id' => $jobId, 'title' => $job['title']]);

        $response->json([
            'success'        => true,
            'message'        => "Application submitted successfully for {$job['title']}!",
            'application_id' => $appId,
        ]);
    }

    public function projects(Request $request, Response $response): void
    {
        $student = Student::requireCurrent($response);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $search = trim((string)$request->input('q', ''));

        $rawProjects = ContentCatalog::getCompanyProjects($search);
        $contentAvailable = ContentCatalog::isAvailable();

        $db = Database::getConnection();
        $joinedMap = [];
        $allJoinedRows = [];
        $dbError = null;
        try {
            $pStmt = $db->prepare('SELECT * FROM project_applications WHERE student_id = :sid');
            $pStmt->execute(['sid' => $studentId]);
            $allJoinedRows = $pStmt->fetchAll();
            foreach ($allJoinedRows as $pa) {
                $joinedMap[(int)$pa['project_id']] = $pa;
            }
        } catch (\Throwable $e) {
            Logger::error('career.projects_apps_fetch_failed', ['student_id' => $studentId, 'error' => $e->getMessage()]);
            $response->setStatusCode(503);
            $dbError = 'Saved project application statuses could not be loaded from the student database.';
        }

        $seenIds = [];
        $projects = array_map(static function (array $pr) use ($joinedMap, &$seenIds): array {
            $prId = (int)$pr['id'];
            $seenIds[$prId] = true;
            $status = strtolower((string)($pr['status'] ?? 'open'));
            $typeLower = strtolower((string)($pr['project_type'] ?? ''));
            $titleLower = strtolower((string)($pr['title'] ?? ''));

            $category = ($status === 'completed') ? 'past' : 'current';
            $categoryLabel = ($status === 'completed') ? 'Past' : 'Current';

            if (str_contains($typeLower, 'cyber') || str_contains($titleLower, 'pentest') || str_contains($titleLower, 'security') || str_contains($titleLower, 'siem')) {
                $icon = 'shield';
            } elseif (str_contains($typeLower, 'cloud') || str_contains($titleLower, 'kubernetes') || str_contains($titleLower, 'devops') || str_contains($typeLower, 'practical')) {
                $icon = 'cloud';
            } else {
                $icon = 'database';
            }

            $pr['category'] = $category;
            $pr['category_label'] = $categoryLabel;
            $pr['icon_type'] = $icon;
            $pr['is_past'] = ($category === 'past');
            $pr['contact_email'] = !empty($pr['contact_email']) ? (string)$pr['contact_email'] : null;
            $pr['has_applied'] = isset($joinedMap[$prId]);
            $pr['application_status'] = $joinedMap[$prId]['status'] ?? null;
            return $pr;
        }, $rawProjects);

        // Snapshot cards for joined projects missing from Content catalog
        foreach ($allJoinedRows as $pa) {
            $pid = (int)$pa['project_id'];
            if (isset($seenIds[$pid])) {
                continue;
            }
            $titleSnap = (string)($pa['project_title_snapshot'] ?: ('Archived Project #' . $pid));
            $compSnap  = (string)($pa['company_name_snapshot'] ?: 'Sponsor Organization');
            if ($search !== '' && !str_contains(strtolower($titleSnap . ' ' . $compSnap), strtolower($search))) {
                continue;
            }
            $projects[] = [
                'id'                 => $pid,
                'title'              => $titleSnap,
                'company_name'       => $compSnap,
                'project_type'       => (string)($pa['project_type_snapshot'] ?: 'Capstone'),
                'engagement'         => (string)($pa['engagement_snapshot'] ?: 'Recorded Participation'),
                'location'           => 'Remote',
                'description'        => 'Project application history preserved from snapshot.',
                'skills'             => '',
                'contact_email'      => null,
                'status'             => 'completed',
                'category'           => 'past',
                'category_label'     => 'Past',
                'icon_type'          => 'database',
                'is_past'            => true,
                'has_applied'        => true,
                'application_status' => $pa['status'] ?? 'pending',
            ];
        }

        $pagination = Paginator::paginate($projects, max(1, (int)$request->input('page', 1)), 12);

        View::render('student.projects', [
            'title'             => 'Projects - Kalavanta Edutech',
            'headerTitle'       => 'Projects',
            'headerSubtitle'    => 'Explore industry capstones and sponsored lab projects',
            'headerIcon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/><line x1="12" y1="11" x2="12" y2="17"/><line x1="9" y1="14" x2="15" y2="14"/></svg>',
            'searchPlaceholder' => 'Search projects, tech stack, sponsors...',
            'student'           => $student,
            'projects'          => $pagination['items'],
            'pagination'        => $pagination,
            'search'            => $search,
            'contentAvailable'  => $contentAvailable,
            'dbUnavailableMsg'  => $dbError,
        ], 'student');
    }

    public function applyProject(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired. Please refresh and try again.'], 419);
            return;
        }

        $student = Student::requireCurrent($response, true);
        if (!$student) {
            return;
        }
        $studentId = (int)$student['id'];
        $userId = (int)($student['user_id'] ?? Session::get('user_id'));

        $projectId = (int)$request->input('project_id', 0);
        $mode = trim((string)$request->input('collaboration_mode', 'solo'));
        $repoRaw = trim((string)$request->input('repo_url', ''));
        $statement = trim((string)$request->input('statement', ''));

        if (!in_array($mode, ['solo', 'pair', 'team'], true)) {
            $mode = 'solo';
        }
        if ($projectId <= 0) {
            $response->json(['success' => false, 'message' => 'Invalid project ID.'], 422);
            return;
        }

        $repoUrl = Validator::safeHttpUrl($repoRaw);
        if ($repoRaw !== '' && $repoUrl === null) {
            $response->json(['success' => false, 'message' => 'GitHub / repository URL must be a valid http:// or https:// link.'], 422);
            return;
        }

        $project = ContentCatalog::findCompanyProject($projectId);
        if (!$project) {
            $response->json(['success' => false, 'message' => 'Project not found.'], 404);
            return;
        }
        if (($project['status'] ?? '') === 'completed') {
            $response->json(['success' => false, 'message' => 'Completed/archived projects are closed for new applications.'], 400);
            return;
        }

        $db = Database::getConnection();
        try {
            $ins = $db->prepare("
                INSERT INTO project_applications (
                    project_id, content_uid, student_id,
                    project_title_snapshot, company_name_snapshot, project_type_snapshot, engagement_snapshot,
                    collaboration_mode, repo_url, statement, status
                )
                VALUES (
                    :pid, :cuid, :sid,
                    :tsnap, :csnap, :ptSnap, :engSnap,
                    :mode, :repo, :stmt, 'pending'
                )
            ");
            $ins->execute([
                'pid'     => $projectId,
                'cuid'    => $project['external_uid'] ?? null,
                'sid'     => $studentId,
                'tsnap'   => mb_substr((string)$project['title'], 0, 255),
                'csnap'   => mb_substr((string)$project['company_name'], 0, 255),
                'ptSnap'  => mb_substr((string)($project['project_type'] ?? ''), 0, 128),
                'engSnap' => mb_substr((string)($project['engagement'] ?? ''), 0, 255),
                'mode'    => $mode,
                'repo'    => ($repoUrl !== null && $repoUrl !== '') ? mb_substr($repoUrl, 0, 255) : null,
                'stmt'    => $statement !== '' ? $statement : null,
            ]);
            $appId = (int)$db->lastInsertId();
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                $response->json(['success' => false, 'message' => 'You have already submitted a request for this project.'], 409);
                return;
            }
            Logger::error('career.apply_project_failed', ['student_id' => $studentId, 'project_id' => $projectId, 'error' => $e->getMessage()]);
            $response->json(['success' => false, 'message' => 'Unable to submit project request right now.'], 500);
            return;
        }

        AuditService::log($userId, 'project.applied', 'project_application', $appId, ['project_id' => $projectId, 'title' => $project['title']]);

        $response->json([
            'success'        => true,
            'message'        => "Application submitted for {$project['title']}!",
            'application_id' => $appId,
        ]);
    }
}
