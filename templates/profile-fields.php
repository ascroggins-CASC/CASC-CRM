<?php $profileUser = \App\Core\StaffAuth::user(); ?>
<form method="post" action="<?= e(page_url('profile')) ?>" class="profile-form">
    <input type="hidden" name="action" value="save-profile">
    <input type="hidden" name="csrf" value="<?= e(\App\Core\StaffAuth::csrf()) ?>">
    <input type="hidden" name="revision" value="<?= (int) $profileUser['revision'] ?>">
    <?php foreach (['first_name' => ['First name', 'given-name', 64], 'last_name' => ['Last name', 'family-name', 64], 'email' => ['Email', 'email', 254]] as $field => [$label, $autocomplete, $limit]): ?>
    <div class="field"><label for="profile-<?= e($field) ?>"><?= e($label) ?></label><input id="profile-<?= e($field) ?>" name="<?= e($field) ?>" type="<?= $field === 'email' ? 'email' : 'text' ?>" autocomplete="<?= e($autocomplete) ?>" maxlength="<?= $limit ?>" required value="<?= e(is_string($_POST[$field] ?? null) && ($_POST['action'] ?? '') === 'save-profile' ? $_POST[$field] : $profileUser[$field]) ?>"></div>
    <?php endforeach; ?>
    <p class="muted small">Username: <?= e($profileUser['username']) ?></p>
    <div class="admin-actions"><button class="btn btn-primary" type="submit">Save profile</button><a class="btn" href="<?= e(page_url('password')) ?>">Change password</a></div>
</form>
