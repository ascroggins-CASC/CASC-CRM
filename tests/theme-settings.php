<?php
declare(strict_types=1);
// Test private file persistence without changing the user's selected theme.
$root = sys_get_temp_dir() . '/crm-theme-test-' . bin2hex(random_bytes(8));
foreach (['', '/modules', '/modules/Theme', '/storage'] as $directory) { mkdir($root . $directory); }
foreach (['ThemeSettings.php', 'ThemeColors.php'] as $file) { copy(dirname(__DIR__) . '/modules/Theme/' . $file, $root . '/modules/Theme/' . $file); }
require $root . '/modules/Theme/ThemeSettings.php';
use App\Modules\Theme\ThemeSettings as Theme;
$expect = static function ($ok, $message) { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function ($action) { $rejected = false; try { $action(); } catch (RuntimeException) { $rejected = true; } if (!$rejected) { throw new LogicException('Invalid theme accepted'); } };
try {
    $expect(Theme::current() === Theme::DEFAULTS, 'Default theme unavailable');
    file_put_contents($root . '/storage/site-theme.json', json_encode(['name' => 'CoCampus', 'palette' => 'navy', 'privacy_email' => '']));
    $expect(Theme::current()['name'] === '' && Theme::current()['palette'] === 'navy', 'Legacy product name leaked into campus branding');
    unlink($root . '/storage/site-theme.json');
    $input = ['site_name' => 'Campus TEST', 'privacy_email' => 'privacy@example.com', 'palette' => 'navy', 'theme_revision' => 'new'];
    Theme::save($input);
    $expect(Theme::current()['name'] === 'Campus TEST' && Theme::current()['palette'] === 'navy', 'Saved theme did not persist');
    $stored = json_decode(file_get_contents($root . '/storage/site-theme.json'), true);
    $expect($stored === Theme::current(), 'Theme was not stored on disk');
    $expect(str_contains(Theme::css(), '#004e81'), 'Saved palette missing from generated CSS');
    $reject(static fn () => Theme::save($input));
    $input['theme_revision'] = Theme::revision(); $input['palette'] = '</style><script>';
    $reject(static fn () => Theme::save($input));
    $input['palette'] = 'ocean'; $input['privacy_email'] = 'invalid';
    $reject(static fn () => Theme::save($input));
    $expect(Theme::current() === $stored, 'Failed save replaced theme');
    $input['privacy_email'] = ''; Theme::save($input);
    $expect(Theme::current()['palette'] === 'ocean', 'Existing theme could not be updated');
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6zKsAAAAASUVORK5CYII=');
    $icon=Theme::imageData($png);
    $expect(str_starts_with($icon,'data:image/png;base64,'),'Image data URL invalid');
    $reject(static fn()=>Theme::imageData('<svg onload="alert(1)"></svg>'));
    $reject(static fn()=>Theme::imageData(str_repeat('x',Theme::ICON_MAX_BYTES+1)));
    $stored=Theme::current();$stored['favicon']=$icon;$stored['brand_icon']=$icon;
    file_put_contents($root.'/storage/site-theme.json',json_encode($stored));
    $input['theme_revision']=Theme::revision();Theme::save($input);
    $expect(Theme::current()['favicon']===$icon && Theme::current()['brand_icon']===$icon,'Normal save erased existing icons');
    $input['theme_revision']=Theme::revision();
    $reject(static fn()=>Theme::save(array_replace($input,['favicon_data'=>'data:image/png;base64,'.base64_encode('<svg></svg>')])));
    $expect(Theme::current()['favicon']===$icon,'Invalid upload changed saved icon');
    $input['remove_favicon']='1';Theme::save($input);
    $expect(!isset(Theme::current()['favicon']) && Theme::current()['brand_icon']===$icon,'Independent icon reset failed');
    Theme::save(array_replace($input, ['site_name' => '', 'theme_revision' => Theme::revision()]));
    $expect(Theme::current()['name'] === '', 'The campus name could not be cleared');
    $colors = \App\Modules\Theme\ThemeColors::PALETTES['navy'];
    $colors['light']['accent'] = '#003366';
    $colors['dark']['accent'] = '#8fd6ff';
    $custom = array_replace($input, ['palette' => 'custom', 'custom_colors' => $colors, 'theme_revision' => Theme::revision()]);
    Theme::save($custom);
    $expect(Theme::current()['palette'] === 'custom', 'Custom palette selection did not persist');
    $expect(str_contains(Theme::css(), '--accent: #003366;') && str_contains(Theme::css(), '--accent: #8fd6ff;'), 'Saved custom colors missing from CSS');
    $custom['theme_revision'] = Theme::revision();
    $unreadable = $custom;
    $unreadable['custom_colors']['light']['accent'] = '#ffffff';
    $reject(static fn () => Theme::save($unreadable));
    $malformed = $custom;
    $malformed['custom_colors']['dark']['accent'] = '#ffffff;' . '</style>';
    $reject(static fn () => Theme::save($malformed));
    Theme::save(array_replace($custom, ['palette' => 'ocean']));
    $expect(Theme::current()['custom_colors']['light']['accent'] === '#003366', 'Switching palettes erased the custom colors');
    $expect(!str_contains(Theme::css(), '--accent: #003366;'), 'Inactive custom palette changed the workspace');
    $restored = array_replace($custom, ['theme_revision' => Theme::revision()]);
    unset($restored['custom_colors']);
    $restored['brand_colors'] = Theme::brandColors(Theme::current());
    Theme::save($restored);
    $expect(Theme::current()['custom_colors']['dark']['accent'] === '#8fd6ff', 'Unchanged brand controls replaced legacy colors');
    $brand = ['accent' => '#ffffff', 'flare' => '#ff0066'];
    Theme::save(array_replace($restored, ['brand_colors' => $brand, 'theme_revision' => Theme::revision()]));
    $theme = Theme::current();
    $expect($theme['brand_colors'] === $brand, 'Brand choices did not persist');
    $expect($theme['custom_colors']['light']['accent'] !== $brand['accent'], 'Unreadable accent was not adjusted for light mode');
    $expect($theme['custom_colors']['dark']['accent'] === $brand['accent'], 'Readable accent changed in dark mode');
    $expect(\App\Modules\Theme\ThemeColors::problems($theme['custom_colors']) === [], 'Derived colors fail the contrast checks');
    echo "Theme checks passed: two-color generation, legacy settings, preset and custom palette CSS, invalid inputs, stale saves, and replacement.\n";
} finally {
    foreach (['/modules/Theme/ThemeSettings.php', '/modules/Theme/ThemeColors.php', '/storage/site-theme.json', '/storage/site-theme.lock'] as $file) { if (is_file($root . $file)) { unlink($root . $file); } }
    foreach (['/modules/Theme', '/modules', '/storage', ''] as $directory) { rmdir($root . $directory); }
}
