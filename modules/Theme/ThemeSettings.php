<?php
declare(strict_types=1);

namespace App\Modules\Theme;

require_once __DIR__ . '/ThemeColors.php';

/** Shared appearance settings, stored privately until database configuration is connected. */
final class ThemeSettings
{
    public const ICON_MAX_BYTES = 262144;
    public const PRODUCT_NAME = 'CoCampus';
    public const WORKSPACE_LABEL = 'Campus workspace';
    public const DEFAULTS = ['name' => '', 'palette' => 'indigo', 'privacy_email' => ''];

    private static function path(): string { return getenv('CRM_THEME_STORE') ?: dirname(__DIR__, 2) . '/storage/site-theme.json'; }
    public static function revision(): string { return is_file(self::path()) ? hash_file('sha256', self::path()) : 'new'; }

    public static function current(): array
    {
        if (!is_file(self::path())) { return self::DEFAULTS; }
        try { $settings = json_decode((string) file_get_contents(self::path()), true, 8, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return self::DEFAULTS; }
        if (!self::valid($settings)) { return self::DEFAULTS; }
        if ($settings['name'] === self::PRODUCT_NAME) {
            $settings['name'] = '';
        }
        return $settings;
    }

    private static function valid(mixed $settings): bool
    {
        return is_array($settings) && is_string($settings['name'] ?? null) && strlen($settings['name']) <= 64
            && is_string($settings['palette'] ?? null)
            && (isset(ThemeColors::PALETTES[$settings['palette']])
                || ($settings['palette'] === 'custom' && self::customColors($settings) !== null))
            && is_string($settings['privacy_email'] ?? null) && strlen($settings['privacy_email']) <= 254
            && ($settings['privacy_email'] === '' || filter_var($settings['privacy_email'], FILTER_VALIDATE_EMAIL))
            && self::validIcon($settings['favicon'] ?? '') && self::validIcon($settings['brand_icon'] ?? '');
    }

    public static function customColors(array $settings): ?array
    {
        return ThemeColors::normalize($settings['custom_colors']['light'] ?? null, $settings['custom_colors']['dark'] ?? null);
    }

    private static function normalizeBrandColors(mixed $values): ?array
    {
        if (!is_array($values) || !ThemeColors::isHex($values['accent'] ?? null) || !ThemeColors::isHex($values['flare'] ?? null)) {
            return null;
        }
        return ['accent' => strtolower($values['accent']), 'flare' => strtolower($values['flare'])];
    }

    public static function brandColors(array $settings): array
    {
        $saved = self::normalizeBrandColors($settings['brand_colors'] ?? null);
        if ($saved !== null) { return $saved; }
        $legacy = self::customColors($settings);
        $light = ($legacy ?? self::paletteColors($settings))['light'];
        return ['accent' => $light['accent'], 'flare' => $legacy === null ? $light['accent'] : $light['bg']];
    }

    public static function previewCustomColors(array $input, array $current): ?array
    {
        if (!array_key_exists('brand_colors', $input)) { return self::customColors($input); }
        $brand = self::normalizeBrandColors($input['brand_colors']);
        if ($brand === null) { return null; }
        if ($brand === self::brandColors($current) && ($saved = self::customColors($current)) !== null) {
            return $saved;
        }
        return ThemeColors::fromBrandColors($brand['accent'], $brand['flare']);
    }

    public static function paletteColors(array $settings): array
    {
        return $settings['palette'] === 'custom' ? self::customColors($settings) : ThemeColors::PALETTES[$settings['palette']];
    }

    private static function validIcon(mixed $icon): bool
    {
        return is_string($icon) && ($icon === '' || (strlen($icon) <= 350000 && preg_match('~^data:image/(?:png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}$~D', $icon) === 1));
    }

    /** Image-only data URLs keep uploaded bytes out of executable/public upload paths. */
    public static function imageData(string $bytes): string
    {
        if (strlen($bytes) > self::ICON_MAX_BYTES) { throw new \RuntimeException('Each icon must be 256 KB or smaller.',422); }
        $image=@getimagesizefromstring($bytes);
        $mime=$image['mime'] ?? '';
        if (!$image || !in_array($mime,['image/png','image/jpeg','image/webp'],true) || $image[0]<1 || $image[1]<1 || $image[0]>1024 || $image[1]>1024) {
            throw new \RuntimeException('Upload a PNG, JPG or WebP image no larger than 1024 by 1024 pixels.',422);
        }
        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    public static function save(array $input): void
    {
        $settings = ['name' => is_string($input['site_name'] ?? null) ? trim($input['site_name']) : null, 'palette' => $input['palette'] ?? null,
            'privacy_email' => is_string($input['privacy_email'] ?? null) ? trim($input['privacy_email']) : null];
        if ($settings['palette'] !== 'custom' && !self::valid($settings)) {
            throw new \RuntimeException('Use a campus name of up to 64 characters, a listed palette, and a valid privacy email if provided.');
        }
        $lock = fopen(dirname(self::path()) . '/site-theme.lock', 'c');
        if ($lock === false) { throw new \RuntimeException('Theme settings could not be saved.'); }
        $temporary = false;
        try {
            if (!flock($lock, LOCK_EX)) { throw new \RuntimeException('Theme settings could not be saved.'); }
            if (!is_string($input['theme_revision'] ?? null) || !hash_equals(self::revision(), $input['theme_revision'])) { throw new \RuntimeException('The theme changed in another tab. Reload before saving.', 409); }
            $current=self::current();
            if ($settings['palette'] === 'custom') {
                $colors = self::previewCustomColors($input, $current);
                if ($colors === null) { throw new \RuntimeException('Choose a valid accent and flare color.', 422); }
                $problems = ThemeColors::problems($colors);
                if ($problems !== []) { throw new \RuntimeException($problems[0], 422); }
                $settings['custom_colors'] = $colors;
                if (($brand = self::normalizeBrandColors($input['brand_colors'] ?? null)) !== null) {
                    $settings['brand_colors'] = $brand;
                }
                if (!self::valid($settings)) { throw new \RuntimeException('Use a campus name of up to 64 characters and a valid privacy email if provided.'); }
            } elseif (($savedColors = self::customColors($current)) !== null) {
                $settings['custom_colors'] = $savedColors;
                if (isset($current['brand_colors'])) { $settings['brand_colors'] = self::brandColors($current); }
            }
            foreach (['favicon','brand_icon'] as $slot) {
                if (!empty($current[$slot])) { $settings[$slot]=$current[$slot]; }
                if (($input['remove_'.$slot] ?? '') === '1') { unset($settings[$slot]); }
                $encoded=$input[$slot.'_data'] ?? '';
                if (!is_string($encoded) || strlen($encoded)>350000) { throw new \RuntimeException('Each icon must be 256 KB or smaller.',422); }
                if ($encoded!=='') {
                    if (!preg_match('~^data:image/(?:png|jpeg|webp);base64,([A-Za-z0-9+/]+={0,2})$~D',$encoded,$matches)) { throw new \RuntimeException('Choose a PNG, JPG or WebP image.',422); }
                    $bytes=base64_decode($matches[1],true);
                    if ($bytes===false) { throw new \RuntimeException('The icon could not be read.',422); }
                    $settings[$slot]=self::imageData($bytes);
                }
            }
            $temporary = tempnam(dirname(self::path()), 'theme-');
            if ($temporary === false || file_put_contents($temporary, json_encode($settings, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n") === false || !rename($temporary, self::path())) {
                throw new \RuntimeException('Theme settings could not be saved.');
            }
        } finally {
            if (is_string($temporary) && is_file($temporary)) { unlink($temporary); }
            flock($lock, LOCK_UN); fclose($lock);
        }
    }

    public static function css(): string { return ThemeColors::css(self::paletteColors(self::current())); }
}
