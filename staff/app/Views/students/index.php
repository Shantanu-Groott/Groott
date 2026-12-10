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
  <?php if ($canManage || $editStudent !== null): ?>
    <div class="card card-pad">
      <h2><?= $editStudent ? 'Edit Student' : 'Add Student' ?></h2>
      <p class="hint">Manage student enrollment, batch assignment, and portal status.</p>

      <form method="post" action="<?= h(View::url($editStudent ? '/students/' . (int)$editStudent['id'] . '/update' : '/students')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field">
            <span>Full Name</span>
            <input class="input" type="text" name="name" required value="<?= h($editStudent['name'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Roll No</span>
            <input class="input" type="text" name="roll_no" required value="<?= h($editStudent['roll_no'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Email</span>
            <input class="input" type="email" name="email" required value="<?= h($editStudent['email'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Phone</span>
            <input class="input" type="text" name="phone" value="<?= h($editStudent['phone'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Batch</span>
            <select class="input" name="class_id" required>
              <option value="">Select batch</option>
              <?php foreach ($classes as $cls): ?>
                <option value="<?= (int)$cls['id'] ?>" <?= ((int)($editStudent['class_id'] ?? 0) === (int)$cls['id']) ? 'selected' : '' ?>>
                  <?= h($cls['name'] . (!empty($cls['division']) ? ' ' . $cls['division'] : '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php if (!$editStudent): ?>
            <label class="field">
              <span>Initial Subject (Optional)</span>
              <select class="input" name="subject_id">
                <option value="0">None</option>
                <?php foreach ($subjects as $sub): ?>
                  <option value="<?= (int)$sub['id'] ?>"><?= h($sub['code'] . ' · ' . $sub['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          <?php endif; ?>
          <label class="field">
            <span>Track</span>
            <input class="input" type="text" name="track_enrolled" value="<?= h($editStudent['track_enrolled'] ?? 'Cybersecurity') ?>">
          </label>
          <label class="field">
            <span>Date of Birth</span>
            <input class="input" type="date" name="dob" value="<?= h($editStudent['dob'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Guardian Name</span>
            <input class="input" type="text" name="guardian_name" value="<?= h($editStudent['guardian_name'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Guardian Phone</span>
            <input class="input" type="text" name="guardian_phone" value="<?= h($editStudent['guardian_phone'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Account Status</span>
            <select class="input" name="account_status">
              <?php foreach (['active', 'inactive', 'suspended'] as $st): ?>
                <option value="<?= h($st) ?>" <?= (($editStudent['account_status'] ?? 'active') === $st) ? 'selected' : '' ?>>
                  <?= h(ucfirst($st)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span><?= $editStudent ? 'New Password (optional)' : 'Password (8+ chars)' ?></span>
            <input class="input" type="password" name="password" <?= $editStudent ? '' : 'required minlength="8"' ?>>
          </label>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="submit" class="btn btn-primary"><?= $editStudent ? 'Save Changes' : 'Create Student' ?></button>
          <?php if ($editStudent): ?>
            <a class="btn btn-ghost" href="<?= h(View::url('/students')) ?>">Cancel</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= (!$canManage && $editStudent === null) ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Student Directory</h2>
        <p class="hint"><?= count($students) ?> record(s) in current scope.</p>
      </div>
      <?php if ($canExport): ?>
        <a class="btn btn-ghost" href="<?= h(View::url('/students/export')) ?>">Export CSV</a>
      <?php endif; ?>
    </div>
    <?php if (!$students): ?>
      <div class="empty">No student records available in your scope.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Roll / Name</th>
              <th>Batch</th>
              <th>Track</th>
              <?php if ($includeSensitive): ?>
                <th>Guardian</th>
              <?php endif; ?>
              <th>Status</th>
              <?php if (can('students.update') || can('students.delete')): ?>
                <th class="right">Actions</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($students as $s): ?>
              <tr>
                <td>
                  <div class="cell-title"><?= h($s['name']) ?></div>
                  <div class="cell-sub mono"><?= h($s['roll_no']) ?> &middot; <?= h($s['email']) ?></div>
                </td>
                <td><?= h(($s['class_name'] ?? '—') . (!empty($s['division']) ? ' ' . $s['division'] : '')) ?></td>
                <td><?= h($s['track_enrolled'] ?? '—') ?></td>
                <?php if ($includeSensitive): ?>
                  <td>
                    <div><?= h($s['guardian_name'] ?? '—') ?></div>
                    <div class="cell-sub mono"><?= h($s['guardian_phone'] ?? '') ?></div>
                  </td>
                <?php endif; ?>
                <td>
                  <span class="badge <?= ($s['account_status'] ?? '') === 'active' ? '' : 'badge-amber' ?>">
                    <?= h($s['account_status'] ?? 'active') ?>
                  </span>
                </td>
                <?php if (can('students.update') || can('students.delete')): ?>
                  <td class="right">
                    <?php if (can('students.update')): ?>
                      <a class="btn-link" href="<?= h(View::url('/students?edit_id=' . (int)$s['id'])) ?>">Edit</a>
                    <?php endif; ?>
                    <?php if (can('students.delete')): ?>
                      <form method="post" action="<?= h(View::url('/students/' . (int)$s['id'] . '/delete')) ?>" style="display:inline;">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-link danger" onclick="return confirm('Suspend and archive this student?');">Archive</button>
                      </form>
                    <?php endif; ?>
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
