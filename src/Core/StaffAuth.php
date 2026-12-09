<?php
declare(strict_types=1);
namespace App\Core;
require_once dirname(__DIR__, 2) . '/modules/Users/StaffUsers.php';
require_once __DIR__ . '/LanPreview.php';
require_once __DIR__ . '/HttpsFpm.php';
require_once __DIR__ . '/SessionPolicy.php';
use App\Modules\Users\StaffUsers;

final class StaffAuth
{
    public static function enabled(): bool { return StaffUsers::enabled(); }
    public static function start(): bool
    {
        if (!self::isFpmRequest() && !DemoAccess::isLocalPreview() && !LanPreview::networkAllowed()) { return false; }
        if (session_status() === PHP_SESSION_ACTIVE) { return true; }
        $directory = dirname(StaffUsers::path()) . '/staff-sessions-' . substr(hash('sha256', StaffUsers::path()), 0, 12);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) { throw new \RuntimeException('Sign-in sessions are unavailable.', 503); }
        session_save_path($directory);
        // Staff sessions created before the rename can contain in-progress records.
        $cookie = 'cocampus_staff';
        $legacyCookie = 'best_crm_staff';
        session_name(!isset($_COOKIE[$cookie]) && isset($_COOKIE[$legacyCookie]) ? $legacyCookie : $cookie);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) (SessionPolicy::MAX_MINUTES * 60));
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
        if (!session_start()) { throw new \RuntimeException('Sign-in session could not start.', 503); }
        $_SESSION['staff_csrf'] ??= bin2hex(random_bytes(32));
        return true;
    }
    public static function isFpmRequest(): bool
    {
        return HttpsFpm::isRequest();
    }
    public static function user(bool $touch = true): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !is_array($_SESSION['staff_auth'] ?? null)) { return null; }
        $session = $_SESSION['staff_auth'];
        $user = is_string($session['id'] ?? null) ? StaffUsers::get($session['id']) : null;
        if (!$user || !$user['active'] || $user['auth_version'] !== ($session['version'] ?? null)
            || !is_int($session['started'] ?? null) || !is_int($session['seen'] ?? null)
            || self::window($session)['remaining'] <= 0) {
            self::logout(); return null;
        }
        if ($touch) { $_SESSION['staff_auth']['seen'] = time(); }
        return $user;
    }
    private static function window(array $session): array
    {
        $policy = $session['policy'] ?? SessionPolicy::DEFAULTS;
        $idle = $session['seen'] + $policy['staff_idle'] * 60;
        $maximum = $session['started'] + $policy['staff_maximum'] * 60;
        return ['remaining' => max(0, min($idle, $maximum) - time()),
            'warning' => $policy['warning'] * 60, 'extendable' => $idle < $maximum];
    }

    public static function sessionStatus(bool $touch = false): ?array
    {
        return self::user($touch) === null ? null : self::window($_SESSION['staff_auth']);
    }

    public static function csrf(): string { return session_status() === PHP_SESSION_ACTIVE ? ($_SESSION['staff_csrf'] ?? '') : ''; }
    public static function verifyToken(mixed $token): bool { return is_string($token) && self::csrf() !== '' && hash_equals(self::csrf(), $token); }
    public static function login(string $username, string $password): bool
    {
        $user = StaffUsers::authenticate($username, $password, $_SERVER['REMOTE_ADDR'] ?? '');
        if (!$user) { return false; }
        $policy = SessionPolicy::current()['values'];
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['staff_auth'] = ['id' => $user['id'], 'version' => $user['auth_version'], 'started' => time(), 'seen' => time(), 'policy' => $policy];
        $_SESSION['staff_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['staff_role'] = $user['roles'][0];
        return true;
    }
    public static function role(): ?string
    {
        $user = self::user();
        if (!$user) { return null; }
        $role = $_SESSION['staff_role'] ?? null;
        $allowed = self::roles($user);
        if (!is_string($role) || !in_array($role, $allowed, true)) { $role = $user['roles'][0]; $_SESSION['staff_role'] = $role; }
        return $role;
    }
    public static function roles(?array $user = null): array
    {
        $user ??= self::user();
        if (!$user) { return []; }
        return in_array('admin', $user['roles'], true) ? array_keys(WorkspaceAccess::ROLES) : $user['roles'];
    }
    public static function switchRole(mixed $role, mixed $token): bool
    {
        if (!self::verifyToken($token) || !is_string($role) || !in_array($role, self::roles(), true)) { return false; }
        $_SESSION['staff_role'] = $role;
        session_regenerate_id(true);
        $_SESSION['staff_csrf'] = bin2hex(random_bytes(32));
        return true;
    }
    public static function requireUser(): void
    {
        if (self::user()) { return; }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { http_response_code(401); exit('Sign in before continuing.'); }
        header('Location: ./login.php', true, 303); exit;
    }
    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); $_SESSION['staff_csrf'] = bin2hex(random_bytes(32)); }
    }
    public static function changedPassword(array $user): void
    {
        $policy = $_SESSION['staff_auth']['policy'] ?? SessionPolicy::DEFAULTS;
        session_regenerate_id(true);
        $_SESSION['staff_auth'] = ['id' => $user['id'], 'version' => $user['auth_version'], 'started' => time(), 'seen' => time(), 'policy' => $policy];
        $_SESSION['staff_csrf'] = bin2hex(random_bytes(32));
    }
}
