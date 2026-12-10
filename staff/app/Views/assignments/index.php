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

<div class="grid-split">
  <?php if ($canCreate): ?>
    <div class="card card-pad">
      <h2>Publish Assignment</h2>
      <form method="post" action="<?= h(View::url('/assignments')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <label class="field">
          <span>Curriculum / Course</span>
          <select class="input" name="course_id" required>
            <?php foreach ($curricula as $cur): ?>
              <option value="<?= h($cur['id']) ?>"><?= h($cur['code'] . ' · ' . $cur['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Assignment Title</span>
          <input class="input" type="text" name="title" required placeholder="Wireshark PCAP Triage Lab">
        </label>
        <div class="form-grid">
          <label class="field">
            <span>Module Title</span>
            <input class="input" type="text" name="module_title" placeholder="Module 1 · Week 7">
          </label>
          <label class="field">
            <span>Max Score</span>
            <input class="input" type="number" name="max_score" value="100" min="1" max="1000" required>
          </label>
          <label class="field span-2">
            <span>Due Date</span>
            <input class="input" type="date" name="due_date">
          </label>
        </div>
        <label class="field">
          <span>Instructions</span>
          <textarea class="input" name="instructions"></textarea>
        </label>
        <button type="submit" class="btn btn-primary">Publish Assignment</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= !$canCreate ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Published Assignments</h2>
        <p class="hint"><?= count($assignments) ?> brief(s) in scope.</p>
      </div>
    </div>
    <?php if (!$assignments): ?>
      <div class="empty">No assignments available in your scope.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Title / Course</th>
              <th>Module</th>
              <th>Due Date</th>
              <th>Submissions</th>
              <?php if ($canCreate): ?>
                <th class="right">Action</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($assignments as $a): ?>
              <tr>
                <td>
                  <div class="cell-title"><?= h($a['title']) ?></div>
                  <div class="cell-sub mono"><?= h($a['course_id']) ?> &middot; max <?= (int)$a['max_score'] ?></div>
                </td>
                <td><?= h(($a['module_title'] ?? '') !== '' ? $a['module_title'] : '—') ?></td>
                <td class="mono"><?= h($a['due_date'] ?: 'Flexible') ?></td>
                <td class="mono"><?= (int)$a['submission_count'] ?></td>
                <?php if ($canCreate): ?>
                  <td class="right">
                    <form method="post" action="<?= h(View::url('/assignments/' . urlencode((string)$a['id']) . '/delete')) ?>">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-link danger" onclick="return confirm('Delete assignment?');">Delete</button>
                    </form>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div>
      <h2>Student Submissions</h2>
      <p class="hint"><?= count($submissions) ?> submission(s) awaiting review or graded.</p>
    </div>
  </div>
  <?php if (!$submissions): ?>
    <div class="empty">No submissions in your scope yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Student</th>
            <th>Assignment</th>
            <th>Status</th>
            <th>Current Grade</th>
            <?php if ($canEvaluate): ?>
              <th>Evaluate</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($submissions as $sub): ?>
            <tr>
              <td>
                <div class="cell-title"><?= h($sub['student_name']) ?></div>
                <div class="cell-sub mono"><?= h($sub['roll_number']) ?></div>
              </td>
              <td><?= h($sub['assignment_title']) ?></td>
              <td><span class="badge <?= ($sub['status'] === 'graded') ? '' : 'badge-amber' ?>"><?= h($sub['status']) ?></span></td>
              <td class="mono"><?= ($sub['score'] !== null) ? h($sub['score'] . ' / ' . $sub['max_score'] . ' (' . $sub['grade'] . ')') : 'Ungraded' ?></td>
              <?php if ($canEvaluate): ?>
                <td>
                  <form method="post" action="<?= h(View::url('/assignments/submissions/' . (int)$sub['id'] . '/grade')) ?>" style="display:flex;gap:6px;flex-wrap:wrap;">
                    <?= csrf_field() ?>
                    <input class="input" type="number" min="0" max="<?= (int)$sub['max_score'] ?>" name="score" value="<?= h($sub['score'] ?? '') ?>" placeholder="Score" style="width:78px;padding:6px 8px;" required>
                    <input class="input" type="text" name="grade" value="<?= h($sub['grade'] ?? '') ?>" placeholder="Grade (A+)" style="width:82px;padding:6px 8px;" required>
                    <input class="input" type="text" name="feedback" value="<?= h($sub['feedback'] ?? '') ?>" placeholder="Feedback" style="width:160px;padding:6px 8px;">
                    <button type="submit" class="btn btn-primary" style="padding:7px 12px;font-size:.78rem;">Grade</button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
