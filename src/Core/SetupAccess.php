<?php
declare(strict_types=1);

namespace App\Core;

/** The setup route is the only caller that can unlock an installation request. */
final class SetupAccess
{
    private static bool $authorized = false;

    public static function key(): string
    {
        $key = $_SERVER['CRM_SETUP_KEY'] ?? '';
        return StaffAuth::isFpmRequest()
            && is_string($key) && preg_match('/\A[A-Za-z0-9_-]{32,128}\z/', $key) === 1 ? $key : '';
    }

    public static function installed(): bool
    {
        return StaffAuth::enabled() || is_file(dirname(SampleData::path()) . '/setup-complete');
    }

    public static function authorize(#[\SensitiveParameter] string $key, #[\SensitiveParameter] mixed $proof, mixed $expires): bool
    {
        self::$authorized = $key !== '' && hash_equals(self::key(), $key) && !self::installed()
            && is_int($expires) && $expires >= time()
            && is_string($proof) && hash_equals(hash('sha256', $key), $proof);
        return self::$authorized;
    }

    public static function authorized(): bool
    {
        return self::$authorized && self::key() !== '';
    }
}
