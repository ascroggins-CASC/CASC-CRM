<?php
declare(strict_types=1);

namespace App\Core;
require_once __DIR__ . '/LanPreview.php';
require_once __DIR__ . '/StaffAuth.php';

/** Local prototype role simulation. This is not production authentication. */
final class DemoAccess
{
    public static function isLocalPreview(): bool
    {
        return PHP_SAPI === 'cli-server'
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            && in_array($_SERVER['SERVER_NAME'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)
            && preg_match('/\A(?:127\.0\.0\.1|localhost|\[::1\])(?::[0-9]{1,5})?\z/i', $_SERVER['HTTP_HOST'] ?? '') === 1;
    }

    public static function start(): void
    {
        if (StaffAuth::enabled()) { StaffAuth::start(); return; }
        if (!self::hasPreviewSession()) {
            return;
        }
        $path = dirname(__DIR__, 2) . (self::isLocalPreview() ? '/storage/demo-sessions' : '/storage/lan-demo-sessions');
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
            throw new \RuntimeException('Unable to create demo session storage.');
        }
        session_save_path($path);
        $local = self::isLocalPreview();
        $cookie = $local ? 'cocampus_local_demo' : 'cocampus_lan_demo';
        $legacyCookie = $local ? 'best_crm_local_demo' : 'best_crm_lan_demo';
        // Continue existing preview sessions, which can still hold application and inquiry records.
        session_name(!isset($_COOKIE[$cookie]) && isset($_COOKIE[$legacyCookie]) ? $legacyCookie : $cookie);
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
        if (!session_start()) {
            throw new \RuntimeException('Unable to start demo session.');
        }
        $_SESSION['demo_role'] ??= 'admin';
        // Replace the original generic staff preview with the Admissions role.
        if ($_SESSION['demo_role'] === 'staff') {
            $_SESSION['demo_role'] = 'admissions';
        }
        $_SESSION['demo_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function isAdmin(): bool
    {
        if (StaffAuth::enabled()) { $user = StaffAuth::user(); return $user !== null && in_array('admin', $user['roles'], true); }
        return self::role() === 'admin';
    }

    public static function role(): ?string
    {
        if (StaffAuth::enabled()) { return StaffAuth::role(); }
        $role = $_SESSION['demo_role'] ?? null;
        return self::hasPreviewSession() && is_string($role) && isset(WorkspaceAccess::ROLES[$role]) ? $role : null;
    }

    public static function token(): string
    {
        if (StaffAuth::enabled()) { return StaffAuth::csrf(); }
        return self::hasPreviewSession() ? (string) ($_SESSION['demo_csrf'] ?? '') : '';
    }

    public static function switchRole(mixed $role, mixed $token): bool
    {
        if (StaffAuth::enabled()) { return StaffAuth::switchRole($role, $token); }
        if (!self::verifyToken($token)
            || !is_string($role) || !isset(WorkspaceAccess::ROLES[$role])) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['demo_role'] = $role;
        $_SESSION['demo_csrf'] = bin2hex(random_bytes(32));
        return true;
    }

    public static function verifyToken(mixed $token): bool
    {
        if (StaffAuth::enabled()) { return StaffAuth::verifyToken($token); }
        return self::hasPreviewSession() && is_string($token) && self::token() !== '' && hash_equals(self::token(), $token);
    }

    public static function hasPreviewSession(): bool
    {
        if (StaffAuth::enabled()) { return false; }
        return self::isLocalPreview() || LanPreview::allowed();
    }
}
