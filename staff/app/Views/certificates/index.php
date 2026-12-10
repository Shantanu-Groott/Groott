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
  <?php if ($canManage): ?>
    <div class="card card-pad">
      <h2>Issue Certificate</h2>
      <form method="post" action="<?= h(View::url('/certificates')) ?>" class="stack mt">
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
          <span>Title</span>
          <input class="input" type="text" name="title" required placeholder="Course Completion Certificate">
        </label>
        <div class="form-grid">
          <label class="field">
            <span>Category</span>
            <select class="input" name="category">
              <option value="course">Course Completion</option>
              <option value="event">Event Participation</option>
              <option value="others">Others</option>
            </select>
          </label>
          <label class="field">
            <span>Issued On</span>
            <input class="input" type="date" name="issued_on" value="<?= date('Y-m-d') ?>">
          </label>
          <label class="field">
            <span>Subject (Optional)</span>
            <select class="input" name="subject_id">
              <option value="0">General / None</option>
              <?php foreach ($subjects as $sub): ?>
                <option value="<?= (int)$sub['id'] ?>"><?= h($sub['code'] . ' · ' . $sub['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Code (Auto if blank)</span>
            <input class="input mono" type="text" name="cert_code" placeholder="KLVT-2026-...">
          </label>
        </div>
        <label class="field">
          <span>Description</span>
          <textarea class="input" name="description" placeholder="For successfully completing..."></textarea>
        </label>
        <button type="submit" class="btn btn-primary">Issue Certificate</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= !$canManage ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Issued Certificates</h2>
        <p class="hint"><?= count($certificates) ?> credential(s) in scope.</p>
      </div>
    </div>
    <?php if (!$certificates): ?>
      <div class="empty">No certificates issued yet.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Code</th>
              <th>Student</th>
              <th>Title</th>
              <th>Issued On</th>
              <th>Status</th>
              <?php if ($canManage): ?>
                <th class="right">Action</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($certificates as $c): ?>
              <tr>
                <td class="mono"><?= h($c['cert_code']) ?></td>
                <td>
                  <div class="cell-title"><?= h($c['student_name']) ?></div>
                  <div class="cell-sub mono"><?= h($c['roll_no']) ?></div>
                </td>
                <td>
                  <div><?= h($c['title']) ?></div>
                  <?php if (!empty($c['subject_code'])): ?><div class="cell-sub mono"><?= h($c['subject_code']) ?></div><?php endif; ?>
                </td>
                <td class="mono"><?= h($c['issued_on']) ?></td>
                <td><span class="badge <?= ($c['status'] === 'active') ? '' : 'badge-amber' ?>"><?= h($c['status']) ?></span></td>
                <?php if ($canManage): ?>
                  <td class="right">
                    <form method="post" action="<?= h(View::url('/certificates/' . (int)$c['id'] . '/status')) ?>">
                      <?= csrf_field() ?>
                      <?php if ($c['status'] === 'active'): ?>
                        <button type="submit" name="status" value="revoked" class="btn-link danger">Revoke</button>
                      <?php else: ?>
                        <button type="submit" name="status" value="active" class="btn-link">Restore</button>
                      <?php endif; ?>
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
