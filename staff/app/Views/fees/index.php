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
      <h2>Issue Fee Invoice</h2>
      <form method="post" action="<?= h(View::url('/fees')) ?>" class="stack mt">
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
          <span>Invoice Title</span>
          <input class="input" type="text" name="title" required placeholder="Term 2 Lab Fee">
        </label>
        <div class="form-grid">
          <label class="field">
            <span>Amount</span>
            <input class="input" type="number" step="0.01" min="1" name="amount" required>
          </label>
          <label class="field">
            <span>Due Date</span>
            <input class="input" type="date" name="due_date" required value="<?= date('Y-m-d', strtotime('+14 days')) ?>">
          </label>
        </div>
        <button type="submit" class="btn btn-primary">Create Invoice</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= !$canManage ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Fee Invoices</h2>
        <p class="hint"><?= count($fees) ?> invoice(s) in scope.</p>
      </div>
    </div>
    <?php if (!$fees): ?>
      <div class="empty">No fee records found in your scope.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Student</th>
              <th>Title</th>
              <th>Amount / Paid</th>
              <th>Due Date</th>
              <th>Status</th>
              <?php if ($canManage): ?>
                <th class="right">Action</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($fees as $f): ?>
              <tr>
                <td>
                  <div class="cell-title"><?= h($f['student_name']) ?></div>
                  <div class="cell-sub mono"><?= h($f['roll_no']) ?></div>
                </td>
                <td><?= h($f['title']) ?></td>
                <td class="mono"><?= number_format((float)$f['amount'], 2) ?> / <?= number_format((float)$f['paid_amount'], 2) ?></td>
                <td class="mono"><?= h($f['due_date']) ?></td>
                <td><span class="badge <?= ($f['status'] === 'paid') ? '' : 'badge-amber' ?>"><?= h($f['status']) ?></span></td>
                <?php if ($canManage): ?>
                  <td class="right">
                    <form method="post" action="<?= h(View::url('/fees/' . (int)$f['id'] . '/delete')) ?>">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-link danger" onclick="return confirm('Delete invoice?');">Delete</button>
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
      <h2>Payment Submissions &amp; Verification</h2>
      <p class="hint"><?= count($payments ?? []) ?> transaction(s) in scope.</p>
    </div>
  </div>
  <?php if (empty($payments)): ?>
    <div class="empty">No payment submissions recorded yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Student</th>
            <th>Invoice</th>
            <th>Method &amp; Ref</th>
            <th>Amount</th>
            <th>Status</th>
            <?php if ($canManage): ?>
              <th class="right">Verification</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($payments as $p): ?>
            <tr>
              <td>
                <div class="cell-title"><?= h($p['student_name']) ?></div>
                <div class="cell-sub mono"><?= h($p['roll_no']) ?></div>
              </td>
              <td><?= h($p['fee_title']) ?></td>
              <td>
                <div><?= h($p['method']) ?></div>
                <div class="cell-sub mono"><?= h($p['txn_ref'] ?? '—') ?></div>
              </td>
              <td class="mono"><?= number_format((float)$p['amount'], 2) ?></td>
              <td>
                <span class="badge <?= ($p['status'] === 'verified') ? '' : 'badge-amber' ?>"><?= h($p['status']) ?></span>
              </td>
              <?php if ($canManage): ?>
                <td class="right">
                  <?php if (($p['status'] ?? '') === 'pending_verification'): ?>
                    <form method="post" action="<?= h(View::url('/fees/payments/' . (int)$p['id'] . '/review')) ?>" style="display:inline-flex;gap:6px;">
                      <?= csrf_field() ?>
                      <button type="submit" name="decision" value="verified" class="btn btn-primary" style="padding:4px 10px;font-size:12px;">Verify</button>
                      <button type="submit" name="decision" value="rejected" class="btn-link danger">Reject</button>
                    </form>
                  <?php else: ?>
                    <span class="hint"><?= h($p['verified_by'] ?? 'System') ?></span>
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
