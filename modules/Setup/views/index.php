<?php
$value = static fn(string $name, string $default = ''): string => e($values[$name] ?? $default);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set up CoCampus</title>
    <link rel="icon" href="static/favicon.svg">
    <link rel="stylesheet" href="static/css/app.css">
    <link rel="stylesheet" href="static/css/crm.css">
</head>
<body class="staff-login-page">
<main class="crm-setup">
    <form method="post" action="./setup.php" class="card admin-form-card">
        <h1>Set up CoCampus</h1>
        <?php if ($error !== ''): ?><p class="application-errors" role="alert"><?= e($error) ?></p><?php endif; ?>
        <input type="hidden" name="csrf" value="<?= e($_SESSION['setup_csrf']) ?>">
        <?php if (!$unlocked): ?>
            <p class="muted">Enter the setup key you set in Nginx to begin.</p>
            <div class="field">
                <label for="setup-key">Setup key</label>
                <input id="setup-key" name="setup_key" type="password" maxlength="128" autocomplete="off" required autofocus>
            </div>
            <div class="admin-actions"><button class="btn btn-primary" name="action" value="unlock">Continue</button></div>
        <?php else: ?>
            <p class="muted">Connect your empty database and create the first administrator. After setup, sign in with the account you create here.</p>
            <fieldset>
                <legend>MariaDB</legend>
                <div class="admin-fields">
                    <div class="field"><label for="database">Database name</label><input id="database" name="database" maxlength="64" value="<?= $value('database') ?>" required></div>
                    <div class="field"><label for="db-port">Local port</label><input id="db-port" name="db_port" type="number" min="1" max="65535" value="<?= $value('db_port', '3306') ?>"></div>
                    <div class="field"><label for="db-username">CRM database username</label><input id="db-username" name="db_username" maxlength="128" value="<?= $value('db_username') ?>" autocomplete="off" required></div>
                    <div class="field"><label for="db-password">CRM database password</label><input id="db-password" name="db_password" type="password" maxlength="1024" autocomplete="new-password"></div>
                </div>
                <details<?= isset($values['db_socket']) && $values['db_socket'] !== '' || isset($values['setup_db_username']) && $values['setup_db_username'] !== '' ? ' open' : '' ?>>
                    <summary>Unix socket or separate setup credentials</summary>
                    <p class="muted">The wizard uses local TCP unless you enter a Unix socket. If the CRM user has only data access, enter a setup user with schema permissions. The setup credentials are used once.</p>
                    <div class="field"><label for="db-socket">Unix socket path (optional)</label><input id="db-socket" name="db_socket" maxlength="255" value="<?= $value('db_socket') ?>" placeholder="/run/mysqld/mysqld.sock"></div>
                    <div class="admin-fields">
                        <div class="field"><label for="setup-db-username">Setup database username</label><input id="setup-db-username" name="setup_db_username" maxlength="128" value="<?= $value('setup_db_username') ?>" autocomplete="off"></div>
                        <div class="field"><label for="setup-db-password">Setup database password</label><input id="setup-db-password" name="setup_db_password" type="password" maxlength="1024" autocomplete="new-password"></div>
                    </div>
                </details>
            </fieldset>
            <fieldset>
                <legend>First administrator</legend>
                <div class="admin-fields">
                    <div class="field"><label for="first-name">First name</label><input id="first-name" name="first_name" maxlength="64" value="<?= $value('first_name') ?>" autocomplete="given-name" required></div>
                    <div class="field"><label for="last-name">Last name</label><input id="last-name" name="last_name" maxlength="64" value="<?= $value('last_name') ?>" autocomplete="family-name" required></div>
                    <div class="field"><label for="admin-username">Username</label><input id="admin-username" name="username" minlength="3" maxlength="64" value="<?= $value('username') ?>" autocomplete="username" required></div>
                    <div class="field"><label for="admin-email">Email</label><input id="admin-email" name="email" type="email" maxlength="254" value="<?= $value('email') ?>" autocomplete="email" required></div>
                    <div class="field"><label for="admin-password">Password</label><input id="admin-password" name="admin_password" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
                    <div class="field"><label for="admin-confirmation">Confirm password</label><input id="admin-confirmation" name="admin_confirmation" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
                </div>
            </fieldset>
            <fieldset>
                <legend>Campus</legend>
                <div class="admin-fields">
                    <div class="field"><label for="site-name">Campus name</label><input id="site-name" name="site_name" maxlength="64" value="<?= $value('site_name') ?>" autocomplete="organization"></div>
                    <div class="field"><label for="privacy-email">Privacy contact email (optional)</label><input id="privacy-email" name="privacy_email" type="email" maxlength="254" value="<?= $value('privacy_email') ?>"></div>
                </div>
            </fieldset>
            <div class="admin-actions"><button class="btn btn-primary" name="action" value="install">Install CoCampus</button></div>
        <?php endif; ?>
    </form>
</main>
</body>
</html>
