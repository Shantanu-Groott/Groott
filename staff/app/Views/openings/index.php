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
      <h2>Post Opening</h2>
      <form method="post" action="<?= h(View::url('/openings')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field">
            <span>Company</span>
            <input class="input" type="text" name="company_name" required>
          </label>
          <label class="field">
            <span>Role Title</span>
            <input class="input" type="text" name="title" required>
          </label>
          <label class="field">
            <span>Track Codes</span>
            <input class="input mono" type="text" name="course_codes" value="CYB-401">
          </label>
          <label class="field">
            <span>Employment Type</span>
            <input class="input" type="text" name="employment_type" value="Full-time">
          </label>
          <label class="field">
            <span>Location</span>
            <input class="input" type="text" name="location" value="Remote">
          </label>
          <label class="field">
            <span>Deadline</span>
            <input class="input" type="date" name="deadline">
          </label>
          <label class="field span-2">
            <span>Skills</span>
            <input class="input" type="text" name="skills" placeholder="SIEM, Wireshark, Linux">
          </label>
          <label class="field">
            <span>Apply URL</span>
            <input class="input" type="url" name="application_url">
          </label>
          <label class="field">
            <span>Apply Email</span>
            <input class="input" type="email" name="application_email">
          </label>
          <label class="field span-2">
            <span>Description</span>
            <textarea class="input" name="description"></textarea>
          </label>
        </div>
        <button type="submit" class="btn btn-primary">Post Opening</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= !$canManage ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Job &amp; Internship Openings</h2>
        <p class="hint"><?= count($openings) ?> listing(s)</p>
      </div>
    </div>
    <?php if (!$openings): ?>
      <div class="empty">No openings listed yet.</div>
    <?php else: ?>
      <div class="item-list">
        <?php foreach ($openings as $op): ?>
          <div class="item">
            <div class="item-top">
              <div>
                <div class="item-eyebrow"><?= h($op['company_name']) ?> &middot; <?= h($op['employment_type']) ?></div>
                <div class="item-title"><?= h($op['title']) ?></div>
              </div>
              <?php if ($canManage): ?>
                <form method="post" action="<?= h(View::url('/openings/' . (int)$op['id'] . '/delete')) ?>">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn-link danger">Remove</button>
                </form>
              <?php endif; ?>
            </div>
            <?php if (!empty($op['description'])): ?>
              <div class="item-body"><?= nl2br(h($op['description'])) ?></div>
            <?php endif; ?>
            <div class="item-meta">
              <?= h($op['location']) ?> &middot; <span class="mono"><?= h($op['course_codes']) ?></span>
              <?php if (!empty($op['deadline'])): ?>
                &middot; Deadline <span class="mono"><?= h($op['deadline']) ?></span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
