<?php
declare(strict_types=1);

use App\Core\View;
?>
<!doctype html>
<meta charset="utf-8">
<title>Access Denied</title>
<body style="font-family:sans-serif;background:#e8efe9;padding:40px;color:#1e2d24">
    <div style="max-width:640px;margin:auto;background:#fff;border:1px solid #d5e0d5;border-radius:16px;padding:28px">
        <h2>Access denied</h2>
        <p style="margin:12px 0;color:#5e7164">You do not have access to this workspace section.</p>
        <?php if (!empty($homePath)): ?>
            <a href="<?= h(View::url($homePath)) ?>" style="color:#2d6a4f;font-weight:700">Return to your workspace</a>
        <?php else: ?>
            <form method="post" action="<?= h(View::url('/logout')) ?>" style="display:inline">
                <?= csrf_field() ?>
                <button type="submit" style="background:none;border:none;padding:0;color:#2d6a4f;font-weight:700;cursor:pointer;font-size:inherit">Sign out</button>
            </form>
        <?php endif; ?>
    </div>
</body>
