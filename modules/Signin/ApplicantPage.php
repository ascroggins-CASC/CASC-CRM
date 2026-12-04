<?php
declare(strict_types=1);

namespace App\Modules\Signin;

use App\Modules\Theme\ThemeSettings;
use RuntimeException;

require_once dirname(__DIR__) . '/Theme/ThemeSettings.php';
require_once __DIR__ . '/GoogleApplicantSignin.php';

final class ApplicantPage
{
    public const FIELDS = [
        'title' => ['Browser title', 'Applicant portal', 100, 'welcome'],
        'heading' => ['Welcome heading', 'Your next step starts here.', 100, 'welcome'],
        'intro' => ['Welcome text', 'Start an application or return to one you’ve already begun.', 400, 'welcome'],
        'login' => ['Sign-in heading', 'Sign in', 80, 'form'],
        'register' => ['Registration heading', 'Create an account', 80, 'form'],
        'email' => ['Email label', 'Email address', 60, 'form'],
        'password' => ['Password label', 'Password', 60, 'form'],
        'submit' => ['Sign-in button', 'Sign in', 60, 'form'],
        'create' => ['Create account link', 'Create an account', 60, 'form'],
        'recover' => ['Password recovery link', 'Forgot password?', 60, 'form'],
    ];

    public const APPEARANCES = [
        'panorama' => 'Panoramic',
        'trendy' => 'Trendy',
        'contemporary' => 'Contemporary',
    ];

    public const BANNER_LOGO_ALIGNMENTS = ['left' => 'Left', 'center' => 'Center', 'right' => 'Right'];

    public const BACKGROUND_PERCENTAGES = [
        'welcome_background_transparency' => 'Welcome background transparency',
        'form_background_transparency' => 'Sign-in form transparency',
        'registration_background_transparency' => 'Create account form transparency',
        'banner_opacity' => 'Banner opacity',
    ];

    private const WELCOME_BACKGROUNDS = ['automatic', 'custom', 'transparent'];

    private const LEGACY_LOGO_SIZES = ['small' => 0, 'medium' => 50, 'large' => 100];

