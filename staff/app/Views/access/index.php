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

<div class="grid-2">
  <?php if ($canManagePolicies): ?>
    <div class="card card-pad">
      <h2>Grant Scoped Access Policy</h2>
      <p class="hint">Combine permissions with an exact scope boundary. Incompatible permissions cannot be paired with narrower scopes.</p>

      <form method="post" action="<?= h(View::url('/access/policies')) ?>" class="stack mt" id="policy-builder-form">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field">
            <span>Staff Member</span>
            <select class="input" name="staff_id" required>
              <option value="">Select member</option>
              <?php foreach ($staffList as $st): ?>
                <option value="<?= (int)$st['id'] ?>" <?= ((int)$previewId === (int)$st['id']) ? 'selected' : '' ?>>
                  <?= h($st['full_name'] . ' (' . $st['staff_code'] . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Policy Title</span>
            <input class="input" type="text" name="name" required placeholder="Batch A Attendance Control">
          </label>
          <label class="field">
            <span>Scope Type</span>
            <select class="input" name="scope_kind" id="scope-kind-select">
              <option value="all">All Subjects &amp; Batches</option>
              <option value="subject">Single Subject</option>
              <option value="class">Single Batch</option>
              <option value="subject_class">Exact Subject + Batch</option>
            </select>
          </label>
          <label class="field">
            <span>Subject (for subject / subject+batch)</span>
            <select class="input" name="subject_id" id="scope-subject-select">
              <option value="0">— Any —</option>
              <?php foreach ($subjects as $sub): ?>
                <option value="<?= (int)$sub['id'] ?>"><?= h($sub['code'] . ' · ' . $sub['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Batch (for batch / subject+batch)</span>
            <select class="input" name="class_id" id="scope-class-select">
              <option value="0">— Any —</option>
              <?php foreach ($classes as $cls): ?>
                <option value="<?= (int)$cls['id'] ?>"><?= h($cls['name'] . (!empty($cls['division']) ? ' ' . $cls['division'] : '')) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Valid From (Optional)</span>
            <input class="input" type="date" name="valid_from">
          </label>
          <label class="field">
            <span>Valid Until (Optional)</span>
            <input class="input" type="date" name="valid_until">
          </label>
          <label class="field span-2">
            <span>Note</span>
            <input class="input" type="text" name="note" placeholder="Reason or ticket reference">
          </label>
        </div>

        <div>
          <span style="display:block;font-size:.75rem;font-weight:700;color:#3b5343;margin-bottom:8px;">Permissions</span>
          <div class="chips" id="perm-chips">
            <?php foreach ($permMatrix as $perm): ?>
              <label class="chip"
                     data-dim="<?= h($perm['scope_dim']) ?>"
                     data-all="<?= $perm['compat_all'] ? '1' : '0' ?>"
                     data-subject="<?= $perm['compat_sub'] ? '1' : '0' ?>"
                     data-class="<?= $perm['compat_cls'] ? '1' : '0' ?>"
                     data-subject_class="<?= $perm['compat_sc'] ? '1' : '0' ?>">
                <input type="checkbox" name="permission_ids[]" value="<?= (int)$perm['id'] ?>">
                <span><?= h($perm['label']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <button type="submit" class="btn btn-primary">Save Policy</button>
      </form>
    </div>
  <?php endif; ?>

  <?php if ($canManageAssignments): ?>
    <div class="card card-pad">
      <h2>Assign Faculty Teaching Scope</h2>
      <p class="hint">Active teaching assignments automatically scope subject &amp; batch permissions.</p>

      <form method="post" action="<?= h(View::url('/access/assignments')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field">
            <span>Staff Member</span>
            <select class="input" name="staff_id" required>
              <option value="">Select member</option>
              <?php foreach ($staffList as $st): ?>
                <option value="<?= (int)$st['id'] ?>"><?= h($st['full_name'] . ' (' . $st['staff_code'] . ')') ?></option>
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
          <label class="field">
            <span>Batch</span>
            <select class="input" name="class_id" required>
              <option value="">Select batch</option>
              <?php foreach ($classes as $cls): ?>
                <option value="<?= (int)$cls['id'] ?>"><?= h($cls['name'] . (!empty($cls['division']) ? ' ' . $cls['division'] : '')) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Academic Year</span>
            <select class="input" name="academic_year_id" required>
              <?php foreach ($academicYears as $ay): ?>
                <option value="<?= (int)$ay['id'] ?>"><?= h($ay['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Instruction Role</span>
            <select class="input" name="role_in_course">
              <option value="primary">Primary Instructor</option>
              <option value="co_teacher">Co-Teacher</option>
              <option value="lab_instructor">Lab Instructor</option>
              <option value="guest">Guest</option>
            </select>
          </label>
          <label class="field">
            <span>Starts On</span>
            <input class="input" type="date" name="starts_on" value="<?= date('Y-m-d') ?>">
          </label>
          <label class="field span-2">
            <span>Ends On (Optional)</span>
            <input class="input" type="date" name="ends_on">
          </label>
        </div>

        <button type="submit" class="btn btn-primary">Save Assignment</button>
      </form>
    </div>
  <?php endif; ?>
</div>

<div class="card card-pad">
  <div class="card-head" style="padding:0 0 14px;border-bottom:1px solid var(--border-light);">
    <div>
      <h2>Effective Access Preview</h2>
      <p class="hint">Inspect exact permissions and scope filters resolved for any account.</p>
    </div>
    <form method="get" action="<?= h(View::url('/access')) ?>" style="display:flex;gap:8px;align-items:center;">
      <select class="input" name="preview_staff_id" style="width:260px;">
        <option value="0">Choose staff account...</option>
        <?php foreach ($staffList as $st): ?>
          <option value="<?= (int)$st['id'] ?>" <?= ((int)$previewId === (int)$st['id']) ? 'selected' : '' ?>>
            <?= h($st['full_name'] . ' (' . $st['staff_code'] . ')') ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-ghost">Preview</button>
    </form>
  </div>

  <?php if ($previewAccess !== null): ?>
    <div class="mt">
      <?php if ($previewAccess->isSuper): ?>
        <div class="alert alert-success">Unrestricted full portal access across all subjects, batches, and operations.</div>
      <?php elseif (!$previewAccess->permissions): ?>
        <div class="alert alert-warn">No effective permissions currently granted (check policies or active teaching assignments).</div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>Permission Code</th>
                <th>Resolved Scopes</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($previewAccess->permissions as $code => $scopes): ?>
                <tr>
                  <td class="mono cell-title"><?= h($code) ?></td>
                  <td class="mono">
                    <?php
                    $parts = [];
                    foreach ($scopes as $sc) {
                        if ($sc['scope_kind'] === 'all') {
                            $parts[] = 'ALL';
                        } elseif ($sc['scope_kind'] === 'subject') {
                            $parts[] = 'subject#' . $sc['subject_id'];
                        } elseif ($sc['scope_kind'] === 'class') {
                            $parts[] = 'batch#' . $sc['class_id'];
                        } else {
                            $parts[] = 'subject#' . $sc['subject_id'] . '@batch#' . $sc['class_id'];
                        }
                    }
                    echo h(implode(', ', $parts));
                    ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-head">
      <div>
        <h2>Active &amp; Historical Policies</h2>
        <p class="hint"><?= count($policies) ?> policy record(s)</p>
      </div>
    </div>
    <?php if (!$policies): ?>
      <div class="empty">No custom policies created yet.</div>
    <?php else: ?>
      <div class="item-list">
        <?php foreach ($policies as $pol): ?>
          <div class="item">
            <div class="item-top">
              <div>
                <div class="item-eyebrow"><?= h($pol['staff_name'] . ' · ' . $pol['staff_code']) ?></div>
                <div class="item-title"><?= h($pol['name']) ?></div>
              </div>
              <span class="badge <?= ($pol['status'] ?? '') === 'active' ? '' : 'badge-grey' ?>"><?= h($pol['status']) ?></span>
            </div>
            <div class="item-meta">
              Permissions:
              <?= h(implode(', ', array_map(static fn(array $p): string => (string)$p['code'], $pol['permissions'] ?? []))) ?>
            </div>
            <div class="item-meta">
              Scopes:
              <?= h(implode(', ', array_map(static fn(array $s): string => (string)(($s['label'] ?? '') !== '' ? $s['label'] : ($s['scope_kind'] ?? 'all')), $pol['scopes'] ?? []))) ?>
            </div>
            <?php if ($canManagePolicies): ?>
              <div style="display:flex;gap:8px;margin-top:10px;">
                <form method="post" action="<?= h(View::url('/access/policies/' . (int)$pol['id'] . '/status')) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="status" value="<?= ($pol['status'] === 'active') ? 'disabled' : 'active' ?>">
                  <button type="submit" class="btn-link"><?= ($pol['status'] === 'active') ? 'Disable' : 'Activate' ?></button>
                </form>
                <form method="post" action="<?= h(View::url('/access/policies/' . (int)$pol['id'] . '/delete')) ?>">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn-link danger" onclick="return confirm('Delete this policy?');">Delete</button>
                </form>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head">
      <div>
        <h2>Teaching Assignments</h2>
        <p class="hint"><?= count($assignments) ?> record(s)</p>
      </div>
    </div>
    <?php if (!$assignments): ?>
      <div class="empty">No teaching assignments recorded yet.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Member</th>
              <th>Subject / Batch</th>
              <th>Status</th>
              <?php if ($canManageAssignments): ?>
                <th class="right">Action</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($assignments as $ta): ?>
              <tr>
                <td>
                  <div class="cell-title"><?= h($ta['staff_name']) ?></div>
                  <div class="cell-sub mono"><?= h($ta['staff_code']) ?></div>
                </td>
                <td class="mono">subject#<?= (int)$ta['subject_id'] ?> @ batch#<?= (int)$ta['class_id'] ?></td>
                <td><span class="badge <?= ($ta['status'] === 'active') ? '' : 'badge-grey' ?>"><?= h($ta['status']) ?></span></td>
                <?php if ($canManageAssignments): ?>
                  <td class="right">
                    <?php if ($ta['status'] === 'active'): ?>
                      <form method="post" action="<?= h(View::url('/access/assignments/' . (int)$ta['id'] . '/end')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-link danger">End</button>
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

<script>
(function () {
  var scopeSelect = document.getElementById('scope-kind-select');
  var chips = document.querySelectorAll('#perm-chips .chip');
  if (!scopeSelect || !chips.length) return;
  function refreshCompatibility() {
    var kind = scopeSelect.value;
    chips.forEach(function (chip) {
      var ok = chip.getAttribute('data-' + kind) === '1';
      var cb = chip.querySelector('input[type="checkbox"]');
      cb.disabled = !ok;
      if (!ok) cb.checked = false;
      chip.style.opacity = ok ? '1' : '0.45';
    });
  }
  scopeSelect.addEventListener('change', refreshCompatibility);
  refreshCompatibility();
})();
</script>
