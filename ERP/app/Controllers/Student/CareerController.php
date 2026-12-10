<?php

namespace App\Controllers\Student;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\ContentCatalog;
use App\Models\Student;
use App\Core\Database;
use App\Services\AuditService;

class CareerController
{
    public function openings(Request $request, Response $response): void
    {
        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $student = Student::findById(1);
        }
        $studentId = (int)($student['id'] ?? 1);
        $search = trim((string)$request->input('q', ''));

        $db = Database::getConnection();

        // Sync any shared openings published in groott_o1_content.career_openings
        ContentCatalog::syncCareerOpenings($db);

        $sql = "
            SELECT * FROM job_openings 
            WHERE status = 'active'
        ";
        $params = [];

        if ($search !== '') {
            $sql .= " AND (company_name LIKE :s OR title LIKE :s OR skills LIKE :s OR description LIKE :s)";
            $params['s'] = '%' . $search . '%';
        }

        // Prioritize the 3 mockup cards: Cyber Security Intern, Tech Fest Volunteer, Full Stack Developer
        $sql .= "
            ORDER BY 
                CASE 
                    WHEN title LIKE '%Cyber Security Intern%' THEN 1
                    WHEN title LIKE '%Tech Fest Volunteer%' THEN 2
                    WHEN title LIKE '%Full Stack Developer (Fresher)%' THEN 3
                    ELSE 4
                END ASC,
                id DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rawOpenings = $stmt->fetchAll();

        // Fetch existing job applications for this student
        $appliedMap = [];
        try {
            $appStmt = $db->prepare("SELECT job_opening_id, status, applied_at FROM job_applications WHERE student_id = :sid");
            $appStmt->execute(['sid' => $studentId]);
            foreach ($appStmt->fetchAll() as $app) {
                $appliedMap[(int)$app['job_opening_id']] = $app;
            }
        } catch (\Throwable $e) {
            // Keep empty if table not ready
        }

        $openings = array_map(function ($op) use ($appliedMap) {
            $titleLower = strtolower($op['title']);
            $typeLower = strtolower($op['employment_type']);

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

            $opId = (int)$op['id'];
            $op['category'] = $category;
            $op['role_label'] = $roleLabel;
            $op['icon_type'] = $icon;
            $op['has_applied'] = isset($appliedMap[$opId]);
            $op['application_status'] = $appliedMap[$opId]['status'] ?? null;
            $op['applied_at'] = $appliedMap[$opId]['applied_at'] ?? null;
            return $op;
        }, $rawOpenings);

