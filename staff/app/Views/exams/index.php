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
  <?php if ($canCreateExam): ?>
    <div class="card card-pad">
      <h2>Schedule Exam</h2>
      <form method="post" action="<?= h(View::url('/exams')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <label class="field">
          <span>Batch</span>
          <select class="input" name="class_id" required>
            <?php foreach ($classes as $cls): ?>
              <option value="<?= (int)$cls['id'] ?>"><?= h($cls['name'] . (!empty($cls['division']) ? ' ' . $cls['division'] : '')) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Exam Name</span>
          <input class="input" type="text" name="name" required placeholder="Week 8 Practical & MCQ Assessment">
        </label>
        <label class="field">
          <span>Exam Date</span>
          <input class="input" type="date" name="exam_date" value="<?= date('Y-m-d') ?>">
        </label>
        <button type="submit" class="btn btn-primary">Create Exam</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card card-pad" <?= !$canCreateExam ? 'style="grid-column:1/-1;"' : '' ?>>
    <h2>Marks Entry Filter</h2>
    <p class="hint">Select an exam and subject to load the enrolled student marks sheet.</p>

    <form method="get" action="<?= h(View::url('/exams')) ?>" class="form-grid mt" style="grid-template-columns:repeat(3,minmax(0,1fr));align-items:end;">
      <label class="field">
        <span>Exam</span>
        <select class="input" name="exam_id">
          <?php foreach ($exams as $ex): ?>
            <option value="<?= (int)$ex['id'] ?>" <?= ((int)$examId === (int)$ex['id']) ? 'selected' : '' ?>>
              <?= h($ex['name'] . ' (' . ($ex['class_name'] ?? 'Batch') . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">
        <span>Subject</span>
        <select class="input" name="subject_id">
          <?php foreach ($subjects as $sub): ?>
            <option value="<?= (int)$sub['id'] ?>" <?= ((int)$subjectId === (int)$sub['id']) ? 'selected' : '' ?>>
              <?= h($sub['code'] . ' · ' . $sub['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <button type="submit" class="btn btn-primary">Load Sheet</button>
    </form>

    <?php if ($roster): ?>
      <div class="table-wrap mt">
        <table class="table">
          <thead>
            <tr>
              <th>Roll / Student</th>
              <th>Current Marks</th>
              <?php if ($canEnterMarks || $canOverride): ?>
                <th>Enter / Override Marks</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($roster as $r): ?>
              <tr>
                <td>
                  <div class="cell-title"><?= h($r['student_name']) ?></div>
                  <div class="cell-sub mono"><?= h($r['roll_no']) ?></div>
                </td>
                <td class="mono">
                  <?= ($r['marks_obtained'] !== null) ? h($r['marks_obtained'] . ' / ' . $r['max_marks']) : 'Pending' ?>
                </td>
                <?php if ($canEnterMarks || $canOverride): ?>
                  <td>
                    <form method="post" action="<?= h(View::url('/exams/marks')) ?>" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="exam_id" value="<?= (int)$examId ?>">
                      <input type="hidden" name="subject_id" value="<?= (int)$subjectId ?>">
                      <input type="hidden" name="student_id" value="<?= (int)$r['student_id'] ?>">
                      <input class="input" type="number" step="0.5" min="0" name="marks_obtained" value="<?= h($r['marks_obtained'] ?? '') ?>" placeholder="Obtained" style="width:90px;padding:6px 8px;" required>
                      <input class="input" type="number" step="0.5" min="1" name="max_marks" value="<?= h($r['max_marks'] ?? '100') ?>" placeholder="Max" style="width:80px;padding:6px 8px;" required>
                      <?php if ($r['marks_obtained'] !== null && $canOverride): ?>
                        <input class="input" type="text" name="override_reason" placeholder="Override reason" style="width:150px;padding:6px 8px;" required>
                      <?php endif; ?>
                      <button type="submit" class="btn btn-primary" style="padding:7px 12px;font-size:.78rem;">Save</button>
                    </form>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php elseif ($selectedExam): ?>
      <div class="empty">No active enrolled students found in this exam batch and subject.</div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div>
      <h2>Recent Scoped Marks</h2>
      <p class="hint"><?= count($recentMarks) ?> record(s)</p>
    </div>
  </div>
  <?php if (!$recentMarks): ?>
    <div class="empty">No marks recorded yet in your scope.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Exam</th><th>Student</th><th>Subject</th><th>Score</th></tr></thead>
        <tbody>
          <?php foreach ($recentMarks as $m): ?>
            <tr>
              <td>
                <div class="cell-title"><?= h($m['exam_name']) ?></div>
                <div class="cell-sub mono"><?= h($m['exam_date'] ?? '') ?></div>
              </td>
              <td>
                <div class="cell-title"><?= h($m['student_name']) ?></div>
                <div class="cell-sub mono"><?= h($m['roll_no']) ?> &middot; <?= h($m['class_name'] ?? '') ?></div>
              </td>
              <td class="mono"><?= h($m['subject_code']) ?></td>
              <td class="mono cell-title"><?= h($m['marks_obtained'] . ' / ' . $m['max_marks']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
