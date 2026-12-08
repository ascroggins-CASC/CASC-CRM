<?php
use App\Modules\Email\SmtpSettings;
use App\Modules\Signin\ApplicantPage;
use App\Modules\Theme\ThemeColors;
use App\Modules\Theme\ThemeSettings;

require_once dirname(__DIR__, 2) . '/Email/SmtpSettings.php';
$settings = ApplicantPage::current();
$portalSettings = SmtpSettings::current();
$savedPortalUrl = $portalSettings['values']['portal_url'] ?? '';
$portalUrl = SmtpSettings::validPortalUrl($savedPortalUrl) ? $savedPortalUrl : '';
$portalHref = $localPreview ? './applicant.php' : $portalUrl;
$portalUrlSaved = !empty($_SESSION['applicant_portal_url_saved']);
unset($_SESSION['applicant_portal_url_saved']);
$portalUrlErrors = ($_POST['action'] ?? '') === 'save-applicant-portal-url' ? $applicationErrors : [];
$portalUrlInput = $portalUrlErrors !== [] && is_string($_POST['portal_url'] ?? null)
    ? substr($_POST['portal_url'], 0, 1000) : $portalUrl;
$googleConfigured = \App\Modules\Signin\GoogleApplicantSignin::configuration() !== null;
$siteTheme = ThemeSettings::current();
require_once dirname(__DIR__) . '/ApplicantRegistration.php';
$previewColors = ThemeColors::derive(ThemeSettings::paletteColors($siteTheme)['light'], false);
$isEditor = true;
$screen = ($_POST['preview_screen'] ?? $_GET['screen'] ?? '') === 'register' ? 'register' : 'login';
$layoutOptions = static function () use ($settings): void {
    foreach (ApplicantPage::APPEARANCES as $key => $label): ?>
        <option value="<?= e($key) ?>"<?= $settings['appearance'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach;
};
$renderBackgroundPercentage = static function (string $key) use ($settings): void {
    $id = 'applicant-' . str_replace('_', '-', $key);
    ?>
    <div class="applicant-transparency">
        <div class="applicant-lighting-label">
            <label for="<?= e($id) ?>"><?= e(ApplicantPage::BACKGROUND_PERCENTAGES[$key]) ?></label>
            <output for="<?= e($id) ?>"><?= $settings[$key] ?>%</output>
        </div>
        <input type="range" id="<?= e($id) ?>" name="<?= e($key) ?>" min="0" max="100" value="<?= $settings[$key] ?>" data-background-percentage>
    </div>
    <?php
};
$saved = !empty($_SESSION['applicant_signin_saved']);
unset($_SESSION['applicant_signin_saved']);
?>
<div class="page-head"><div><h2>Applicant sign-in editor</h2><p class="muted intro">Click the preview to edit its content and appearance. Save to update the applicant page.</p></div></div>
<script src="static/js/image-upload.js" defer></script>
<script src="static/js/applicant-signin.js" defer></script>
<style>
.applicant-preview-viewport {
    color-scheme: light;
    color: var(--text);
    <?php foreach ($previewColors as $name => $value): ?>--<?= e($name) ?>: <?= e($value) ?>;
    <?php endforeach; ?>
}
</style>
<?php if (!$localPreview): ?>
    <form method="post" class="applicant-portal-address" action="<?= e(page_url('signin') . '&tab=applicant#applicant-portal-url') ?>">
        <input type="hidden" name="action" value="save-applicant-portal-url">
        <input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
        <input type="hidden" name="revision" value="<?= e($portalSettings['revision']) ?>">
        <div class="field">
            <label for="applicant-portal-url">Applicant portal URL</label>
            <div class="applicant-portal-address-controls">
                <input type="url" id="applicant-portal-url" name="portal_url" value="<?= e($portalUrlInput) ?>"
                       maxlength="1000" autocomplete="url" spellcheck="false" placeholder="https://apply.example.edu/applicant.php"
                       aria-describedby="applicant-portal-address-help<?= $portalUrlErrors !== [] ? ' applicant-portal-address-error' : '' ?>"<?= $portalUrlErrors !== [] ? ' aria-invalid="true"' : '' ?>>
                <button class="btn" type="submit">Save URL</button>
            </div>
            <small class="muted" id="applicant-portal-address-help">Enter the full HTTPS address ending in <code>/applicant.php</code>. Save URL enables Open portal and sets the address used in applicant verification emails.</small>
            <?php if ($portalUrlSaved): ?><p class="muted small" role="status">Applicant portal URL saved.</p><?php endif; ?>
            <?php if ($portalUrlErrors !== []): ?><p class="application-errors" id="applicant-portal-address-error" role="alert"><?= e(implode(' ', $portalUrlErrors)) ?></p><?php endif; ?>
        </div>
    </form>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" id="applicant-editor">
    <input type="hidden" name="action" value="save-applicant-signin">
    <input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
    <input type="hidden" name="revision" value="<?= e(ApplicantPage::revision()) ?>">
    <div class="applicant-editor-flow">
        <div class="applicant-canvas">
            <div class="applicant-canvas-bar" role="group" aria-label="Preview controls">
                <fieldset class="applicant-screen-tabs" data-applicant-screen-picker>
                    <legend class="sr-only">Screen to preview</legend>
                    <label><input class="sr-only" type="radio" name="preview_screen" value="login"<?= $screen === 'login' ? ' checked' : '' ?>><span>Sign-in</span></label>
                    <label><input class="sr-only" type="radio" name="preview_screen" value="register"<?= $screen === 'register' ? ' checked' : '' ?>><span>Create account</span></label>
                </fieldset>
                <?php if ($portalHref !== ''): ?>
                    <a class="btn btn-primary" href="<?= e($portalHref) ?>" target="_blank" rel="noopener noreferrer">Open portal</a>
                <?php else: ?>
                    <button class="btn" type="button" disabled aria-describedby="applicant-portal-address-help">Open portal</button>
                <?php endif; ?>
                <div class="applicant-preview-controls">
                    <label for="applicant-preview-layout" class="sr-only">Preview layout</label>
                    <select id="applicant-preview-layout" name="appearance" data-applicant-layout-picker><?php $layoutOptions(); ?></select>
                    <button type="button" class="btn" data-applicant-compact aria-pressed="false">Mobile preview</button>
                </div>
            </div>
            <div class="applicant-monitor">
                <div class="applicant-monitor-toolbar" data-applicant-region="title">
                    <button type="button" class="applicant-edit-target" data-applicant-target="title"><?= e($settings['title']) ?></button>
                </div>
                <div class="applicant-preview-viewport" tabindex="0" role="region" aria-label="Applicant preview">
                    <?php require __DIR__ . '/applicant-card.php'; ?>
                </div>
            </div>
        </div>
        <aside class="card applicant-inspector" aria-label="Editing controls"<?= $screen === 'register' ? ' hidden' : '' ?>>
            <div class="applicant-inspector-head">
                <h3 data-applicant-settings-title>Welcome and page title</h3>
                <div class="field"><label for="applicant-edit-area">Edit section</label>
                    <select id="applicant-edit-area" data-applicant-area>
                        <option value="welcome">Welcome and page title</option><option value="form">Sign-in form</option><option value="appearance">Layout and background</option>
                    </select>
                </div>
            </div>
            <?php foreach (['welcome', 'form'] as $area): ?>
                <div class="applicant-inspector-fields" data-applicant-panel="<?= e($area) ?>">
                    <?php foreach (ApplicantPage::FIELDS as $key => [$label, , $limit, $group]): if ($group !== $area) { continue; } ?>
                    <?php if ($key === 'register'): ?><input type="hidden" name="register" value="<?= e($settings[$key]) ?>"><?php continue; endif; ?>
                    <div class="field"><label for="applicant-setting-<?= e($key) ?>"><?= e($label) ?></label>
                    <?php if ($key === 'intro'): ?><textarea id="applicant-setting-intro" name="intro" rows="4" maxlength="<?= $limit ?>" required><?= e($settings[$key]) ?></textarea>
                    <?php else: ?><input type="text" id="applicant-setting-<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($settings[$key]) ?>" maxlength="<?= $limit ?>" required><?php endif; ?></div>
                    <?php endforeach; ?>
                    <?php if ($area === 'welcome'): ?>
                        <input type="hidden" name="welcome_background" value="<?= $settings['welcome_background'] === 'automatic' ? 'automatic' : 'custom' ?>">
                        <div class="applicant-welcome-colors">
                            <div class="field">
                                <label for="applicant-welcome-color">Welcome text background color</label>
                                <div class="applicant-welcome-background-controls">
                                    <input type="color" id="applicant-welcome-color" name="welcome_background_color" value="<?= e($settings['welcome_background_color']) ?>">
                                    <label class="check"><input type="checkbox" name="remove_welcome_background" value="1"<?= $settings['welcome_background'] === 'transparent' ? ' checked' : '' ?>> No background</label>
                                </div>
                                <?php $renderBackgroundPercentage('welcome_background_transparency'); ?>
                            </div>
                            <div class="field">
                                <label for="applicant-welcome-font-color">Welcome font color</label>
                                <div class="applicant-welcome-background-controls">
                                    <input type="color" id="applicant-welcome-font-color" name="welcome_font_color" value="<?= e($settings['welcome_font_color'] ?: $previewColors['text']) ?>">
                                    <label class="check"><input type="checkbox" name="automatic_welcome_font_color" value="1" aria-label="Automatic welcome font color"<?= $settings['welcome_font_color'] === '' ? ' checked' : '' ?>> Automatic</label>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($area === 'form'): ?>
                        <div class="field">
                            <label for="applicant-form-color">Form background color</label>
                            <input type="color" id="applicant-form-color" name="form_background_color" value="<?= e($settings['form_background_color'] ?: $previewColors['surface']) ?>" data-default-color="<?= e($previewColors['surface']) ?>">
                            <?php $renderBackgroundPercentage('form_background_transparency'); ?>
                        </div>
                        <div class="field" role="group" aria-labelledby="applicant-google-label">
                            <span class="field-label" id="applicant-google-label">Google Sign in</span>
                            <div class="applicant-google-controls">
                                <label class="check"><input type="checkbox" id="applicant-google-enabled" name="google_enabled" value="1"<?= !$googleConfigured ? ' disabled' : ($settings['google_enabled'] ? ' checked' : '') ?>> Enable Google Sign-in</label>
                                <?php if (!$googleConfigured): ?><a href="<?= e(page_url('signin')) ?>">Configure Google sign-in</a><?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="applicant-inspector-fields" data-applicant-panel="appearance">
                <fieldset class="applicant-banner-settings" data-applicant-banner-settings<?= $settings['appearance'] !== 'contemporary' ? ' hidden' : '' ?>>
                    <legend>Banner controls</legend>
                    <div class="applicant-banner-controls">
                        <div class="applicant-banner-column">
                            <div class="field">
                                <label for="applicant-banner-color">Banner color</label>
                                <input type="color" id="applicant-banner-color" name="banner_color" value="<?= e($settings['banner_color'] ?: $previewColors['accent']) ?>">
                            </div>
                            <label class="check"><input type="checkbox" name="hide_banner" value="1"<?= $settings['hide_banner'] ? ' checked' : '' ?>> Hide Banner</label>
                        </div>
                        <div class="applicant-banner-column">
                            <?php $renderBackgroundPercentage('banner_opacity'); ?>
                            <div class="field">
                                <label for="applicant-banner-logo-alignment">Logo alignment</label>
                                <select id="applicant-banner-logo-alignment" name="banner_logo_alignment">
                                    <?php foreach (ApplicantPage::BANNER_LOGO_ALIGNMENTS as $alignment => $label): ?>
                                        <option value="<?= e($alignment) ?>"<?= $settings['banner_logo_alignment'] === $alignment ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </fieldset>
                <?php foreach (['background' => 'Background image', 'logo' => 'College logo'] as $slot => $label):
                    $thumbnail = $settings[$slot] ?: ($slot === 'logo' ? ($siteTheme['brand_icon'] ?? '') : '');
                    $removeLabel = 'Remove ' . strtolower($label);
                ?>
                <div class="field theme-icon-field applicant-image-field" data-applicant-image-field="<?= e($slot) ?>">
                    <label for="applicant-<?= e($slot) ?>"><?= e($label) ?></label>
                    <div class="theme-icon-preview applicant-image-thumbnail">
                        <img data-applicant-thumbnail alt=""<?= $thumbnail === '' ? ' hidden' : ' src="' . e($thumbnail) . '"' ?>>
                        <span class="muted small" data-applicant-placeholder<?= $thumbnail !== '' ? ' hidden' : '' ?>>No image</span>
                    </div>
                    <div class="theme-icon-controls">
                        <input type="file" name="<?= e($slot) ?>" id="applicant-<?= e($slot) ?>" accept="image/png,image/jpeg,image/webp" aria-describedby="applicant-<?= e($slot) ?>-help applicant-<?= e($slot) ?>-status">
                        <button type="button" class="btn btn-danger btn-delete-icon theme-icon-remove" data-applicant-remove aria-label="<?= e($removeLabel) ?>" title="<?= e($removeLabel) ?>" hidden disabled><?= icon('trash') ?></button>
                    </div>
                    <label class="check" data-applicant-remove-fallback<?= $settings[$slot] === '' ? ' hidden' : '' ?>><input type="checkbox" name="remove_<?= e($slot) ?>" value="1" data-has-saved-image="<?= $settings[$slot] === '' ? '0' : '1' ?>"> <?= $slot === 'logo' ? 'Use Theme logo' : 'Remove saved background' ?></label>
                    <small class="muted" id="applicant-<?= e($slot) ?>-help">PNG, JPG or WebP up to 10 MB. Larger images are resized automatically.<?= $slot === 'logo' ? ' Defaults to the college logo in Theme settings.' : '' ?></small>
                    <p class="muted small" id="applicant-<?= e($slot) ?>-status" data-applicant-image-status role="status"></p>
                </div>
                <?php endforeach; ?>
                <div class="field applicant-lighting">
                    <div class="applicant-lighting-label">
                        <label for="applicant-background-lighting">Background lighting</label>
                        <output for="applicant-background-lighting"><?= $settings['background_lighting'] ?>%</output>
                    </div>
                    <input type="range" id="applicant-background-lighting" name="background_lighting" min="0" max="100" value="<?= $settings['background_lighting'] ?>" aria-describedby="applicant-lighting-help">
                    <div class="applicant-lighting-label muted small" id="applicant-lighting-help"><span>Base image</span><span>Lighter, softer colors</span></div>
                </div>
                <div class="field applicant-lighting" data-applicant-logo-size<?= $settings['appearance'] === 'contemporary' ? ' hidden' : '' ?>>
                    <div class="applicant-lighting-label">
                        <label for="applicant-logo-size">Logo size</label>
                        <output for="applicant-logo-size"><?= $settings['logo_size'] ?>%</output>
                    </div>
                    <input type="range" id="applicant-logo-size" name="logo_size" min="0" max="100" value="<?= $settings['logo_size'] ?>" aria-describedby="applicant-logo-size-help">
                    <div class="applicant-lighting-label muted small" id="applicant-logo-size-help"><span>Smallest</span><span>Largest</span></div>
                </div>
                <p class="muted small">College name, palette, and browser icon come from <a href="<?= e(page_url('theme')) ?>">Theme settings</a>.</p>
            </div>
        </aside>
        <div class="card applicant-inspector" data-applicant-screen="register"<?= $screen !== 'register' ? ' hidden' : '' ?>>
            <fieldset class="applicant-registration-settings">
                <legend>Create account form appearance</legend>
                <div class="applicant-registration-controls">
                    <div class="field">
                        <label for="applicant-registration-color">Form background color</label>
                        <input type="color" id="applicant-registration-color" name="registration_background_color" aria-label="Create account background color" value="<?= e($settings['registration_background_color'] ?: $previewColors['surface']) ?>" data-default-color="<?= e($previewColors['surface']) ?>">
                    </div>
                    <?php $renderBackgroundPercentage('registration_background_transparency'); ?>
                </div>
            </fieldset>
        </div>
    </div>
    <div class="admin-actions applicant-save-actions" id="applicant-save">
        <button class="btn btn-primary" type="submit">Save</button>
        <button class="btn" type="button" data-applicant-undo hidden disabled>Undo</button>
        <span data-applicant-save-feedback tabindex="-1" role="<?= $portalUrlPost || empty($applicationErrors) ? 'status' : 'alert' ?>"><?php
            if (!$portalUrlPost && !empty($applicationErrors)) {
                echo e(implode(' ', $applicationErrors));
            } elseif ($saved) {
                echo 'Applicant sign-in settings saved.';
            }
        ?></span>
    </div>
</form>
<dialog class="applicant-registration-dialog" id="applicant-registration-dialog" aria-label="Create account form editor">
    <button class="btn applicant-registration-fallback-close" type="button" data-applicant-close-registration autofocus>Close</button>
    <iframe title="Create account form editor"></iframe>
</dialog>
