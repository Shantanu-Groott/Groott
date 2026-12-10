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

<?php if ($canCreate || $canUpdate): ?>
  <div class="grid-3">
    <?php if ($canCreate): ?>
      <div class="card card-pad">
        <h2>Save Curriculum</h2>
        <form method="post" action="<?= h(View::url('/curriculum')) ?>" class="stack mt">
          <?= csrf_field() ?>
          <label class="field">
            <span>Course Code</span>
            <input class="input mono" type="text" name="code" required placeholder="CYB-401">
          </label>
          <label class="field">
            <span>Title</span>
            <input class="input" type="text" name="title" required placeholder="Cybersecurity">
          </label>
          <div class="form-grid">
            <label class="field">
              <span>Level</span>
              <input class="input" type="text" name="level" placeholder="Intermediate">
            </label>
            <label class="field">
              <span>Duration (Weeks)</span>
              <input class="input" type="number" name="duration_weeks" value="12" min="0">
            </label>
            <label class="field">
              <span>Instructor</span>
              <input class="input" type="text" name="instructor_name" placeholder="Faculty Lead">
            </label>
            <label class="field">
              <span>Instructor Title</span>
              <input class="input" type="text" name="instructor_title" placeholder="Lead Instructor">
            </label>
            <label class="field">
              <span>Batch Timing</span>
              <input class="input" type="text" name="batch_timing" placeholder="Days 1-4: 2-hr lectures · Day 5: MCQ Exam">
            </label>
          </div>
          <label class="field">
            <span>Description</span>
            <textarea class="input" name="description"></textarea>
          </label>
          <button type="submit" class="btn btn-primary">Save Curriculum</button>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($canUpdate): ?>
      <div class="card card-pad">
        <h2>Add Module</h2>
        <form method="post" action="<?= h(View::url('/curriculum/modules')) ?>" class="stack mt">
          <?= csrf_field() ?>
          <label class="field">
            <span>Curriculum</span>
            <select class="input" name="curriculum_id" required>
              <?php foreach ($curricula as $cur): ?>
                <option value="<?= h($cur['id']) ?>"><?= h($cur['code'] . ' · ' . $cur['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Module Title</span>
            <input class="input" type="text" name="title" required>
          </label>
          <label class="field">
            <span>Subtitle / Schedule</span>
            <input class="input" type="text" name="subtitle" placeholder="Weeks 1-8 · 32 lecture days">
          </label>
          <label class="field">
            <span>Order</span>
            <input class="input" type="number" name="display_order" value="1" min="1">
          </label>
          <button type="submit" class="btn btn-primary">Add Module</button>
        </form>
      </div>

      <div class="card card-pad">
        <h2>Add Lesson</h2>
        <form method="post" action="<?= h(View::url('/curriculum/lessons')) ?>" class="stack mt">
          <?= csrf_field() ?>
          <label class="field">
            <span>Module</span>
            <select class="input" name="module_id" required>
              <?php foreach ($modules as $mod): ?>
                <option value="<?= h($mod['id']) ?>"><?= h($mod['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>Lesson Title</span>
            <input class="input" type="text" name="title" required>
          </label>
          <div class="form-grid">
            <label class="field">
              <span>Duration</span>
              <input class="input" type="text" name="duration" value="2 hours">
            </label>
            <label class="field">
              <span>Order</span>
              <input class="input" type="number" name="display_order" value="1" min="1">
            </label>
          </div>
          <button type="submit" class="btn btn-primary">Add Lesson</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (!$curricula): ?>
  <div class="card empty">No curriculum syllabi are visible in your current scope.</div>
<?php else: ?>
  <?php foreach ($curricula as $cur): ?>
    <div class="card card-pad">
      <div class="item-eyebrow mono"><?= h($cur['code']) ?> &middot; <?= h($cur['status']) ?></div>
      <h2><?= h($cur['title']) ?></h2>
      <?php if (!empty($cur['description'])): ?>
        <p class="hint"><?= h($cur['description']) ?></p>
      <?php endif; ?>

      <div class="stack mt">
        <?php foreach ($modules as $mod): ?>
          <?php if ((string)$mod['curriculum_id'] !== (string)$cur['id']) { continue; } ?>
          <?php $modLessons = $lessons[(string)$mod['id']] ?? []; ?>
          <div class="item">
            <div class="item-top">
              <div>
                <div class="item-title"><?= h($mod['title']) ?></div>
                <div class="item-meta">
                  <?php if (!empty($mod['subtitle'])): ?><?= h($mod['subtitle']) ?> &middot; <?php endif; ?>
                  <?= count($modLessons) ?> lesson(s)
                </div>
              </div>
              <span class="badge"><?= h($mod['status']) ?></span>
            </div>
            <?php if ($modLessons): ?>
              <div class="table-wrap mt">
                <table class="table">
                  <thead><tr><th>#</th><th>Topic</th><th>Duration</th></tr></thead>
                  <tbody>
                    <?php foreach ($modLessons as $ls): ?>
                      <tr>
                        <td class="mono"><?= (int)$ls['display_order'] ?></td>
                        <td><?= h($ls['title']) ?></td>
                        <td class="mono"><?= h($ls['duration']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
