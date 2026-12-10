<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ContentService;

class CurriculumController
{
    public function index(Request $request, Response $response): void
    {
        $tree = (new ContentService())->listCurriculumTree('curriculum.view');

        View::render('curriculum.index', [
            'title'      => 'Curriculum',
            'active'     => 'curriculum',
            'subtitle'   => 'Course syllabi, modules, and daily lecture outlines.',
            'curricula'  => $tree['curricula'],
            'modules'    => $tree['modules'],
            'lessons'    => $tree['lessons'],
            'canCreate'  => Gate::allows('curriculum.create'),
            'canUpdate'  => Gate::allows('curriculum.update'),
            'message'    => (string)(Session::flash('success') ?? ''),
            'error'      => (string)(Session::flash('error') ?? ''),
        ], 'app');
    }

    public function storeCurriculum(Request $request, Response $response): void
    {
        $code = strtoupper($request->postStr('code'));
        $title = $request->postStr('title');
        if ($code === '' || $title === '') {
            Session::flash('error', 'Curriculum code and title are required.');
            $response->redirect('/curriculum');
        }

        $id = $request->postStr('id');
        if ($id === '') {
            $id = 'curr-' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $code));
        }

        try {
            (new ContentService())->saveCurriculum([
                'id'               => $id,
                'code'             => $code,
                'title'            => $title,
                'description'      => $request->postStr('description'),
                'level'            => $request->postStr('level'),
                'duration_weeks'   => (int)$request->post('duration_weeks', 0),
                'batch_timing'     => $request->postStr('batch_timing'),
                'instructor_name'  => $request->postStr('instructor_name'),
                'instructor_title' => $request->postStr('instructor_title'),
                'status'           => in_array($request->postStr('status'), ['draft', 'published', 'archived'], true) ? $request->postStr('status') : 'published',
            ]);
            Session::flash('success', "Curriculum {$code} saved and provisioned.");
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'curriculum save failed', 'Could not save curriculum.'));
        }
        $response->redirect('/curriculum');
    }

    public function storeModule(Request $request, Response $response): void
    {
        $curId = $request->postStr('curriculum_id');
        $title = $request->postStr('title');
        if ($curId === '' || $title === '') {
            Session::flash('error', 'Curriculum and module title are required.');
            $response->redirect('/curriculum');
        }

        try {
            (new ContentService())->addModule([
                'id'            => $request->postStr('id'),
                'curriculum_id' => $curId,
                'title'         => $title,
                'subtitle'      => $request->postStr('subtitle'),
                'description'   => $request->postStr('description'),
                'display_order' => (int)$request->post('display_order', 1),
                'status'        => 'published',
            ]);
            Session::flash('success', 'Module added.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'module add failed', $e->getMessage()));
        }
        $response->redirect('/curriculum');
    }

    public function storeLesson(Request $request, Response $response): void
    {
        $modId = $request->postStr('module_id');
        $title = $request->postStr('title');
        if ($modId === '' || $title === '') {
            Session::flash('error', 'Module and lesson title are required.');
            $response->redirect('/curriculum');
        }

        try {
            (new ContentService())->addLesson([
                'id'            => $request->postStr('id'),
                'module_id'     => $modId,
                'title'         => $title,
                'duration'      => $request->postStr('duration') ?: '2 hours',
                'notes_file'    => $request->postStr('notes_file'),
                'display_order' => (int)$request->post('display_order', 1),
                'status'        => 'published',
            ]);
            Session::flash('success', 'Lesson added.');
        } catch (\Throwable $e) {
            Session::flash('error', db_failure($e, 'lesson add failed', $e->getMessage()));
        }
        $response->redirect('/curriculum');
    }
}
