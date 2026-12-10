<?php
declare(strict_types=1);

use App\Core\View;
?>
<!doctype html>
<meta charset="utf-8">
<title>Not Found</title>
<body style="font-family:sans-serif;background:#e8efe9;padding:40px;color:#1e2d24">
    <div style="max-width:640px;margin:auto;background:#fff;border:1px solid #d5e0d5;border-radius:16px;padding:28px">
        <h2>Page not found</h2>
        <p style="margin:12px 0;color:#5e7164">The requested staff portal page could not be found.</p>
        <a href="<?= h(View::url('/')) ?>" style="color:#2d6a4f;font-weight:700">Back to dashboard</a>
    </div>
</body>
