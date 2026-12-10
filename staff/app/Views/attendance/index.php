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

<div class="card card-pad">
  <div class="card-head" style="padding:0 0 14px;border-bottom:1px solid var(--border-light);">
    <div>
      <h2>Roster Filter</h2>
      <p class="hint">Select subject, batch, and session date to load enrolled students.</p>
    </div>
  </div>
  <form method="get" action="<?= h(View::url('/attendance')) ?>" class="form-grid mt" style="grid-template-columns:repeat(4,minmax(0,1fr));align-items:end;">
    <label class="field">
      <span>Subject</span>
      <select class="input" name="subject_id" required>
        <?php foreach ($subjects as $sub): ?>
          <option value="<?= (int)$sub['id'] ?>" <?= ((int)$subjectId === (int)$sub['id']) ? 'selected' : '' ?>>
            <?= h($sub['code'] . ' · ' . $sub['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="field">
      <span>Batch</span>
      <select class="input" name="class_id" required>
        <?php foreach ($classes as $cls): ?>
          <option value="<?= (int)$cls['id'] ?>" <?= ((int)$classId === (int)$cls['id']) ? 'selected' : '' ?>>
            <?= h($cls['name'] . (!empty($cls['division']) ? ' ' . $cls['division'] : '')) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="field">
      <span>Date</span>
      <input class="input" type="date" name="date" value="<?= h($date) ?>" required>
    </label>
    <button type="submit" class="btn btn-primary">Load Roster</button>
  </form>
</div>

<?php if ($canMark): ?>
  <div class="card">
    <div class="card-head">
      <div>
        <h2>Mark Attendance &middot; <span class="mono"><?= h($date) ?></span></h2>
        <p class="hint"><?= count($roster) ?> enrolled student(s) in selected roster.</p>
      </div>
    </div>
    <?php if (!$roster): ?>
      <div class="empty">No active enrolled students found for this subject, batch, and scope.</div>
    <?php else: ?>
      <form method="post" action="<?= h(View::url('/attendance')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="subject_id" value="<?= (int)$subjectId ?>">
        <input type="hidden" name="class_id" value="<?= (int)$classId ?>">
        <input type="hidden" name="date" value="<?= h($date) ?>">

        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>Roll No</th>
                <th>Student</th>
                <th>Status</th>
                <th>Remarks</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($roster as $row): ?>
                <?php $sid = (int)$row['student_id']; $cur = $row['current_status'] ?: 'present'; ?>
                <tr>
                  <td class="mono"><?= h($row['roll_no']) ?></td>
                  <td class="cell-title"><?= h($row['student_name']) ?></td>
                  <td>
                    <select class="input" name="statuses[<?= $sid ?>]" style="width:140px;padding:7px 10px;">
                      <?php foreach (['present', 'absent', 'late', 'excused'] as $st): ?>
                        <option value="<?= h($st) ?>" <?= ($cur === $st) ? 'selected' : '' ?>><?= h(ucfirst($st)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <td>
                    <input class="input" type="text" name="remarks[<?= $sid ?>]" value="<?= h($row['current_remarks'] ?? '') ?>" placeholder="Optional remark">
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="card-pad" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap;border-top:1px solid var(--border-light);">
          <?php if ($canOverride): ?>
            <label class="field" style="flex:1;min-width:240px;">
              <span>Override Reason (required outside edit window)</span>
              <input class="input" type="text" name="override_reason" placeholder="Reason for backdated correction">
            </label>
          <?php endif; ?>
          <button type="submit" class="btn btn-primary">Submit Attendance</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <div>
      <h2>Recent Attendance Records</h2>
      <p class="hint">Latest <?= count($recent) ?> entries in your scope.</p>
    </div>
  </div>
  <?php if (!$recent): ?>
    <div class="empty">No attendance entries found.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Date</th><th>Student</th><th>Subject / Batch</th><th>Status</th><th>Remarks</th></tr></thead>
        <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td class="mono"><?= h($r['date']) ?></td>
              <td>
                <div class="cell-title"><?= h($r['student_name']) ?></div>
                <div class="cell-sub mono"><?= h($r['roll_no']) ?></div>
              </td>
              <td>
                <div class="mono"><?= h($r['subject_code']) ?></div>
                <div class="cell-sub"><?= h($r['class_name'] ?? '—') ?></div>
              </td>
              <td><span class="badge <?= ($r['status'] === 'present') ? '' : (($r['status'] === 'absent') ? 'badge-red' : 'badge-amber') ?>"><?= h($r['status']) ?></span></td>
              <td><?= h($r['remarks'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
