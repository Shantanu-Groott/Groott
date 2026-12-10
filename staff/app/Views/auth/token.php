<?php
declare(strict_types=1);

use App\Core\View;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Set Password — Kalavanta Staff Portal</title>
  <link rel="stylesheet" href="<?= h(View::asset('/portal.css')) ?>">
  <style>
    body { overflow: auto; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 24px; }
    .auth-card { width: 100%; max-width: 420px; }
  </style>
</head>
<body>
  <div class="card card-pad auth-card">
    <h2>Set Account Password</h2>
    <p class="hint" style="margin-bottom: 16px;">Complete your invite or password reset.</p>

    <?php if (!empty($error)): ?>
      <div class="alert alert-error" style="margin-bottom: 14px;"><?= h($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= h(View::url('/invite')) ?>" class="stack">
      <?= csrf_field() ?>
      <label class="field">
        <span>Token</span>
        <input class="input" type="text" name="token" value="<?= h($token ?? '') ?>" required>
      </label>
      <label class="field">
        <span>New Password (10+ chars)</span>
        <input class="input" type="password" name="password" required minlength="10">
      </label>
      <label class="field">
        <span>Confirm Password</span>
        <input class="input" type="password" name="confirm_password" required minlength="10">
      </label>
      <button type="submit" class="btn btn-primary btn-block">Activate Password</button>
    </form>
  </div>
</body>
</html>
