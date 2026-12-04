<?php
use App\Core\WorkspaceAccess;
use App\Modules\Users\UserDirectory as DemoUsers;
$editingUser = $id !== '' ? DemoUsers::get($id) : null;
$showUserEditor = $id !== '' || ($_GET['mode'] ?? '') === 'new' || ($_POST['action'] ?? '') === 'save-user';
$userValues = $editingUser ?? ['first_name' => '', 'last_name' => '', 'username' => '', 'email' => '', 'roles' => ['admissions'], 'revision' => 0];
if ($userErrors !== [] && ($_POST['action'] ?? '') === 'save-user') {
    foreach (['first_name', 'last_name', 'username', 'email'] as $key) { if (is_string($_POST[$key] ?? null)) { $userValues[$key] = $_POST[$key]; } }
    $userValues['roles'] = is_array($_POST['roles'] ?? null) ? array_values(array_intersect(array_keys(WorkspaceAccess::ROLES), array_filter($_POST['roles'], 'is_string'))) : [];
}
?>
<?php if ($showUserEditor): ?><a class="back-link" href="<?= e(page_url('users')) ?>">&larr; Users</a><?php endif; ?>
<div class="page-head"><div><p class="eyebrow">ADMINISTRATION</p><h1><?= $showUserEditor ? ($editingUser ? 'Edit user' : 'Create user') : 'Users' ?></h1><p class="muted intro">Manage staff details, roles and availability.</p></div><?php if (!$showUserEditor): ?><a class="btn btn-primary" href="<?= e(page_url('users') . '&mode=new') ?>"><?= icon('plus') ?> Create user</a><?php endif; ?></div>
<div class="notice"><?= DemoUsers::real() ? 'Staff accounts and password hashes are saved privately on this computer. Invitations and email password recovery are not connected.' : 'User changes save in this demo session. Sign-in, password management and invitations are not connected yet.' ?></div>
<?php if ($userSuccess !== ''): ?><div class="application-success" role="status"><?= e($userSuccess) ?></div><?php endif; ?>
<?php if ($userErrors !== []): ?><div class="application-errors" role="alert"><?= e(implode(' ', $userErrors)) ?></div><?php endif; ?>
<?php if ($showUserEditor): ?>
<form method="post" class="card admin-form-card">
<input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
<input type="hidden" name="revision" value="<?= e((string) $userValues['revision']) ?>">
<input type="hidden" name="action" value="save-user">
<h2>Staff details</h2>
<div class="admin-fields">
<?php foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'username' => 'Username', 'email' => 'Email'] as $key => $label): ?>
<div class="field"><label for="user-<?= e($key) ?>"><?= e($label) ?></label><input id="user-<?= e($key) ?>" name="<?= e($key) ?>" type="<?= $key === 'email' ? 'email' : 'text' ?>" maxlength="<?= $key === 'email' ? '254' : '64' ?>" value="<?= e($userValues[$key]) ?>" required <?= $key === 'username' ? 'minlength="3" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,63}" autocomplete="off"' : '' ?>></div>
<?php endforeach; ?>
<?php if ($editingUser): ?><div class="field"><p class="muted small">Status</p><p><?= badge($editingUser['active'] ? 'Active' : 'Inactive') ?></p></div><?php endif; ?>
</div>
<fieldset class="user-roles" data-user-roles aria-describedby="user-roles-help"><legend>Roles</legend><p class="muted small" id="user-roles-help">Choose one or more roles. Administrator includes all roles. Each module admin includes its staff role.</p><div class="user-role-options">
<?php foreach (WorkspaceAccess::ROLES as $key => $label): ?>
<label class="user-role-choice" for="user-role-<?= e($key) ?>"><input type="checkbox" id="user-role-<?= e($key) ?>" name="roles[]" value="<?= e($key) ?>" <?= in_array($key, $userValues['roles'], true) ? 'checked' : '' ?>><span><?= e($label) ?><small class="muted" data-included-role hidden>Included by the selected admin role</small></span></label>
<?php endforeach; ?>
</div></fieldset>
<?php if (DemoUsers::real()): ?>
<fieldset class="user-roles"><legend><?= $editingUser ? 'Set a new password (optional)' : 'Initial password' ?></legend><p class="muted small"><?= $editingUser ? 'Leave both fields blank to keep the current password. Setting a new password signs out existing sessions.' : 'Give the user these credentials directly. No invitation email is sent.' ?> Passwords do not expire automatically.</p><div class="admin-fields">
<div class="field"><label for="user-password">Password</label><input id="user-password" name="password" type="password" minlength="12" maxlength="128" autocomplete="new-password" <?= $editingUser ? '' : 'required' ?>><small class="muted">Use at least 12 characters.</small></div>
<div class="field"><label for="user-password-confirm">Confirm password</label><input id="user-password-confirm" name="password_confirm" type="password" minlength="12" maxlength="128" autocomplete="new-password" <?= $editingUser ? '' : 'required' ?>></div>
</div></fieldset>
<?php endif; ?>
<div class="admin-actions"><button type="submit" class="btn btn-primary"><?= $editingUser ? 'Save changes' : 'Create user' ?></button><a class="btn" href="<?= e(page_url('users')) ?>">Cancel</a></div>
</form>
<script src="static/js/user-roles.js" defer></script>
<?php else: ?>
<section class="card"><div class="card-head"><h2>Staff users</h2></div>
<?php $filterOptions = ['Active', 'Inactive']; $searchPlaceholder = 'Search by name, username, email, or role…'; require dirname(__DIR__, 3) . '/templates/partials-filters.php'; ?>
<div class="table-wrap"><table class="table"><thead><tr><th scope="col">Name</th><th scope="col">Username</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>
<?php foreach (DemoUsers::all() as $user): $name = $user['first_name'] . ' ' . $user['last_name']; ?>
<tr data-record data-status="<?= $user['active'] ? 'Active' : 'Inactive' ?>"><td><strong><?= e($name) ?></strong></td><td><?= e($user['username']) ?></td><td><?= e($user['email']) ?></td><td><?php foreach ($user['roles'] as $userRole): ?><span class="block"><?= badge(WorkspaceAccess::ROLES[$userRole]) ?></span><?php endforeach; ?></td><td><?= badge($user['active'] ? 'Active' : 'Inactive') ?></td><td><div class="user-row-actions"><a class="btn" href="<?= e(page_url('users', $user['id'])) ?>" aria-label="Edit <?= e($name) ?>">Edit</a><form method="post" action="<?= e(page_url('users', $user['id'])) ?>"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="action" value="set-user-active"><input type="hidden" name="revision" value="<?= e((string) $user['revision']) ?>"><input type="hidden" name="active" value="<?= $user['active'] ? '0' : '1' ?>"><button class="btn" type="submit" aria-label="<?= $user['active'] ? 'Deactivate' : 'Reactivate' ?> <?= e($name) ?>"><?= $user['active'] ? 'Deactivate' : 'Reactivate' ?></button></form></div></td></tr>
<?php endforeach; ?>
</tbody></table></div><p class="filter-empty" data-filter-empty hidden>No users match your search or status.</p></section>
<?php endif; ?>
