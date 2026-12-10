<?php
declare(strict_types=1);

use App\Core\View;
?>
<?php if ($message !== ''): ?>
  <div class="alert alert-success"><?= h($message) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= h($error) ?></div>
<?php endif; ?>

<div class="grid-3">
  <?php if ($canManageBatches): ?>
    <div class="card card-pad">
      <h2>Create Batch</h2>
      <form method="post" action="<?= h(View::url('/academics/batches')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <label class="field">
          <span>Department</span>
          <select class="input" name="department_id" required>
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= h($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Academic Year</span>
          <select class="input" name="academic_year_id" required>
            <?php foreach ($years as $ay): ?>
              <option value="<?= (int)$ay['id'] ?>"><?= h($ay['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Batch Name</span>
          <input class="input" type="text" name="name" required placeholder="Cybersecurity Cohort B">
        </label>
        <label class="field">
          <span>Division</span>
          <input class="input" type="text" name="division" placeholder="Evening">
        </label>
        <button type="submit" class="btn btn-primary">Create Batch</button>
      </form>
    </div>
  <?php endif; ?>

  <?php if ($canManageSubjects): ?>
    <div class="card card-pad">
      <h2>Create / Provision Subject</h2>
      <form method="post" action="<?= h(View::url('/academics/provision')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <label class="field">
          <span>Provision From Content Curriculum</span>
          <select class="input" name="curriculum_id" required>
            <?php foreach ($curricula as $cur): ?>
              <option value="<?= h($cur['id']) ?>"><?= h($cur['code'] . ' · ' . $cur['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Department</span>
          <select class="input" name="department_id">
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= h($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="btn btn-primary">Provision Subject</button>
      </form>

      <hr style="border:none;border-top:1px solid var(--border-light);margin:16px 0;">

      <form method="post" action="<?= h(View::url('/academics/subjects')) ?>" class="stack">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field">
            <span>Code</span>
            <input class="input mono" type="text" name="code" required placeholder="NET-101">
          </label>
          <label class="field">
            <span>Credits</span>
            <input class="input" type="number" name="credits" value="4" min="1" max="20">
          </label>
          <label class="field span-2">
            <span>Subject Name</span>
            <input class="input" type="text" name="name" required>
          </label>
          <input type="hidden" name="department_id" value="<?= (int)($departments[0]['id'] ?? 1) ?>">
        </div>
        <button type="submit" class="btn btn-ghost">Add Custom Subject</button>
      </form>
    </div>
  <?php endif; ?>

  <?php if ($canEnroll): ?>
    <div class="card card-pad">
      <h2>Enroll Student</h2>
      <p class="hint">Active enrollments drive attendance and exam mark rosters.</p>
      <form method="post" action="<?= h(View::url('/academics/enroll')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <label class="field">
          <span>Student</span>
          <select class="input" name="student_id" required>
            <option value="">Select student</option>
            <?php foreach ($students as $st): ?>
              <option value="<?= (int)$st['id'] ?>"><?= h($st['roll_no'] . ' · ' . $st['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Subject</span>
          <select class="input" name="subject_id" required>
            <option value="">Select subject</option>
            <?php foreach ($subjects as $sub): ?>
              <option value="<?= (int)$sub['id'] ?>"><?= h($sub['code'] . ' · ' . $sub['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="btn btn-primary">Enroll Student</button>
      </form>
    </div>
  <?php endif; ?>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-head"><div><h2>Batches in Scope</h2></div></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Batch</th><th>Department</th><th>Academic Year</th></tr></thead>
        <tbody>
          <?php foreach ($classes as $c): ?>
            <tr>
              <td class="cell-title"><?= h($c['name'] . (!empty($c['division']) ? ' ' . $c['division'] : '')) ?></td>
              <td><?= h($c['department_name'] ?? '—') ?></td>
              <td class="mono"><?= h($c['academic_year_label'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><div><h2>Subjects in Scope</h2></div></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Code</th><th>Subject</th><th>Credits</th></tr></thead>
        <tbody>
          <?php foreach ($subjects as $s): ?>
            <tr>
              <td class="mono cell-title"><?= h($s['code']) ?></td>
              <td><?= h($s['name']) ?></td>
              <td class="mono"><?= (int)$s['credits'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div>
      <h2>Enrollments</h2>
      <p class="hint"><?= count($enrollments) ?> recent enrollment(s)</p>
    </div>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Student</th><th>Batch</th><th>Subject</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($enrollments as $en): ?>
          <tr>
            <td>
              <div class="cell-title"><?= h($en['student_name']) ?></div>
              <div class="cell-sub mono"><?= h($en['roll_no']) ?></div>
            </td>
            <td><?= h($en['class_name'] ?? '—') ?></td>
            <td class="mono"><?= h($en['subject_code'] . ' · ' . $en['subject_name']) ?></td>
            <td><span class="badge"><?= h($en['status']) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
