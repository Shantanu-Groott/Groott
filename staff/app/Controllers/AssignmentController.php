<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\ContentService;

class AssignmentController
{
    public function index(Request $request, Response $response): void
    {
        $data = (new ContentService())->listAssignmentsAndSubmissions();

        View::render('assignments.index', [
            'title'       => 'Assignments & Grading',
            'active'      => 'assignments',
            'subtitle'    => 'Publish coursework briefs and evaluate student submissions.',
            'curricula'   => $data['curricula'],
            'assignments' => $data['assignments'],
            'submissions' => $data['submissions'],
            'canCreate'   => Gate::allows('assignments.create'),
            'canEvaluate' => Gate::allows('assignments.evaluate'),
            'message'     => (string)(Session::flash('success') ?? ''),
            'error'       => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function store(Request $request, Response $response): void
    {
        $courseId = $request->postStr('course_id');
        $title = $request->postStr('title');
        $dueDate = Validator::dateYmd($request->post('due_date'));
        $maxScore = Validator::intRange($request->post('max_score', 100), 1, 1000);

        if ($courseId === '' || $title === '' || $maxScore === null) {
            Session::flash('error', 'Curriculum, title, and valid max score are required.');
            $response->redirect('/assignments');
        }

        try {
            (new ContentService())->createAssignment([
                'id'            => $request->postStr('id'),
                'course_id'     => $courseId,
                'title'         => $title,
                'module_title'  => $request->postStr('module_title'),
                'due_date'      => $dueDate,
                'max_score'     => $maxScore,
                'instructions'  => $request->postStr('instructions'),
                'status'        => 'published',
            ]);
            Session::flash('success', 'Assignment published.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'assignment create failed', $e->getMessage()));
        }
        $response->redirect('/assignments');
    }

    public function delete(Request $request, Response $response, string $id): void
    {
        try {
            (new ContentService())->deleteAssignment($id);
            Session::flash('success', 'Assignment deleted.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'assignment delete failed', $e->getMessage()));
        }
        $response->redirect('/assignments');
    }

    public function grade(Request $request, Response $response, string $submissionId): void
    {
        $score = Validator::intRange($request->post('score', -1), 0, 1000);
        $grade = $request->postStr('grade');
        $feedback = $request->postStr('feedback');

        if ($score === null || $grade === '') {
            Session::flash('error', 'Enter valid numeric score and grade.');
            $response->redirect('/assignments');
        }

        try {
            (new ContentService())->gradeSubmission((int)$submissionId, $score, $grade, $feedback);
            Session::flash('success', 'Submission graded.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'submission grade failed', $e->getMessage()));
        }
        $response->redirect('/assignments');
    }
}
