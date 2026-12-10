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
      <h2>Post Company Project</h2>
      <form method="post" action="<?= h(View::url('/projects')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field">
            <span>Partner Company</span>
            <input class="input" type="text" name="company_name" required>
          </label>
          <label class="field">
            <span>Project Title</span>
            <input class="input" type="text" name="title" required>
          </label>
          <label class="field">
            <span>Track Codes</span>
            <input class="input mono" type="text" name="course_codes" value="CYB-401">
          </label>
          <label class="field">
            <span>Project Type</span>
            <input class="input" type="text" name="project_type" value="Live Project">
          </label>
          <label class="field">
            <span>Location</span>
            <input class="input" type="text" name="location" value="Remote">
          </label>
          <label class="field">
            <span>Engagement</span>
            <input class="input" type="text" name="engagement" value="Certificate / Stipend">
          </label>
          <label class="field span-2">
            <span>Required Skills</span>
            <input class="input" type="text" name="skills">
          </label>
          <label class="field">
            <span>Contact URL</span>
            <input class="input" type="url" name="contact_url">
          </label>
          <label class="field">
            <span>Contact Email</span>
            <input class="input" type="email" name="contact_email">
          </label>
          <label class="field span-2">
            <span>Brief Description</span>
            <textarea class="input" name="description"></textarea>
          </label>
        </div>
        <button type="submit" class="btn btn-primary">Post Project</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= !$canManage ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Company Projects</h2>
        <p class="hint"><?= count($projects) ?> brief(s)</p>
      </div>
    </div>
    <?php if (!$projects): ?>
      <div class="empty">No company projects listed yet.</div>
    <?php else: ?>
      <div class="item-list">
        <?php foreach ($projects as $pr): ?>
          <div class="item">
            <div class="item-top">
              <div>
                <div class="item-eyebrow"><?= h($pr['company_name']) ?> &middot; <?= h($pr['project_type']) ?></div>
                <div class="item-title"><?= h($pr['title']) ?></div>
              </div>
              <?php if ($canManage): ?>
                <form method="post" action="<?= h(View::url('/projects/' . (int)$pr['id'] . '/delete')) ?>">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn-link danger">Remove</button>
                </form>
              <?php endif; ?>
            </div>
            <?php if (!empty($pr['description'])): ?>
              <div class="item-body"><?= nl2br(h($pr['description'])) ?></div>
            <?php endif; ?>
            <div class="item-meta">
              <?= h($pr['location']) ?> &middot; <?= h($pr['engagement']) ?> &middot; <span class="mono"><?= h($pr['course_codes']) ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
