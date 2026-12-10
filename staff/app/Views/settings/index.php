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
  <?php if ($canManageSettings): ?>
    <div class="card card-pad">
      <h2>Operational &amp; Student Portal Settings</h2>
      <p class="hint">Configure edit windows, portal availability, and public student banner.</p>

      <form method="post" action="<?= h(View::url('/settings')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <label class="field">
          <span>Attendance Edit Window (days before override reason required)</span>
          <input class="input" type="number" name="attendance_edit_window_days" min="0" max="90" value="<?= h($attendanceWindow) ?>" required>
        </label>
        <label class="field">
          <span>Support Email</span>
          <input class="input" type="email" name="support_email" value="<?= h($supportEmail) ?>" required>
        </label>
        <label class="field">
          <span>Student Portal Status</span>
          <select class="input" name="portal_status">
            <option value="operational" <?= ($portalStatus === 'operational') ? 'selected' : '' ?>>Operational</option>
            <option value="maintenance" <?= ($portalStatus === 'maintenance') ? 'selected' : '' ?>>Maintenance</option>
          </select>
        </label>
        <label class="field">
          <span>Global Student Portal Banner (optional)</span>
          <input class="input" type="text" name="banner_notice" value="<?= h($bannerNotice) ?>">
        </label>
        <button type="submit" class="btn btn-primary">Save Settings</button>
      </form>
    </div>
  <?php endif; ?>

  <?php if ($canViewIntegrity): ?>
    <div class="card card-pad">
      <h2>Cross-DB Integrity Check</h2>
      <p class="hint">Validates references across staff, student, and content databases (<?= h($integrityReport['checked_at'] ?: 'just now') ?>).</p>

      <div class="mt">
        <?php if (!empty($integrityReport['ok'])): ?>
          <div class="alert alert-success">All cross-database links and role invariants passed cleanly.</div>
        <?php else: ?>
          <div class="alert alert-error"><?= count($integrityReport['issues'] ?? []) ?> integrity issue(s) detected:</div>
          <div class="item-list" style="padding:12px 0 0;">
            <?php foreach (($integrityReport['issues'] ?? []) as $issue): ?>
              <div class="item">
                <div class="item-eyebrow"><?= h($issue['severity']) ?> &middot; <?= h($issue['domain']) ?></div>
                <div class="item-body" style="margin-top:4px;"><?= h($issue['detail']) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php if ($canManageOutbox): ?>
  <div class="card">
    <div class="card-head">
      <div>
        <h2>Outbox Synchronization Queue</h2>
        <p class="hint">
          Pending: <span class="mono"><?= (int)$outboxStats['pending'] ?></span> &middot;
          Done: <span class="mono"><?= (int)$outboxStats['done'] ?></span> &middot;
          Failed: <span class="mono"><?= (int)$outboxStats['failed'] ?></span>
        </p>
      </div>
      <form method="post" action="<?= h(View::url('/settings/outbox/process')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-primary">Process Pending Batch</button>
      </form>
    </div>
    <?php if (!$outboxEvents): ?>
      <div class="empty">No outbox events queued yet.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr><th>ID</th><th>Event</th><th>Target DB</th><th>Status</th><th>Attempts</th><th>Last Error</th><th class="right">Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($outboxEvents as $ev): ?>
              <tr>
                <td class="mono">#<?= (int)$ev['id'] ?></td>
                <td class="mono cell-title"><?= h($ev['event']) ?></td>
                <td class="mono"><?= h($ev['target_db']) ?></td>
                <td><span class="badge <?= ($ev['status'] === 'done') ? '' : (($ev['status'] === 'failed') ? 'badge-red' : 'badge-amber') ?>"><?= h($ev['status']) ?></span></td>
                <td class="mono"><?= (int)$ev['attempts'] ?></td>
                <td class="cell-sub"><?= h($ev['last_error'] ?: '—') ?></td>
                <td class="right">
                  <?php if ($ev['status'] === 'failed'): ?>
                    <form method="post" action="<?= h(View::url('/settings/outbox/' . (int)$ev['id'] . '/retry')) ?>">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-link">Retry</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