    private static function percentage(mixed $value): int|false
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    }

    private static function isColor(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A#[0-9a-f]{6}\z/i', $value) === 1;
    }

    private static function legacyWelcomeFontColor(mixed $saved): string
    {
        foreach (['welcome_heading_color', 'welcome_intro_color'] as $key) {
            $color = $saved[$key] ?? '';
            if (self::isColor($color)) {
                return $color;
            }
        }
        return '';
    }

    private static function logoSize(mixed $value): int|false
    {
        return is_string($value) && isset(self::LEGACY_LOGO_SIZES[$value])
            ? self::LEGACY_LOGO_SIZES[$value] : self::percentage($value);
    }

    private static function path(): string
    {
        return dirname(getenv('CRM_THEME_STORE') ?: dirname(__DIR__, 2) . '/storage/site-theme.json') . '/applicant-signin.json';
    }

    public static function revision(): string
    {
        return is_file(self::path()) ? (string) hash_file('sha256', self::path()) : 'new';
    }

    public static function current(): array
    {
        $raw = is_file(self::path()) ? @file_get_contents(self::path()) : false;
        $saved = $raw === false ? [] : json_decode($raw, true);
        $settings = [];
        foreach (self::FIELDS as $key => [, $default, $limit]) {
            $value = $saved[$key] ?? null;
            $settings[$key] = is_string($value) && trim($value) !== '' && strlen($value) <= $limit ? $value : $default;
        }
        foreach (['email', 'password'] as $key) {
            $label = $saved['registration_' . $key . '_label'] ?? null;
            $settings['registration_' . $key . '_label'] = is_string($label) && $label !== '' && strlen($label) <= 60
                ? $label : $settings[$key];
        }
        $appearance = match ($saved['appearance'] ?? '') {
            'tinted' => 'trendy',
            'plain' => 'contemporary',
            default => $saved['appearance'] ?? '',
        };
        $settings['appearance'] = is_string($appearance) && isset(self::APPEARANCES[$appearance]) ? $appearance : 'panorama';
        $settings['background_lighting'] = self::percentage($saved['background_lighting'] ?? 0) ?: 0;
        $color = $saved['banner_color'] ?? null;
        $settings['banner_color'] = self::isColor($color) ? $color : '';
        $size = self::logoSize($saved['logo_size'] ?? 50);
        $settings['logo_size'] = $size === false ? 50 : $size;
        $background = $saved['welcome_background'] ?? '';
        $settings['welcome_background'] = is_string($background) && in_array($background, self::WELCOME_BACKGROUNDS, true) ? $background : 'automatic';
        $color = $saved['welcome_background_color'] ?? null;
        $settings['welcome_background_color'] = self::isColor($color) ? $color : '#ffffff';
        $settings['hide_banner'] = ($saved['hide_banner'] ?? false) === true;
        $color = $saved['welcome_font_color'] ?? self::legacyWelcomeFontColor($saved);
        $settings['welcome_font_color'] = self::isColor($color) ? strtolower($color) : '';
        foreach (self::BACKGROUND_PERCENTAGES as $key => $label) {
            $default = $key === 'banner_opacity' ? 100 - (self::percentage($saved['banner_transparency'] ?? 0) ?: 0) : 0;
            $percentage = self::percentage($saved[$key] ?? $default);
            $settings[$key] = $percentage === false ? $default : $percentage;
        }
        $alignment = $saved['banner_logo_alignment'] ?? '';
        $settings['banner_logo_alignment'] = is_string($alignment) && isset(self::BANNER_LOGO_ALIGNMENTS[$alignment]) ? $alignment : 'left';
        $settings['google_enabled'] = ($saved['google_enabled'] ?? false) === true;
        $color = $saved['form_background_color'] ?? null;
        $settings['form_background_color'] = ($saved['form_custom_background'] ?? true) === true && self::isColor($color)
            ? strtolower($color) : '';
        $registrationColor = $saved['registration_background_color'] ?? $settings['form_background_color'];
        $settings['registration_background_color'] = self::isColor($registrationColor) ? strtolower($registrationColor) : '';
        foreach (['background', 'logo'] as $slot) {
            $image = $saved[$slot] ?? '';
            $settings[$slot] = is_string($image) && strlen($image) <= 350000
                && preg_match('~\Adata:image/(?:png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}\z~', $image) === 1 ? $image : '';
        }
        return $settings;
    }

    public static function save(array $request, array $uploads): void
    {
        $settings = [];
        foreach (self::FIELDS as $key => [$label, , $limit]) {
            $value = is_string($request[$key] ?? null) ? trim($request[$key]) : '';
            if ($value === '' || strlen($value) > $limit || preg_match('//u', $value) !== 1) {
                throw new RuntimeException('Enter a valid value for ' . $label . ' within the field limit.', 422);
            }
            $settings[$key] = $value;
        }
        $appearance = $request['appearance'] ?? null;
        if (!is_string($appearance) || !isset(self::APPEARANCES[$appearance])) {
            throw new RuntimeException('Choose a listed background style.', 422);
        }
        $settings['appearance'] = $appearance;
        $lighting = self::percentage($request['background_lighting'] ?? 0);
        if ($lighting === false) {
            throw new RuntimeException('Choose a background lighting level from 0 to 100.', 422);
        }
        $settings['background_lighting'] = $lighting;
        $banner = $request['banner_color'] ?? '';
        if (!is_string($banner) || ($banner !== '' && !self::isColor($banner))) {
            throw new RuntimeException('Choose a valid banner color.', 422);
        }
        $settings['banner_color'] = strtolower($banner);
        $size = self::logoSize($request['logo_size'] ?? 50);
        if ($size === false) {
            throw new RuntimeException('Choose a college logo size from 0 to 100.', 422);
        }
        $settings['logo_size'] = $size;
        $background = $request['welcome_background'] ?? 'automatic';
        if (!is_string($background) || !in_array($background, self::WELCOME_BACKGROUNDS, true)) {
            throw new RuntimeException('Choose a listed welcome text background.', 422);
        }
        $settings['welcome_background'] = ($request['remove_welcome_background'] ?? '') === '1'
            ? 'transparent' : $background;
        $color = $request['welcome_background_color'] ?? '#ffffff';
        if (!self::isColor($color)) {
            throw new RuntimeException('Choose a valid welcome text background color.', 422);
        }
        $settings['welcome_background_color'] = strtolower($color);
        $settings['hide_banner'] = ($request['hide_banner'] ?? '') === '1';
        if (array_key_exists('banner_logo_alignment', $request)) {
            $alignment = $request['banner_logo_alignment'];
            if (!is_string($alignment) || !isset(self::BANNER_LOGO_ALIGNMENTS[$alignment])) {
                throw new RuntimeException('Choose a listed banner logo alignment.', 422);
            }
            $settings['banner_logo_alignment'] = $alignment;
        }
        if (array_key_exists('welcome_font_color', $request)) {
            $color = $request['welcome_font_color'];
            if (!self::isColor($color)) {
                throw new RuntimeException('Choose a valid welcome font color.', 422);
            }
            $settings['welcome_font_color'] = ($request['automatic_welcome_font_color'] ?? '') === '1' ? '' : strtolower($color);
        }
        foreach (self::BACKGROUND_PERCENTAGES as $key => $label) {
            if (!array_key_exists($key, $request)) { continue; }
            $percentage = self::percentage($request[$key]);
            if ($percentage === false) {
                throw new RuntimeException('Choose a percentage from 0 to 100 for ' . strtolower($label) . '.', 422);
            }
            $settings[$key] = $percentage;
        }
        $color = $request['form_background_color'] ?? '';
        if ($color !== '' && !self::isColor($color)) {
            throw new RuntimeException('Choose a valid sign-in form background color.', 422);
        }
        $settings['form_background_color'] = strtolower($color);
        $settings['google_enabled'] = ($request['google_enabled'] ?? '') === '1';
        if ($settings['google_enabled'] && GoogleApplicantSignin::configuration() === null) {
            throw new RuntimeException('Configure Google sign-in before enabling it.', 422);
        }
        $registrationColor = $request['registration_background_color'] ?? null;
        if ($registrationColor !== null && $registrationColor !== '' && !self::isColor($registrationColor)) {
            throw new RuntimeException('Choose a valid create account form background color.', 422);
        }
        $newImages = [];
        foreach (['background' => 'background image', 'logo' => 'college logo'] as $slot => $label) {
            $upload = $uploads[$slot] ?? [];
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { continue; }
            if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null)
                || !is_uploaded_file($upload['tmp_name']) || ($upload['size'] ?? 0) > ThemeSettings::ICON_MAX_BYTES) {
                throw new RuntimeException('Choose a PNG, JPG or WebP for the ' . $label . ' up to 256 KB.', 422);
            }
            $bytes = file_get_contents($upload['tmp_name']);
            if ($bytes === false) { throw new RuntimeException('The ' . $label . ' could not be read.', 422); }
            $newImages[$slot] = ThemeSettings::imageData($bytes);
        }
        $path = self::path();
        $lock = @fopen($path . '.lock', 'c');
        if ($lock === false) { throw new RuntimeException('Applicant sign-in settings could not be saved.'); }
        $temporary = false;
        try {
            if (!flock($lock, LOCK_EX)) { throw new RuntimeException('Applicant sign-in settings are busy.'); }
            if (!is_string($request['revision'] ?? null) || !hash_equals(self::revision(), $request['revision'])) {
                throw new RuntimeException('These settings changed in another tab. Reload before saving.', 409);
            }
            $current = self::current();
            $settings['banner_logo_alignment'] ??= $current['banner_logo_alignment'];
            $settings['welcome_font_color'] ??= $current['welcome_font_color'];
            $settings += array_intersect_key($current, self::BACKGROUND_PERCENTAGES);
            $settings['registration_email_label'] = $current['registration_email_label'];
            $settings['registration_password_label'] = $current['registration_password_label'];
            $settings['registration_background_color'] = $registrationColor === null
                ? $current['registration_background_color'] : strtolower($registrationColor);
            foreach (['background', 'logo'] as $slot) {
                $settings[$slot] = $newImages[$slot] ?? (($request['remove_' . $slot] ?? '') === '1' ? '' : $current[$slot]);
            }
            $temporary = tempnam(dirname($path), 'applicant-signin-');
            if ($temporary === false || file_put_contents($temporary, json_encode($settings, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n") === false
                || !rename($temporary, $path)) {
                throw new RuntimeException('Applicant sign-in settings could not be saved.');
            }
        } finally {
            if (is_string($temporary) && is_file($temporary)) { unlink($temporary); }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
