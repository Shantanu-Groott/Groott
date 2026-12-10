<?php
declare(strict_types=1);

use App\Core\Session;
use App\Core\View;

$staffName = Session::staffName() ?: 'Staff Member';
$initial = strtoupper(substr($staffName, 0, 1)) ?: 'S';
$active = $active ?? '';
$pageTitle = ($title ?? 'Staff Portal') . ' — Kalavanta Staff Portal';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Newsreader:opsz,wght@6..72,500;6..72,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= h(View::asset('/portal.css')) ?>">
</head>
<body>
<div class="portal-layout">
  <aside class="portal-sidebar">
    <div class="sidebar-top">
      <a href="<?= h(View::url('/')) ?>" class="sidebar-brand">
        <img src="<?= h(View::asset('/assets/img/logo.png')) ?>" alt="Kalavanta Edutech">
      </a>

      <div class="user-chip">
        <div class="avatar-circle"><?= h($initial) ?></div>
        <div>
          <div class="user-name"><?= h($staffName) ?></div>
        </div>
      </div>

      <?php require dirname(__DIR__) . '/partials/nav.php'; ?>
    </div>

    <div class="sidebar-bottom">
      <?php if (can('settings.manage') || can('outbox.manage') || can('integrity.view')): ?>
        <a href="<?= h(View::url('/settings')) ?>" class="settings-link <?= $active === 'settings' ? 'active' : '' ?>">Settings</a>
      <?php else: ?>
        <a href="<?= h(View::url('/account/password')) ?>" class="settings-link">Password</a>
      <?php endif; ?>

      <form method="post" action="<?= h(View::url('/logout')) ?>" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="signout-link" style="border:none;cursor:pointer;">Sign out</button>
      </form>
    </div>
  </aside>

  <main class="portal-canvas">
    <header class="canvas-topbar">
      <div>
        <h1><?= h($title ?? 'Workspace') ?></h1>
        <?php if (!empty($subtitle)): ?>
          <p class="sub"><?= h($subtitle) ?></p>
        <?php endif; ?>
      </div>
      <div class="topbar-actions">
        <span class="date-pill"><?= date('D, d M Y') ?></span>
      </div>
    </header>

    <section class="canvas-content">
      <?= $content ?>
    </section>

    <footer class="canvas-footer">
      Kalavanta Edutech &middot; Staff Portal
    </footer>
  </main>
</div>
</body>
</html>
