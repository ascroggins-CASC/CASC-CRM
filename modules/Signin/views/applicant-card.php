<?php
$editText = static function (string $key) use ($isEditor, $settings): void {
    if ($isEditor): ?>
        <button type="button" class="applicant-edit-target" data-applicant-target="<?= e($key) ?>"><?= e($settings[$key]) ?></button>
    <?php else: echo e($settings[$key]); endif;
};
$collegeLogo = $settings['logo'] ?: ($siteTheme['brand_icon'] ?? '');
$bannerColor = $settings['banner_color'];
$bannerText = $bannerColor !== '' && \App\Modules\Theme\ThemeColors::luminance($bannerColor) > .179 ? '#000000' : '#ffffff';
$welcomeColor = $settings['welcome_background_color'];
$welcomeText = \App\Modules\Theme\ThemeColors::luminance($welcomeColor) > .179 ? '#000000' : '#ffffff';
$appearance = $screen === 'register' ? 'panorama' : $settings['appearance'];
$formBackground = $screen === 'register' ? 'registration_background_' : 'form_background_';
$formColor = $settings[$formBackground . 'color'];
$formTransparency = $settings[$formBackground . 'transparency'];
$formPalette = \App\Modules\Theme\ThemeSettings::paletteColors($siteTheme)['light'];
$formDefaultColor = $formPalette['surface'];
$formColor = $formColor ?: $formDefaultColor;
$customFormColor = $formTransparency > 0 || $formColor !== $formDefaultColor;
$formText = $customFormColor && \App\Modules\Theme\ThemeColors::luminance($formColor) > .179 ? '#000000' : '#ffffff';
$contrastRegistrationButton = $screen === 'register' && $customFormColor
    && \App\Modules\Theme\ThemeColors::contrast($formColor, $formPalette['accent']) < 3;
?>
<div class="applicant-stage" data-applicant-stage data-screen="<?= e($screen) ?>"<?= $settings['background_lighting'] >= 65 ? ' data-light-photo' : '' ?> style="--applicant-background-lighting:<?= $settings['background_lighting'] ?>;--applicant-logo-size:<?= $settings['logo_size'] ?>" data-appearance="<?= e($appearance) ?>"<?= $settings['hide_banner'] ? ' data-hide-banner' : '' ?><?= $formTransparency > 0 ? ' data-form-translucent' : '' ?><?= $isEditor ? ' data-applicant-region="appearance" data-registration-accent="' . e($formPalette['accent']) . '"' : '' ?>>
    <?php if (empty($fullPageCover)): ?><img class="applicant-cover" data-applicant-cover data-applicant-image="background" alt=""<?= $settings['background'] === '' ? ' hidden' : ' src="' . e($settings['background']) . '"' ?>><?php endif; ?>
    <section class="applicant-welcome" aria-label="Welcome">
        <div class="applicant-campus applicant-welcome-brand"<?= $isEditor ? ' data-applicant-banner' : '' ?> data-banner-logo-alignment="<?= e($settings['banner_logo_alignment']) ?>" style="--applicant-banner-opacity:<?= $settings['banner_opacity'] ?><?= $bannerColor !== '' ? ';--applicant-banner-color:' . e($bannerColor) . ';--applicant-banner-text:' . e($bannerText) : '' ?>">
            <img data-applicant-image="logo"<?= $isEditor ? ' data-image-fallback="' . e($siteTheme['brand_icon'] ?? '') . '"' : '' ?> alt="<?= e($siteTheme['name'] ?: 'Campus logo') ?>"<?= $collegeLogo === '' ? ' hidden' : ' src="' . e($collegeLogo) . '"' ?>>
            <?php if ($siteTheme['name'] !== ''): ?><span><?= e($siteTheme['name']) ?></span><?php endif; ?>
        </div>
        <div class="applicant-welcome-copy" data-welcome-background="<?= e($settings['welcome_background']) ?>" style="--applicant-welcome-color:<?= e($welcomeColor) ?>;--applicant-welcome-text:<?= e($welcomeText) ?><?= $settings['welcome_background_transparency'] > 0 ? ';--applicant-welcome-transparency:' . $settings['welcome_background_transparency'] : '' ?><?= $settings['welcome_font_color'] !== '' ? ';--applicant-welcome-font-color:' . e($settings['welcome_font_color']) : '' ?>"<?= $isEditor ? ' data-applicant-region="welcome"' : '' ?>>
            <?php if ($isEditor): ?><p class="applicant-welcome-title"><?php $editText('heading'); ?></p>
            <?php else: ?><h1 class="applicant-welcome-title"><?php $editText('heading'); ?></h1><?php endif; ?>
            <p class="applicant-welcome-intro"><?php $editText('intro'); ?></p>
        </div>
    </section>
    <section class="applicant-credentials"<?= $contrastRegistrationButton ? ' data-contrast-registration-button' : '' ?><?php if ($customFormColor): ?> data-custom-form-background style="--applicant-form-color:<?= e($formColor) ?>;--applicant-form-text:<?= e($formText) ?><?= $formTransparency > 0 ? ';--applicant-form-transparency:' . $formTransparency : '' ?>"<?php endif; ?><?= $isEditor ? ' data-applicant-region="' . ($screen === 'register' ? 'registration' : 'form') . '"' : '' ?>>
        <?php if ($isEditor): ?>
            <div class="applicant-registration-overlay" data-applicant-screen="register"<?= $screen !== 'register' ? ' hidden' : '' ?>>
                <div class="applicant-registration-overlay-actions">
                    <a class="btn btn-primary" data-applicant-open-registration aria-haspopup="dialog" aria-controls="applicant-registration-dialog" href="<?= e(\App\Modules\Signin\ApplicantRegistrationForm::url()) ?>"><?= icon('edit') ?> Edit form</a>
                </div>
            </div>
        <?php endif; ?>
        <?php require __DIR__ . '/applicant-actions.php'; ?>
    </section>
</div>
