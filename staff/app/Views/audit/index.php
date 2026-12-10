<?php
declare(strict_types=1);

use App\Core\View;
?>
<div class="card card-pad">
  <form method="get" action="<?= h(View::url('/audit')) ?>" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;">
    <label class="field" style="width:280px;">
      <span>Filter by Action</span>
      <input class="input mono" type="text" name="action" value="<?= h($actionFilter) ?>" placeholder="e.g. access.denied or marks">
    </label>
    <button type="submit" class="btn btn-primary">Filter</button>
    <?php if ($actionFilter !== ''): ?>
      <a class="btn btn-ghost" href="<?= h(View::url('/audit')) ?>">Reset</a>
    <?php endif; ?>
  </form>
</div>

<div class="card">
  <div class="card-head">
    <div>
      <h2>Audit Trail</h2>
      <p class="hint">Showing <?= count($logs) ?> latest immutable event(s).</p>
    </div>
  </div>
  <?php if (!$logs): ?>
    <div class="empty">No audit log records match the filter.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Time</th>
            <th>Actor</th>
            <th>Action</th>
            <th>Target</th>
            <th>Details</th>
            <th>IP</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $log): ?>
            <tr>
              <td class="mono"><?= h($log['created_at']) ?></td>
              <td><?= h($log['actor_label']) ?></td>
              <td class="mono cell-title"><?= h($log['action']) ?></td>
              <td class="mono"><?= h($log['target_db'] . '.' . $log['entity'] . ($log['entity_id'] ? '#' . $log['entity_id'] : '')) ?></td>
              <td class="mono" style="max-width:340px;word-break:break-word;font-size:.75rem;">
                <?= h($log['after_json'] ?: ($log['meta'] ?: '—')) ?>
              </td>
              <td class="mono"><?= h($log['ip_address'] ?: '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
