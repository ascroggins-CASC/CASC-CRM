<?php $notice = $_SESSION['profile_notice'] ?? ''; unset($_SESSION['profile_notice']); ?>
<div class="page-head"><div><p class="eyebrow">YOUR ACCOUNT</p><h1>Edit profile</h1></div></div>
<?php if ($notice !== ''): ?><div class="application-success" role="status"><?= e($notice) ?></div><?php endif; ?>
<?php if ($applicationErrors !== []): ?><div class="application-errors" role="alert"><?= e(implode(' ', $applicationErrors)) ?></div><?php endif; ?>
<section class="card admin-form-card" aria-label="Profile details"><?php require dirname(__DIR__, 3) . '/templates/profile-fields.php'; ?></section>
