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
<?php if (!empty($inviteUrl)): ?>
  <div class="alert alert-warn">
    Invite activation link (one-time use, 48h): <span class="mono"><?= h($inviteUrl) ?></span>
  </div>
<?php endif; ?>

<div class="grid-split">
  <?php if ($canCreate || $editStaff !== null): ?>
    <div class="card card-pad">
      <h2><?= $editStaff ? 'Update Staff Account' : 'Create Staff Account' ?></h2>
      <p class="hint">Leave password empty on creation to issue a one-time invite link.</p>

      <form method="post" action="<?= h(View::url($editStaff ? '/staff/' . (int)$editStaff['id'] . '/update' : '/staff')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field">
            <span>Staff Code</span>
            <input class="input mono" type="text" name="staff_code" required value="<?= h($editStaff['staff_code'] ?? '') ?>" placeholder="STF-004">
          </label>
          <label class="field">
            <span>Username</span>
            <input class="input" type="text" name="username" required value="<?= h($editStaff['username'] ?? '') ?>">
          </label>
          <label class="field span-2">
            <span>Full Name</span>
            <input class="input" type="text" name="full_name" required value="<?= h($editStaff['full_name'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Email</span>
            <input class="input" type="email" name="email" required value="<?= h($editStaff['email'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Phone</span>
            <input class="input" type="text" name="phone" value="<?= h($editStaff['phone'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Access Template</span>
            <select class="input" name="role_id" required>
              <?php foreach ($roles as $role): ?>
                <option value="<?= (int)$role['id'] ?>" <?= ((int)($editStaff['role_id'] ?? 0) === (int)$role['id']) ? 'selected' : '' ?>>
                  <?= h($role['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Designation</span>
            <input class="input" type="text" name="designation" value="<?= h($editStaff['designation'] ?? '') ?>" placeholder="Instructor / Coordinator">
          </label>
          <label class="field">
            <span>Department</span>
            <select class="input" name="department_id">
              <option value="">All / Unassigned</option>
              <?php foreach ($departments as $dept): ?>
                <option value="<?= (int)$dept['id'] ?>" <?= ((int)($editStaff['department_id'] ?? 0) === (int)$dept['id']) ? 'selected' : '' ?>>
                  <?= h($dept['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Employment Type</span>
            <select class="input" name="employment_type">
              <?php foreach (['full_time' => 'Full Time', 'part_time' => 'Part Time', 'visiting' => 'Visiting'] as $k => $lbl): ?>
                <option value="<?= h($k) ?>" <?= (($editStaff['employment_type'] ?? 'full_time') === $k) ? 'selected' : '' ?>><?= h($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php if ($editStaff): ?>
            <label class="field">
              <span>Status</span>
              <select class="input" name="status">
                <?php foreach (['active', 'pending', 'suspended'] as $st): ?>
                  <option value="<?= h($st) ?>" <?= (($editStaff['status'] ?? 'active') === $st) ? 'selected' : '' ?>><?= h(ucfirst($st)) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          <?php else: ?>
            <label class="field">
              <span>Temporary Password (optional)</span>
              <input class="input" type="password" name="password" placeholder="Leave blank to invite">
            </label>
          <?php endif; ?>
          <label class="field span-2">
            <span>Confirm Your Password (required when assigning full access)</span>
            <input class="input" type="password" name="acting_password" placeholder="Your current password">
          </label>
        </div>

        <div style="display:flex;gap:8px;">
          <button type="submit" class="btn btn-primary"><?= $editStaff ? 'Save Account' : 'Create Account' ?></button>
          <?php if ($editStaff): ?>
            <a class="btn btn-ghost" href="<?= h(View::url('/staff')) ?>">Cancel</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= (!$canCreate && $editStaff === null) ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Staff Accounts</h2>
        <p class="hint"><?= count($staffList) ?> active or pending accounts.</p>
      </div>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Code / Member</th>
            <th>Email / Username</th>
            <th>Designation</th>
            <th>Status</th>
            <?php if ($canUpdate || $canDelete): ?>
              <th class="right">Actions</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($staffList as $st): ?>
            <tr>
              <td>
                <div class="cell-title"><?= h($st['full_name']) ?></div>
                <div class="cell-sub mono"><?= h($st['staff_code']) ?></div>
              </td>
              <td>
                <div><?= h($st['email']) ?></div>
                <div class="cell-sub mono"><?= h($st['username']) ?></div>
              </td>
              <td><?= h($st['designation'] ?: '—') ?></td>
              <td>
                <span class="badge <?= ($st['status'] ?? '') === 'active' ? '' : (($st['status'] ?? '') === 'pending' ? 'badge-blue' : 'badge-amber') ?>">
                  <?= h($st['status']) ?>
                </span>
              </td>
              <?php if ($canUpdate || $canDelete): ?>
                <td class="right">
                  <?php if ($canUpdate): ?>
                    <a class="btn-link" href="<?= h(View::url('/staff?edit_id=' . (int)$st['id'])) ?>">Edit</a>
                  <?php endif; ?>
                  <?php if ($canDelete): ?>
                    <form method="post" action="<?= h(View::url('/staff/' . (int)$st['id'] . '/delete')) ?>" style="display:inline;">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-link danger" onclick="return confirm('Archive this staff account and terminate all active sessions?');">Archive</button>
                    </form>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
