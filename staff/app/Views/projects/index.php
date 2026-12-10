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

<div class="card">
  <div class="card-head">
    <div>
      <h2>Student Project Requests</h2>
      <p class="hint"><?= count($applications ?? []) ?> request(s) submitted.</p>
    </div>
  </div>
  <?php if (empty($applications)): ?>
    <div class="empty">No project requests submitted yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Student</th><th>Project</th><th>Mode &amp; Repo</th><th>Status</th><?php if ($canManage): ?><th class="right">Decision</th><?php endif; ?></tr>
        </thead>
        <tbody>
          <?php foreach ($applications as $app): ?>
            <tr>
              <td><div class="cell-title"><?= h($app['student_name']) ?></div><div class="cell-sub mono"><?= h($app['roll_no']) ?></div></td>
              <td><div><?= h($app['project_title']) ?></div><div class="cell-sub"><?= h($app['company_name']) ?></div></td>
              <td>
                <div><?= h(ucfirst($app['collaboration_mode'])) ?></div>
                <?php if (!empty($app['repo_url'])): ?><div class="cell-sub"><a href="<?= h($app['repo_url']) ?>" target="_blank" rel="noopener noreferrer">Repo ↗</a></div><?php endif; ?>
              </td>
              <td><span class="badge"><?= h($app['status']) ?></span></td>
              <?php if ($canManage): ?>
                <td class="right">
                  <form method="post" action="<?= h(View::url('/projects/applications/' . (int)$app['id'] . '/status')) ?>" style="display:inline-flex;gap:6px;">
                    <?= csrf_field() ?>
                    <select class="input" name="status" style="width:auto;padding:4px 8px;">
                      <?php foreach (['pending', 'approved', 'completed', 'rejected'] as $st): ?>
                        <option value="<?= h($st) ?>" <?= $app['status'] === $st ? 'selected' : '' ?>><?= h(ucfirst($st)) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary" style="padding:4px 10px;font-size:12px;">Save</button>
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
