<?php
declare(strict_types=1);

use App\Core\View;

$navItems = [
    ['id' => 'dashboard',   'label' => 'Overview',          'href' => '/',            'show' => can('dashboard.view')],
    ['id' => 'students',    'label' => 'Students',          'href' => '/students',    'show' => can('students.view')],
    ['id' => 'attendance',  'label' => 'Attendance',        'href' => '/attendance',  'show' => can('attendance.view')],
    ['id' => 'lectures',    'label' => 'Lectures',          'href' => '/lectures',    'show' => can('lectures.view')],
    ['id' => 'exams',       'label' => 'Exams & Marks',     'href' => '/exams',       'show' => can('exams.view') || can('marks.view')],
    ['id' => 'assignments', 'label' => 'Assignments',       'href' => '/assignments', 'show' => can('assignments.view')],
    ['id' => 'curriculum',  'label' => 'Curriculum',        'href' => '/curriculum',  'show' => can('curriculum.view')],
    ['id' => 'academics',   'label' => 'Academics',         'href' => '/academics',   'show' => can('academics.view')],
    ['id' => 'notices',     'label' => 'Notices',           'href' => '/notices',     'show' => can('announcements.view')],
    ['id' => 'openings',    'label' => 'Job Openings',      'href' => '/openings',    'show' => can('career.view')],
    ['id' => 'projects',    'label' => 'Company Projects',  'href' => '/projects',    'show' => can('career.view')],
    ['id' => 'fees',         'label' => 'Fees',              'href' => '/fees',         'show' => can('fees.view')],
    ['id' => 'certificates', 'label' => 'Certificates',      'href' => '/certificates', 'show' => can('certificates.view')],
    ['id' => 'reports',     'label' => 'Reports',           'href' => '/reports',     'show' => can('reports.attendance') || can('reports.academic')],
    ['id' => 'staff',       'label' => 'Staff Accounts',    'href' => '/staff',       'show' => can('staff.view')],
    ['id' => 'access',      'label' => 'Access & Teaching', 'href' => '/access',      'show' => can('access.policy.view') || can('access.policy.manage') || can('access.assignment.manage')],
    ['id' => 'audit',       'label' => 'Audit Log',         'href' => '/audit',       'show' => can('audit.view')],
];
$active = $active ?? '';
?>
<nav class="sidebar-nav-container" aria-label="Workspace Navigation">
  <ul class="sidebar-nav-list">
    <?php foreach ($navItems as $item): ?>
      <?php if (!$item['show']) { continue; } ?>
      <li class="sidebar-nav-item <?= $active === $item['id'] ? 'active' : '' ?>">
        <a href="<?= h(View::url($item['href'])) ?>"><?= h($item['label']) ?></a>
      </li>
    <?php endforeach; ?>
  </ul>
</nav>
