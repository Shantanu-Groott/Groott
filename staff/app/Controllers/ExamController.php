<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Repositories\Student\AcademicStructureRepository;
use App\Services\ExamMarkService;

class ExamController
{
    public function index(Request $request, Response $response): void
    {
        $service = new ExamMarkService();
        $academics = new AcademicStructureRepository();

        $exams = Gate::allows('exams.view') ? $service->listExamsScoped() : [];
        $subjects = $academics->subjectsScoped(Gate::allows('marks.view') ? Gate::scopeFor('marks.view') : Gate::scopeFor('exams.view'));
        $classes = $academics->classesScoped(Gate::allows('exams.create') ? Gate::scopeFor('exams.create') : Gate::scopeFor('exams.view'));

        $examId = (int)$request->get('exam_id', (int)($exams[0]['id'] ?? 0));
        $subjectId = (int)$request->get('subject_id', (int)($subjects[0]['id'] ?? 0));

        $roster = [];
        $selectedExam = null;
        if ($examId > 0 && $subjectId > 0 && Gate::allows('marks.view')) {
            foreach ($exams as $ex) {
                if ((int)$ex['id'] === $examId) {
                    $selectedExam = $ex;
                    break;
                }
            }
            if ($selectedExam && Gate::allows('marks.view', ['subject_id' => $subjectId, 'class_id' => (int)$selectedExam['class_id']])) {
                $res = $service->rosterForExamSubject($examId, $subjectId);
                $roster = $res['roster'];
            }
        }

        View::render('exams.index', [
            'title'        => 'Exams & Marks',
            'active'       => 'exams',
            'subtitle'     => 'Schedule assessments, enter marks, and review scoped results.',
            'exams'        => $exams,
            'subjects'     => $subjects,
            'classes'      => $classes,
            'examId'       => $examId,
            'subjectId'    => $subjectId,
            'selectedExam' => $selectedExam,
            'roster'       => $roster,
            'recentMarks'  => Gate::allows('marks.view') ? $service->recentMarksScoped(40) : [],
            'canCreateExam'=> Gate::allows('exams.create'),
            'canEnterMarks'=> Gate::allows('marks.enter'),
            'canOverride'  => Gate::allows('marks.override'),
            'message'      => (string)(Session::flash('success') ?? ''),
            'error'        => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function storeExam(Request $request, Response $response): void
    {
        $classId = (int)$request->post('class_id', 0);
        $name = $request->postStr('name');
        $examDate = Validator::dateYmd($request->post('exam_date'));

        if ($classId <= 0 || $name === '') {
            Session::flash('error', 'Batch and exam title are required.');
            $response->redirect('/exams');
        }

        try {
            $id = (new ExamMarkService())->createExam($classId, $name, $examDate);
            Session::flash('success', "Exam '{$name}' scheduled.");
            $response->redirect('/exams?exam_id=' . $id);
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'exam create failed', $e->getMessage()));
            $response->redirect('/exams');
        }
    }

    public function storeMark(Request $request, Response $response): void
    {
        $examId = (int)$request->post('exam_id', 0);
        $subjectId = (int)$request->post('subject_id', 0);
        $studentId = (int)$request->post('student_id', 0);
        $obtained = (float)$request->post('marks_obtained', -1);
        $max = (float)$request->post('max_marks', 0);
        $overrideReason = $request->postStr('override_reason');

        if ($examId <= 0 || $subjectId <= 0 || $studentId <= 0) {
            Session::flash('error', 'Select exam, subject, and student.');
            $response->redirect('/exams');
        }

        try {
            (new ExamMarkService())->saveMark($examId, $studentId, $subjectId, $obtained, $max, $overrideReason);
            Session::flash('success', 'Marks saved.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'mark save failed', $e->getMessage()));
        }
        $response->redirect("/exams?exam_id={$examId}&subject_id={$subjectId}");
    }
}
