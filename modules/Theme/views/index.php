<?php
$themeReadOnly = empty($localPreview) && \App\Core\StaffAuth::user() === null;
$palettes = \App\Modules\Theme\ThemeColors::PALETTES;
$theme = \App\Modules\Theme\ThemeSettings::current();
$themeSaved = !empty($_SESSION['theme_saved']); unset($_SESSION['theme_saved']);
?>
<div class="page-head"><div><h2><?= icon('palette') ?> Theme</h2><p class="muted intro">A consistent name and appearance across your campus workspace.</p></div><span class="preview-label">Admin only</span></div>
<div class="notice">Try a palette, then save the theme to apply it across the workspace. Changes remain after you leave or reload.</div>
<?php if ($themeSaved): ?><div class="notice" role="status">Theme saved.</div><?php endif; ?>
<?php if (!empty($applicationErrors)): ?><div class="notice" role="alert"><?= e(implode(' ', $applicationErrors)) ?></div><?php endif; ?>
<?php if ($themeReadOnly): ?><div class="notice">To save theme changes, open the CRM on this computer at <a href="http://127.0.0.1:8000/?page=theme">localhost</a>.</div><?php endif; ?>
<form method="post" id="theme-settings-form">
<input type="hidden" name="action" value="save-theme"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="theme_revision" value="<?= e(\App\Modules\Theme\ThemeSettings::revision()) ?>">
<section class="card admin-form-card"><h2>Site identity</h2><div class="field"><label for="site-name">Campus name</label><input id="site-name" name="site_name" value="<?= e($theme['name']) ?>" maxlength="64" placeholder="Example College" data-site-name></div><div class="field"><label for="privacy-email">Privacy contact email</label><input type="email" id="privacy-email" name="privacy_email" value="<?= e($theme['privacy_email']) ?>" placeholder="privacy@example.com"><small class="muted">Saved for the future privacy policy contact.</small></div></section>
<section class="card admin-form-card"><h2>Icons</h2><p class="muted small">Upload a PNG, JPG or WebP up to 10 MB. Larger images are resized automatically, keeping their proportions and transparency. Square images work best for browser tabs.</p>
<noscript><p class="notice">Enable JavaScript to upload icons. Other theme settings can still be saved.</p></noscript>
<div class="theme-icon-grid">
<?php foreach (['favicon'=>'Browser tab icon','brand_icon'=>'Top-left logo'] as $slot=>$label): ?>
<div class="field theme-icon-field"><label for="<?= e($slot) ?>-upload"><?= e($label) ?></label>
<div class="theme-icon-preview" aria-label="<?= e($label.' preview') ?>"><img data-icon-preview="<?= e($slot) ?>" src="<?= e($theme[$slot] ?? 'static/favicon.svg') ?>" alt="<?= e($label.' preview') ?>"></div>
<div class="theme-icon-controls"><input type="file" id="<?= e($slot) ?>-upload" accept="image/png,image/jpeg,image/webp" data-icon-upload="<?= e($slot) ?>" aria-describedby="<?= e($slot) ?>-status"><input type="hidden" name="<?= e($slot) ?>_data" data-icon-data="<?= e($slot) ?>" value="">
<input type="hidden" name="remove_<?= e($slot) ?>" value="0" data-icon-removal="<?= e($slot) ?>">
<button type="button" class="btn btn-danger btn-delete-icon theme-icon-remove" data-icon-remove="<?= e($slot) ?>" data-has-icon="<?= empty($theme[$slot]) ? 'false' : 'true' ?>" aria-label="<?= e('Remove '.$label) ?>" title="Remove icon" <?= empty($theme[$slot]) ? 'disabled' : '' ?>><?= icon('trash') ?></button>
</div>
<p class="muted small" id="<?= e($slot) ?>-status" data-icon-status="<?= e($slot) ?>" role="status">Changes apply when you save the theme.</p>
</div><?php endforeach; ?>
</div></section>
<section class="card admin-form-card"><h2>Palette</h2><p class="muted small">Each template palette includes light and dark colors. Use the theme toggle above to try both.</p><div class="admin-palette-grid">
<?php foreach ($palettes as $key => $palette): ?><label class="admin-palette"><input type="radio" name="palette" value="<?= e($key) ?>" <?= $key === $theme['palette'] ? 'checked' : '' ?> data-palette-css="<?= e(\App\Modules\Theme\ThemeColors::css($palette)) ?>"><span><?= e($palette['label']) ?></span></label><?php endforeach; ?>
</div></section><div class="admin-actions"><button class="btn btn-primary" type="submit" <?= $themeReadOnly ? 'disabled' : '' ?>>Save theme</button><button class="btn" type="button" data-reset-theme>Reset unsaved changes</button></div></form>
