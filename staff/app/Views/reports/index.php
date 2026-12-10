<?php
declare(strict_types=1);

use App\Core\View;
?>
<div class="card card-pad">
  <div class="card-head" style="padding:0 0 14px;border-bottom:1px solid var(--border-light);">
    <div>
      <h2>Filter &amp; Exports</h2>
      <p class="hint">Summaries are filtered strictly to your active permission scope.</p>
    </div>
    <?php if ($canExport): ?>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if ($canAtt): ?>
          <a class="btn btn-ghost" href="<?= h(View::url('/reports/attendance.csv?from=' . urlencode($fromDate) . '&to=' . urlencode($toDate))) ?>">Export Attendance CSV</a>
        <?php endif; ?>
        <?php if ($canAcad): ?>
          <a class="btn btn-ghost" href="<?= h(View::url('/reports/marks.csv')) ?>">Export Marks CSV</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <form method="get" action="<?= h(View::url('/reports')) ?>" class="form-grid mt" style="grid-template-columns:repeat(3,minmax(0,1fr));align-items:end;">
    <label class="field">
      <span>From Date</span>
      <input class="input" type="date" name="from" value="<?= h($fromDate) ?>">
    </label>
    <label class="field">
      <span>To Date</span>
      <input class="input" type="date" name="to" value="<?= h($toDate) ?>">
    </label>
    <button type="submit" class="btn btn-primary">Apply Window</button>
  </form>
</div>

<?php if ($canAtt): ?>
  <div class="card">
    <div class="card-head">
      <div><h2>Attendance Summary</h2></div>
    </div>
    <?php if (!$attendanceSummary): ?>
      <div class="empty">No attendance summary rows in scope.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Subject</th>
              <th>Batch</th>
              <th>Records</th>
              <th>Present</th>
              <th>Absent</th>
              <th>Late / Excused</th>
              <th>Rate</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($attendanceSummary as $r): ?>
              <?php $tot = max(1, (int)$r['total_records']); $pct = round(((int)$r['present_count'] / $tot) * 100, 1); ?>
              <tr>
                <td>
                  <div class="cell-title"><?= h($r['subject_name']) ?></div>
                  <div class="cell-sub mono"><?= h($r['subject_code']) ?></div>
                </td>
                <td><?= h($r['class_name'] ?? 'All') ?></td>
                <td class="mono"><?= (int)$r['total_records'] ?></td>
                <td class="mono"><?= (int)$r['present_count'] ?></td>
                <td class="mono"><?= (int)$r['absent_count'] ?></td>
                <td class="mono"><?= (int)$r['other_count'] ?></td>
                <td class="mono cell-title"><?= h($pct) ?>%</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($canAcad): ?>
  <div class="card">
    <div class="card-head">
      <div><h2>Assessment Performance Summary</h2></div>
    </div>
    <?php if (!$marksSummary): ?>
      <div class="empty">No exam mark summaries in scope.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr><th>Subject</th><th>Exam</th><th>Graded Students</th><th>Average Score</th></tr>
          </thead>
          <tbody>
            <?php foreach ($marksSummary as $m): ?>
              <tr>
                <td>
                  <div class="cell-title"><?= h($m['subject_name']) ?></div>
                  <div class="cell-sub mono"><?= h($m['subject_code']) ?></div>
                </td>
                <td><?= h($m['exam_name']) ?></td>
                <td class="mono"><?= (int)$m['graded_count'] ?></td>
                <td class="mono cell-title"><?= h($m['avg_pct'] ?? '0') ?>%</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
