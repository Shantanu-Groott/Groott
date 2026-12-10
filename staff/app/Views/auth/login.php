<?php
declare(strict_types=1);

use App\Core\View;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — Kalavanta Staff Portal</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Newsreader:opsz,wght@6..72,500;6..72,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= h(View::asset('/portal.css')) ?>">
  <style>
    body { overflow: auto; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 24px; }
    .auth-card { width: 100%; max-width: 420px; }
    .auth-brand img { height: 48px; margin-bottom: 18px; }
    .auth-card h1 { font-family: 'Newsreader', serif; font-size: 1.8rem; font-weight: 500; color: #183324; margin-bottom: 6px; }
  </style>
</head>
<body>
  <div class="card card-pad auth-card">
    <div class="auth-brand">
      <img src="<?= h(View::asset('/assets/img/logo.png')) ?>" alt="Kalavanta Edutech">
    </div>
    <h1>Staff Portal</h1>
    <p class="hint" style="margin-bottom: 18px;">Sign in with your email, username, or staff code.</p>

    <?php if (!empty($error)): ?>
      <div class="alert alert-error" style="margin-bottom: 14px;"><?= h($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($message)): ?>
      <div class="alert alert-success" style="margin-bottom: 14px;"><?= h($message) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= h(View::url('/login')) ?>" class="stack" autocomplete="on">
      <?= csrf_field() ?>
      <label class="field">
        <span>Identifier</span>
        <input class="input" type="text" name="email" required autofocus placeholder="you@groott.in">
      </label>
      <label class="field">
        <span>Password</span>
        <input class="input" type="password" name="password" required placeholder="••••••••••••">
      </label>
      <button type="submit" class="btn btn-primary btn-block">Sign in</button>
    </form>
  </div>
</body>
</html>
