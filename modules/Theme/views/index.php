<?php
$themeReadOnly = empty($localPreview) && \App\Core\StaffAuth::user() === null;
$palettes = \App\Modules\Theme\ThemeColors::PALETTES;
$theme = \App\Modules\Theme\ThemeSettings::current();
$savedCustom = \App\Modules\Theme\ThemeSettings::customColors($theme) ?? \App\Modules\Theme\ThemeSettings::paletteColors($theme);
$editingCustom = !empty($applicationErrors) && ($_POST['palette'] ?? null) === 'custom';
$selectedPalette = $editingCustom ? 'custom' : $theme['palette'];
$savedBrand = \App\Modules\Theme\ThemeSettings::brandColors($theme);
$brandDraft = $editingCustom ? \App\Modules\Theme\ThemeSettings::brandColors(['brand_colors' => $_POST['brand_colors'] ?? null] + $theme) : $savedBrand;
$themeSaved = !empty($_SESSION['theme_saved']); unset($_SESSION['theme_saved']);
?>
<div class="page-head"><div><h2><?= icon('palette') ?> Theme</h2><p class="muted intro">A consistent name and appearance across your campus workspace.</p></div><span class="preview-label">Admin only</span></div>

<?php if ($themeSaved): ?><div class="notice" role="status">Theme saved.</div><?php endif; ?>
<?php if (!empty($applicationErrors)): ?><div class="notice" role="alert"><?= e(implode(' ', $applicationErrors)) ?></div><?php endif; ?>
<?php if ($themeReadOnly): ?><div class="notice">To save theme changes, open the CRM on this computer at <a href="http://127.0.0.1:8000/?page=theme">localhost</a>.</div><?php endif; ?>
<form method="post" id="theme-settings-form">
<input type="hidden" name="action" value="save-theme"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="theme_revision" value="<?= e(\App\Modules\Theme\ThemeSettings::revision()) ?>">
<section class="card admin-form-card"><h2>Site identity</h2><div class="field"><label for="site-name">Campus name</label><input id="site-name" name="site_name" value="<?= e($theme['name']) ?>" maxlength="64" placeholder="Example College" data-site-name></div><div class="field">
    <div class="field-label-row theme-privacy-label">
        <label for="privacy-email">Privacy contact email</label>
        <?= information_icon('Privacy contact email', 'Enter the campus email address people should use for questions about how the CRM handles their personal information. This address is saved for the future privacy policy.', 'help') ?>
    </div>
    <input type="email" id="privacy-email" name="privacy_email" value="<?= e($theme['privacy_email']) ?>" placeholder="privacy@example.com">
</div></section>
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
<section class="card admin-form-card"><h2>Palette</h2><p class="muted small">Choose a preset or create a custom palette. Use the theme toggle to preview light and dark mode.</p><div class="admin-palette-grid">
<?php foreach ($palettes as $key => $palette): ?><label class="admin-palette"><input type="radio" name="palette" value="<?= e($key) ?>" <?= $key === $selectedPalette ? 'checked' : '' ?> data-palette-css="<?= e(\App\Modules\Theme\ThemeColors::css($palette)) ?>"><span><?= e($palette['label']) ?></span></label><?php endforeach; ?>
<label class="admin-palette"><input type="radio" name="palette" value="custom" <?= $selectedPalette === 'custom' ? 'checked' : '' ?> data-palette-css="<?= e(\App\Modules\Theme\ThemeColors::css($savedCustom)) ?>"><span>Custom</span></label>
</div>
<div class="theme-custom-palette" data-saved-palette="<?= e($theme['palette']) ?>">
    <fieldset class="theme-custom-colors">
        <legend>Custom colors</legend>
        <?php foreach (['accent' => ['Accent', 'Buttons, links, and active items'], 'flare' => ['Flare', 'Subtle tint on the page, cards, and sidebar']] as $role => [$label, $help]): ?>
            <label for="theme-<?= e($role) ?>">
                <span><strong><?= e($label) ?></strong><small class="muted"><?= e($help) ?></small></span>
                <input type="color" id="theme-<?= e($role) ?>" name="brand_colors[<?= e($role) ?>]" value="<?= e($brandDraft[$role]) ?>" data-saved-color="<?= e($savedBrand[$role]) ?>">
            </label>
        <?php endforeach; ?>
    </fieldset>
    <p class="muted small theme-custom-feedback" data-custom-palette-feedback role="status"></p>
</div>
</section><div class="admin-actions"><button class="btn btn-primary" type="submit" <?= $themeReadOnly ? 'disabled' : '' ?>>Save theme</button><button class="btn" type="button" data-reset-theme>Reset unsaved changes</button></div></form>
