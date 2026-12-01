<?php $notice = $_SESSION['password_notice'] ?? ''; unset($_SESSION['password_notice']); ?>
<div class="page-head"><div><p class="eyebrow">YOUR ACCOUNT</p><h1>Change password</h1></div></div>
<?php if ($notice !== ''): ?><div class="application-success" role="status"><?= e($notice) ?></div><?php endif; ?>
<?php if ($applicationErrors !== []): ?><div class="application-errors" role="alert"><?= e(implode(' ', $applicationErrors)) ?></div><?php endif; ?>
<form method="post" class="card admin-form-card"><input type="hidden" name="csrf" value="<?= e(\App\Core\StaffAuth::csrf()) ?>"><input type="hidden" name="action" value="change-password">
<div class="field"><label for="current-password">Current password</label><input id="current-password" name="current_password" type="password" maxlength="128" autocomplete="current-password" required></div>
<div class="field"><label for="new-password">New password</label><input id="new-password" name="password" type="password" minlength="12" maxlength="128" autocomplete="new-password" aria-describedby="password-help" required><small id="password-help" class="muted">Use at least 12 characters. Passwords stay valid until changed; no routine reset is required.</small></div>
<div class="field"><label for="confirm-password">Confirm new password</label><input id="confirm-password" name="password_confirm" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
<div class="admin-actions"><button class="btn btn-primary" type="submit">Change password</button></div></form>
