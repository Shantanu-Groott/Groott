<?php
declare(strict_types=1);

use App\Core\Session;
use App\Core\View;
?>
<?php if ($message !== ''): ?>
  <div class="alert alert-success"><?= h($message) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= h($error) ?></div>
<?php endif; ?>

<div class="grid-split">
  <?php if ($canCreate): ?>
    <div class="card card-pad">
      <h2>Schedule Session</h2>
      <p class="hint">Time-slot overlap within a batch is checked automatically.</p>

      <form method="post" action="<?= h(View::url('/lectures')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field span-2">
            <span>Session Title</span>
            <input class="input" type="text" name="title" required placeholder="Lab 4: Packet Analysis with Wireshark">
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
            <span>Date</span>
            <input class="input" type="date" name="session_date" required value="<?= date('Y-m-d') ?>">
          </label>
          <label class="field">
            <span>Start Time</span>
            <input class="input" type="time" name="start_time" required value="10:00">
          </label>
          <label class="field">
            <span>Duration (min)</span>
            <input class="input" type="number" name="duration_min" value="90" min="15" max="480" required>
          </label>
          <label class="field">
            <span>Room / Lab Code</span>
            <input class="input mono" type="text" name="room_code" value="SEC-LAB-804">
          </label>
          <label class="field">
            <span>Presenter</span>
            <input class="input" type="text" name="presenter_name" value="<?= h(Session::staffName()) ?>">
          </label>
          <label class="field">
            <span>Status</span>
            <select class="input" name="status">
              <option value="scheduled">Scheduled</option>
              <option value="live">Live Now</option>
            </select>
          </label>
          <label class="field span-2">
            <span>Join URL</span>
            <input class="input" type="url" name="meeting_url" placeholder="https://meet.google.com/...">
          </label>
          <label class="field span-2">
            <span>Description</span>
            <textarea class="input" name="description"></textarea>
          </label>
        </div>
        <button type="submit" class="btn btn-primary">Schedule Session</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= !$canCreate ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Scheduled &amp; Live Sessions</h2>
        <p class="hint"><?= count($lectures) ?> session(s) in current scope.</p>
      </div>
    </div>
    <?php if (!$lectures): ?>
      <div class="empty">No lecture sessions available in your scope.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Session</th>
              <th>Subject / Batch</th>
              <th>Schedule</th>
              <th>Status</th>
              <?php if ($canUpdate): ?>
                <th class="right">Update Status</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($lectures as $lc): ?>
              <tr>
                <td>
                  <div class="cell-title"><?= h($lc['title']) ?></div>
                  <div class="cell-sub">
                    <?= h($lc['presenter_name'] ?: 'Faculty') ?> &middot; <span class="mono"><?= h($lc['room_code'] ?? '') ?></span>
                    <?php if (!empty($lc['meeting_url'])): ?>
                      &middot; <a href="<?= h($lc['meeting_url']) ?>" target="_blank" rel="noopener">Join</a>
                    <?php endif; ?>
                  </div>
                </td>
                <td>
                  <div class="mono"><?= h($lc['subject_code'] ?? '—') ?></div>
                  <div class="cell-sub"><?= h($lc['class_name'] ?? '—') ?></div>
                </td>
                <td class="mono">
                  <div><?= h($lc['scheduled_at']) ?></div>
                  <div class="cell-sub"><?= (int)$lc['duration_minutes'] ?> min</div>
                </td>
                <td>
                  <span class="badge <?= ($lc['status'] === 'live') ? 'badge-red' : (($lc['status'] === 'scheduled') ? 'badge-blue' : 'badge-grey') ?>">
                    <?= h($lc['status']) ?>
                  </span>
                </td>
                <?php if ($canUpdate): ?>
                  <td class="right">
                    <form method="post" action="<?= h(View::url('/lectures/' . (int)$lc['id'] . '/status')) ?>" style="display:inline-flex;gap:6px;">
                      <?= csrf_field() ?>
                      <select class="input" name="status" style="width:auto;padding:5px 8px;font-size:.78rem;">
                        <?php foreach (['scheduled', 'live', 'completed'] as $st): ?>
                          <option value="<?= h($st) ?>" <?= ($lc['status'] === $st) ? 'selected' : '' ?>><?= h(ucfirst($st)) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit" class="btn-link">Save</button>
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
