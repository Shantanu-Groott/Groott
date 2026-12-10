<?php
declare(strict_types=1);

use App\Core\Session;
use App\Core\View;
?>
<section class="hero">
  <div>
    <div class="eyebrow">Operations Workspace</div>
    <h2>Welcome back, <?= h(Session::staffName()) ?></h2>
    <p>Everything shown here reflects your live permissions and active subject or batch scope.</p>
  </div>
</section>

<?php if (!empty($cards)): ?>
  <section class="stats-grid">
    <?php foreach ($cards as $card): ?>
      <a class="card stat-card" href="<?= h(View::url($card['href'])) ?>">
        <div class="stat-label"><?= h($card['label']) ?></div>
        <div class="stat-value"><?= h($card['value']) ?></div>
        <div class="stat-link">Open &rarr;</div>
      </a>
    <?php endforeach; ?>
  </section>
<?php else: ?>
  <div class="card card-pad">
    <p class="hint">Use the navigation menu to open your assigned modules.</p>
  </div>
<?php endif; ?>
