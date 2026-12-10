<?php
declare(strict_types=1);

use App\Core\View;
?>
<div style="max-width: 480px;">
  <div class="card card-pad">
    <h2>Change Password</h2>
    <p class="hint" style="margin-bottom: 16px;">Choose a strong password of at least 10 characters.</p>

    <?php if (!empty($error)): ?>
      <div class="alert alert-error" style="margin-bottom: 14px;"><?= h($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($message)): ?>
      <div class="alert alert-success" style="margin-bottom: 14px;"><?= h($message) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= h(View::url('/account/password')) ?>" class="stack">
      <?= csrf_field() ?>
      <label class="field">
        <span>New Password (10+ characters)</span>
        <input class="input" type="password" name="new_password" required minlength="10">
      </label>
      <label class="field">
        <span>Confirm Password</span>
        <input class="input" type="password" name="confirm_password" required minlength="10">
      </label>
      <button type="submit" class="btn btn-primary">Update Password</button>
    </form>
  </div>
</div>
