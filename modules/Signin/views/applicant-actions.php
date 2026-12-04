<?php if ($isEditor || $screen === 'login'): ?>
    <?php $passwordSigninAvailable = $isEditor || !$liveApplicant || $mailConfig; ?>
    <h2 class="applicant-signin-heading"<?= $isEditor ? ' data-applicant-screen="login"' : '' ?>><?php $editText('login'); ?></h2>
    <?php if (!$isEditor && $accountNotice !== ''): ?><p class="notice" role="alert"><?= e($accountNotice) ?></p><?php endif; ?>
    <?php if (!$isEditor && $googleConfig): ?>
        <form id="applicant-google-signin" method="post" action="./applicant.php" hidden>
            <input type="hidden" name="csrf" value="<?= e($applicantCsrf) ?>">
        </form>
    <?php endif; ?>
    <?php if ($isEditor): ?>
        <div class="applicant-form-fields" data-applicant-screen="login">
    <?php elseif ($passwordSigninAvailable): ?>
        <form method="post" action="./applicant.php" class="applicant-form-fields">
            <input type="hidden" name="csrf" value="<?= e($applicantCsrf) ?>">
    <?php endif; ?>
    <?php if ($passwordSigninAvailable): foreach (['email', 'password'] as $key): ?>
        <div class="field">
            <?php if ($isEditor): ?><div><?php $editText($key); ?></div><div class="applicant-field-placeholder" aria-hidden="true"></div>
            <?php else: ?>
                <label for="applicant-<?= e($key) ?>"><?= e($settings[$key]) ?></label>
                <input id="applicant-<?= e($key) ?>" name="<?= e($key) ?>" type="<?= e($key) ?>" autocomplete="<?= $key === 'email' ? 'username' : 'current-password' ?>" required maxlength="<?= $key === 'email' ? 254 : 72 ?>">
            <?php endif; ?>
        </div>
    <?php endforeach; endif; ?>
        <div class="applicant-signin-actions">
            <?php if ($isEditor): ?>
                <button type="button" class="btn btn-primary applicant-edit-target" data-applicant-target="submit"><?= e($settings['submit']) ?></button>
            <?php else: ?>
                <?php if ($passwordSigninAvailable): ?><button type="submit" name="action" value="login" class="btn btn-primary"><?= e($settings['submit']) ?></button><?php endif; ?>
            <?php endif; ?>
            <?php if ($isEditor ? $googleConfigured : $googleConfig): ?>
                <button class="btn applicant-google" aria-label="Google sign in"
                    <?php if ($isEditor): ?>type="button" data-applicant-google-preview<?= $settings['google_enabled'] ? '' : ' hidden' ?>
                    <?php else: ?>type="submit" form="applicant-google-signin" name="action" value="google"<?php endif; ?>>
                    <img src="static/google-signin.png" width="18" height="18" alt="">
                    <span class="applicant-google-label">Google sign in</span>
                    <span class="applicant-google-label-compact">Sign in</span>
                </button>
            <?php endif; ?>
        </div>
    <?php if ($isEditor): ?>
        </div>
        <div class="applicant-entry-links" data-applicant-screen="login">
            <?php $editText('recover'); ?>
            <button type="button" class="btn applicant-create-link applicant-edit-target" data-applicant-target="create"><?= e($settings['create']) ?></button>
        </div>
    <?php else: ?>
        <?php if ($passwordSigninAvailable): ?></form><?php endif; ?>
        <?php if ($googleConfig): ?><p>Use your Gmail account to sign in or create an applicant account.</p><?php endif; ?>
        <?php if ($passwordSigninAvailable): ?>
            <div class="applicant-entry-links">
                <?php if (!$liveApplicant): ?><a href="./applicant.php?view=recover"><?= e($settings['recover']) ?></a><?php endif; ?>
                <a class="btn applicant-create-link" href="./applicant.php?view=<?= $liveApplicant ? 'email-start' : 'register' ?>"><?= e($settings['create']) ?></a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>

<?php if ($isEditor || $screen === 'register'): ?>
    <?php
    require_once dirname(__DIR__) . '/ApplicantRegistrationForm.php';
    $registrationSchema = \App\Modules\Signin\ApplicantRegistrationForm::schema($settings);
    ?>
    <?php if ($isEditor): ?><h2 class="applicant-signin-heading" data-applicant-screen="register" hidden><?= e($registrationSchema['name']) ?></h2>
    <?php else: ?><h1 class="applicant-signin-heading"><?= e($registrationSchema['name']) ?></h1><?php endif; ?>
    <?php require __DIR__ . '/applicant-registration.php'; ?>
<?php elseif (in_array($screen, ['email-start', 'email-sent', 'email-confirm'], true)): ?>
    <?php require __DIR__ . '/applicant-email-verification.php'; ?>
<?php elseif ($screen === 'verify'): ?>
    <h2>Verify your email</h2>
    <p>Use this button to simulate email verification for your sample account. No message is sent.</p>
    <form method="post" action="./applicant.php?view=verify">
        <input type="hidden" name="csrf" value="<?= e($applicantCsrf) ?>">
        <button type="submit" name="action" value="verify" class="btn btn-primary">Confirm sample account</button>
    </form>
<?php elseif ($screen === 'recover'): ?>
    <h2>Reset your password</h2>
    <p>Password reset email is unavailable in this local preview. Use the sample password you chose when creating your account.</p>
    <a class="applicant-back" href="./applicant.php">Back to sign-in</a>
<?php elseif ($screen === 'applications'): ?>
    <h2>My Applications</h2>
    <p>Signed in as <?= e($applicant['first_name'] . ' ' . $applicant['last_name']) ?>.</p>
    <p>Admissions and scholarship application submissions will be available once their applicant workflows are connected.</p>
    <form method="post" action="./applicant.php?view=applications">
        <input type="hidden" name="csrf" value="<?= e($applicantCsrf) ?>">
        <button type="submit" name="action" value="logout" class="btn">Sign out</button>
    </form>
<?php endif; ?>
<?php if (!$isEditor && !$liveApplicant && in_array($screen, ['login', 'applications'], true) && \App\Core\CrmModules::enabled('recruitment')): ?>
    <nav class="applicant-recruitment" aria-label="Recruitment">
        <p>No account needed</p>
        <a class="applicant-recruitment-card" href="./inquire.php">
            <span class="applicant-recruitment-icon"><?= icon('email') ?></span>
            <span>Send a recruitment inquiry</span><span aria-hidden="true">→</span>
        </a>
        <a class="applicant-recruitment-card" href="./visit.php">
            <span class="applicant-recruitment-icon"><?= icon('recruiting') ?></span>
            <span>Register for a recruitment event</span><span aria-hidden="true">→</span>
        </a>
    </nav>
<?php endif; ?>