        View::render('student.openings', [
            'title' => 'Openings - Kalavanta Edutech',
            'headerTitle' => 'Openings',
            'headerSubtitle' => 'Explore latest opportunities and apply',
            'headerIcon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>',
            'searchPlaceholder' => 'Search openings, companies, skills...',
            'student' => $student,
            'openings' => $openings,
            'search' => $search,
        ], 'student');
    }

    /**
     * Handle POST /student/openings/apply - persist application in job_applications table.
     */
    public function applyOpening(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired. Please refresh and try again.'], 419);
            return;
        }

        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $response->json(['success' => false, 'message' => 'Student profile not found.'], 404);
            return;
        }
        $studentId = (int)$student['id'];

        $jobId = (int)$request->input('job_id', 0);
        $email = trim((string)$request->input('applicant_email', ''));
        $portfolioUrl = trim((string)$request->input('portfolio_url', ''));
        $coverNote = trim((string)$request->input('cover_note', ''));

        if ($jobId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $response->json(['success' => false, 'message' => 'Please provide a valid contact email and opening ID.'], 422);
            return;
        }

        if ($portfolioUrl !== '' && !filter_var($portfolioUrl, FILTER_VALIDATE_URL)) {
            $response->json(['success' => false, 'message' => 'Please provide a valid Portfolio/GitHub URL (including https://).'], 422);
            return;
        }

        $db = Database::getConnection();

        $jobStmt = $db->prepare("SELECT id, title, status FROM job_openings WHERE id = :id LIMIT 1");
        $jobStmt->execute(['id' => $jobId]);
        $job = $jobStmt->fetch();

        if (!$job || $job['status'] !== 'active') {
            $response->json(['success' => false, 'message' => 'This opening is no longer accepting applications.'], 404);
            return;
        }

        $dupStmt = $db->prepare("SELECT id FROM job_applications WHERE job_opening_id = :jid AND student_id = :sid LIMIT 1");
        $dupStmt->execute(['jid' => $jobId, 'sid' => $studentId]);
        if ($dupStmt->fetch()) {
            $response->json(['success' => false, 'message' => 'You have already applied for this opportunity.'], 409);
            return;
        }

        $ins = $db->prepare("
            INSERT INTO job_applications (job_opening_id, student_id, applicant_email, portfolio_url, cover_note, status)
            VALUES (:jid, :sid, :email, :url, :note, 'submitted')
        ");
        $ins->execute([
            'jid' => $jobId,
            'sid' => $studentId,
            'email' => mb_strtolower($email),
            'url' => $portfolioUrl !== '' ? mb_substr($portfolioUrl, 0, 255) : null,
            'note' => $coverNote !== '' ? $coverNote : null,
        ]);

        $appId = (int)$db->lastInsertId();
        AuditService::log($userId, 'opening.applied', 'job_application', $appId, ['job_opening_id' => $jobId, 'title' => $job['title']]);

        $response->json([
            'success' => true,
            'message' => "Application submitted successfully for {$job['title']}!",
            'application_id' => $appId,
        ]);
    }

    public function projects(Request $request, Response $response): void
    {
        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $student = Student::findById(1);
        }
        $studentId = (int)($student['id'] ?? 1);
        $search = trim((string)$request->input('q', ''));

        $db = Database::getConnection();

        // Sync any shared industry projects published in groott_o1_content.company_projects
        ContentCatalog::syncCompanyProjects($db);

        $sql = "SELECT * FROM student_projects WHERE 1=1";
        $params = [];
        if ($search !== '') {
            $sql .= " AND (company_name LIKE :s OR title LIKE :s OR skills LIKE :s OR description LIKE :s)";
            $params['s'] = '%' . $search . '%';
        }
        $sql .= " ORDER BY 
            CASE status 
                WHEN 'open' THEN 1 
                WHEN 'in_progress' THEN 2 
                ELSE 3 
            END ASC, 
            id ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rawProjects = $stmt->fetchAll();

        // Fetch existing project join requests for this student
        $joinedMap = [];
        try {
            $pStmt = $db->prepare("SELECT project_id, status, collaboration_mode, applied_at FROM project_applications WHERE student_id = :sid");
            $pStmt->execute(['sid' => $studentId]);
            foreach ($pStmt->fetchAll() as $pa) {
                $joinedMap[(int)$pa['project_id']] = $pa;
            }
        } catch (\Throwable $e) {
            // Keep empty if table not ready
        }

        $projects = array_map(function ($pr) use ($joinedMap) {
            $status = strtolower($pr['status'] ?? 'open');
            $typeLower = strtolower($pr['project_type'] ?? '');
            $titleLower = strtolower($pr['title'] ?? '');

            // Category: current vs past
            $category = ($status === 'completed') ? 'past' : 'current';
            $categoryLabel = ($status === 'completed') ? 'Past' : 'Current';

            if (str_contains($typeLower, 'cyber') || str_contains($titleLower, 'pentest') || str_contains($titleLower, 'security') || str_contains($titleLower, 'siem')) {
                $icon = 'shield';
            } elseif (str_contains($typeLower, 'cloud') || str_contains($titleLower, 'kubernetes') || str_contains($titleLower, 'devops') || str_contains($typeLower, 'practical')) {
                $icon = 'cloud';
            } else {
                $icon = 'database';
            }

            $prId = (int)$pr['id'];
            $pr['category'] = $category;
            $pr['category_label'] = $categoryLabel;
            $pr['icon_type'] = $icon;
            $pr['is_past'] = ($category === 'past');
            $pr['has_applied'] = isset($joinedMap[$prId]);
            $pr['application_status'] = $joinedMap[$prId]['status'] ?? null;
            return $pr;
        }, $rawProjects);

        View::render('student.projects', [
            'title' => 'Projects - Kalavanta Edutech',
            'headerTitle' => 'Projects',
            'headerSubtitle' => 'Explore industry capstones and sponsored lab projects',
            'headerIcon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2d6a4f" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/><line x1="12" y1="11" x2="12" y2="17"/><line x1="9" y1="14" x2="15" y2="14"/></svg>',
            'searchPlaceholder' => 'Search projects, tech stack, sponsors...',
            'student' => $student,
            'projects' => $projects,
            'search' => $search,
        ], 'student');
    }

    /**
     * Handle POST /student/projects/apply - persist project join request in project_applications table.
     */
    public function applyProject(Request $request, Response $response): void
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            $response->json(['success' => false, 'message' => 'Security token expired. Please refresh and try again.'], 419);
            return;
        }

        $userId = (int)Session::get('user_id');
        $student = Student::findByUserId($userId);
        if (!$student) {
            $response->json(['success' => false, 'message' => 'Student profile not found.'], 404);
            return;
        }
        $studentId = (int)$student['id'];

        $projectId = (int)$request->input('project_id', 0);
        $mode = trim((string)$request->input('collaboration_mode', 'solo'));
        $repoUrl = trim((string)$request->input('repo_url', ''));
        $statement = trim((string)$request->input('statement', ''));

        if (!in_array($mode, ['solo', 'pair', 'team'], true)) {
            $mode = 'solo';
        }

        if ($projectId <= 0) {
            $response->json(['success' => false, 'message' => 'Invalid project ID.'], 422);
            return;
        }

        if ($repoUrl !== '' && !filter_var($repoUrl, FILTER_VALIDATE_URL)) {
            $response->json(['success' => false, 'message' => 'Please enter a valid GitHub / repository URL (including https://).'], 422);
            return;
        }

        $db = Database::getConnection();

        $pStmt = $db->prepare("SELECT id, title, status FROM student_projects WHERE id = :id LIMIT 1");
        $pStmt->execute(['id' => $projectId]);
        $project = $pStmt->fetch();

        if (!$project) {
            $response->json(['success' => false, 'message' => 'Project not found.'], 404);
            return;
        }
        if ($project['status'] === 'completed') {
            $response->json(['success' => false, 'message' => 'Completed/archived projects are closed for new applications.'], 400);
            return;
        }

        $dupStmt = $db->prepare("SELECT id FROM project_applications WHERE project_id = :pid AND student_id = :sid LIMIT 1");
        $dupStmt->execute(['pid' => $projectId, 'sid' => $studentId]);
        if ($dupStmt->fetch()) {
            $response->json(['success' => false, 'message' => 'You have already submitted a request for this project.'], 409);
            return;
        }

        $ins = $db->prepare("
            INSERT INTO project_applications (project_id, student_id, collaboration_mode, repo_url, statement, status)
            VALUES (:pid, :sid, :mode, :repo, :stmt, 'pending')
        ");
        $ins->execute([
            'pid' => $projectId,
            'sid' => $studentId,
            'mode' => $mode,
            'repo' => $repoUrl !== '' ? mb_substr($repoUrl, 0, 255) : null,
            'stmt' => $statement !== '' ? $statement : null,
        ]);

        $appId = (int)$db->lastInsertId();
        AuditService::log($userId, 'project.applied', 'project_application', $appId, ['project_id' => $projectId, 'title' => $project['title']]);

        $response->json([
            'success' => true,
            'message' => "Application submitted for {$project['title']}!",
            'application_id' => $appId,
        ]);
    }
}
