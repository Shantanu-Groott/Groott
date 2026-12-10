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
  <?php if ($canPublish): ?>
    <div class="card card-pad">
      <h2>Publish Notice</h2>
      <form method="post" action="<?= h(View::url('/notices')) ?>" class="stack mt">
        <?= csrf_field() ?>
        <label class="field">
          <span>Title</span>
          <input class="input" type="text" name="title" required>
        </label>
        <label class="field">
          <span>Category</span>
          <select class="input" name="category">
            <?php foreach ($categories as $cat): ?>
              <option value="<?= h($cat) ?>"><?= h($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Body</span>
          <textarea class="input" name="content" required></textarea>
        </label>
        <label class="check">
          <input type="checkbox" name="is_urgent" value="1">
          <span>Mark as Urgent</span>
        </label>
        <button type="submit" class="btn btn-primary">Publish Notice</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card" <?= !$canPublish ? 'style="grid-column:1/-1;"' : '' ?>>
    <div class="card-head">
      <div>
        <h2>Published Notices</h2>
        <p class="hint"><?= count($notices) ?> announcement(s)</p>
      </div>
    </div>
    <?php if (!$notices): ?>
      <div class="empty">No notices published yet.</div>
    <?php else: ?>
      <div class="item-list">
        <?php foreach ($notices as $n): ?>
          <div class="item">
            <div class="item-top">
              <div>
                <div class="item-eyebrow"><?= h($n['category']) ?><?= !empty($n['is_urgent']) ? ' · URGENT' : '' ?></div>
                <div class="item-title"><?= h($n['title']) ?></div>
              </div>
              <?php if ($canPublish): ?>
                <form method="post" action="<?= h(View::url('/notices/' . (int)$n['id'] . '/delete')) ?>">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn-link danger">Delete</button>
                </form>
              <?php endif; ?>
            </div>
            <div class="item-body"><?= nl2br(h($n['content'])) ?></div>
            <div class="item-meta">Published by <?= h($n['published_by']) ?> &middot; <?= h($n['created_at']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
