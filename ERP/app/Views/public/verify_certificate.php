<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? 'Verify Credential - Kalavanta Edutech') ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif;
            background: linear-gradient(135deg, #f3f7f4 0%, #eaf2ec 100%);
            color: #183324;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .verify-card {
            width: 100%;
            max-width: 680px;
            background: #ffffff;
            border: 1px solid #dbe5db;
            border-radius: 24px;
            padding: 34px 32px;
            box-shadow: 0 18px 40px rgba(24, 51, 36, 0.08);
        }
        .brand-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            padding-bottom: 18px;
            border-bottom: 1px solid #edf2ed;
            margin-bottom: 22px;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 14px;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 800;
        }
        .status-active { background: #e8f5ee; color: #166534; border: 1px solid #bbf7d0; }
        .status-revoked { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .status-missing { background: #fff7ed; color: #9a3412; border: 1px solid #fed7aa; }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 14px;
            margin-top: 20px;
        }
        .meta-box {
            background: #f8faf8;
            border: 1px solid #e7eee8;
            border-radius: 14px;
            padding: 12px 14px;
        }
        .meta-label { font-size: 0.72rem; color: #627467; font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px; }
        .meta-val { font-size: 0.92rem; color: #183324; font-weight: 700; margin-top: 4px; word-break: break-word; }
        .lookup-form {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        .lookup-input {
            flex: 1;
            min-width: 220px;
            padding: 11px 14px;
            border: 1px solid #cedbd0;
            border-radius: 12px;
            font-size: 0.9rem;
            font-family: inherit;
        }
        .lookup-btn {
            padding: 11px 22px;
            border-radius: 12px;
            border: none;
            background: #1c4b32;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.88rem;
            cursor: pointer;
            font-family: inherit;
        }
    </style>
</head>
<body>
    <div class="verify-card">
        <div class="brand-row">
            <div>
                <div style="font-size: 1.15rem; font-weight: 800; color: #183324;">Kalavanta Edutech</div>
                <div style="font-size: 0.78rem; color: #627467;">Official Academic Credential Verification Registry</div>
            </div>
            <?php if (($verificationState ?? '') === 'active'): ?>
                <span class="status-pill status-active">&#10003; Verified Active Credential</span>
            <?php elseif (($verificationState ?? '') === 'revoked'): ?>
                <span class="status-pill status-revoked">&#9888; Revoked Credential</span>
            <?php elseif (($verificationState ?? '') === 'not_found'): ?>
                <span class="status-pill status-missing">&#10005; Credential Not Found</span>
            <?php endif; ?>
        </div>

        <?php if (($verificationState ?? '') === 'active' && !empty($record)): ?>
            <h1 style="font-size: 1.45rem; font-weight: 800; margin: 0 0 8px 0; color: #183324;">
                <?= htmlspecialchars((string)$record['title']) ?>
            </h1>
            <p style="font-size: 0.9rem; color: #475b4d; line-height: 1.55; margin: 0;">
                <?= htmlspecialchars((string)($record['description'] ?: 'Verified completion credential issued by Kalavanta Edutech.')) ?>
            </p>

            <div class="meta-grid">
                <div class="meta-box">
                    <div class="meta-label">Recipient</div>
                    <div class="meta-val"><?= htmlspecialchars((string)$record['student_name']) ?></div>
                </div>
                <div class="meta-box">
                    <div class="meta-label">Student Roll No</div>
                    <div class="meta-val"><?= htmlspecialchars((string)$record['roll_no']) ?></div>
                </div>
                <div class="meta-box">
                    <div class="meta-label">Certificate Code</div>
                    <div class="meta-val" style="font-family: monospace;"><?= htmlspecialchars((string)$record['cert_code']) ?></div>
                </div>
                <div class="meta-box">
                    <div class="meta-label">Issued Date</div>
                    <div class="meta-val"><?= htmlspecialchars((string)$record['issued_on_formatted']) ?></div>
                </div>
                <?php if (!empty($record['issued_by'])): ?>
                    <div class="meta-box">
                        <div class="meta-label">Authorized Signatory</div>
                        <div class="meta-val"><?= htmlspecialchars((string)$record['issued_by']) ?></div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($record['subject_name'])): ?>
                    <div class="meta-box">
                        <div class="meta-label">Course / Track</div>
                        <div class="meta-val"><?= htmlspecialchars((string)$record['subject_name']) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif (($verificationState ?? '') === 'revoked' && !empty($record)): ?>
            <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 16px; padding: 18px 20px; color: #991b1b;">
                <h2 style="margin: 0 0 6px 0; font-size: 1.12rem;">This certificate has been revoked</h2>
                <p style="margin: 0; font-size: 0.88rem; line-height: 1.55;">
                    Credential <strong><?= htmlspecialchars((string)$record['cert_code']) ?></strong>
                    (issued to <?= htmlspecialchars((string)$record['student_name']) ?> for <?= htmlspecialchars((string)$record['title']) ?>)
                    is marked <strong>REVOKED</strong> in the Kalavanta registry and is no longer valid.
                </p>
            </div>
        <?php elseif (($verificationState ?? '') === 'not_found'): ?>
            <div style="background: #fff7ed; border: 1px solid #fed7aa; border-radius: 16px; padding: 18px 20px; color: #9a3412;">
                <h2 style="margin: 0 0 6px 0; font-size: 1.12rem;">No matching certificate found</h2>
                <p style="margin: 0; font-size: 0.88rem; line-height: 1.55;">
                    No credential matching code <strong><?= htmlspecialchars((string)($searchedCode ?? '')) ?></strong> exists in the Kalavanta Edutech registry.
                </p>
            </div>
        <?php else: ?>
            <p style="margin: 0; font-size: 0.92rem; color: #475b4d; line-height: 1.55;">
                Enter a Kalavanta Edutech certificate code (for example <code>KLVT-CYB-2026-101</code>) to verify its authenticity and current status.
            </p>
        <?php endif; ?>

        <form method="GET" action="/verify-certificate" class="lookup-form">
            <input type="text" name="code" class="lookup-input" value="<?= htmlspecialchars((string)($searchedCode ?? '')) ?>" placeholder="Enter Certificate Code (e.g. KLVT-CYB-2026-101)" required>
            <button type="submit" class="lookup-btn">Verify Credential</button>
        </form>

        <div style="margin-top: 22px; display: flex; justify-content: space-between; align-items: center; font-size: 0.78rem; color: #627467;">
            <span>Status verified live against institutional database</span>
            <a href="/login" style="color: #1c4b32; font-weight: 700; text-decoration: none;">Student Portal &rarr;</a>
        </div>
    </div>
</body>
</html>
