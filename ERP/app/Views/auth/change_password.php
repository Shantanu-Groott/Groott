<div class="auth-card-header">
    <h2>Set New Password</h2>
    <p>Please update your temporary password before accessing your student portal</p>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-error">
        <?= htmlspecialchars($error) ?>
    </div>
<?php endif; ?>

<?php if (!empty($success)): ?>
    <div class="alert alert-success">
        <?= htmlspecialchars($success) ?>
    </div>
<?php endif; ?>

<form action="/change-password" method="POST">
    <?= \App\Core\Csrf::field() ?>

    <div class="form-group">
        <label class="form-label" for="password">New Password</label>
        <div class="input-icon-group">
            <span class="input-icon-left">
                <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
            </span>
            <input type="password" name="password" id="password" class="input-field" placeholder="Minimum 8 characters" required autofocus minlength="8">
        </div>
    </div>

    <div class="form-group">
        <label class="form-label" for="password_confirm">Confirm Password</label>
        <div class="input-icon-group">
            <span class="input-icon-left">
                <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
            </span>
            <input type="password" name="password_confirm" id="password_confirm" class="input-field" placeholder="Re-enter password" required minlength="8">
        </div>
    </div>

    <button type="submit" class="btn-theme-submit">Update &amp; Continue</button>
</form>

<form action="/logout" method="POST" style="margin-top: 14px; text-align: center;">
    <?= \App\Core\Csrf::field() ?>
    <button type="submit" class="forgot-link" style="background:none; border:none; cursor:pointer;">Sign out</button>
</form>
