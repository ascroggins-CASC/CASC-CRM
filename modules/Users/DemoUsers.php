<?php
declare(strict_types=1);
namespace App\Modules\Users;

use App\Core\WorkspaceAccess;

/** Session-only staff configuration. Not an authentication or account-provisioning service. */
final class DemoUsers
{
    public static function seed(): void
    {
        if (isset($_SESSION['users_demo'])) {
            foreach ($_SESSION['users_demo'] as &$user) {
                if (!isset($user['roles'])) {
                    $user['roles'] = self::normalizeRoles([$user['role']]);
                    unset($user['role']);
                    $user['revision']++;
                }
            }
            unset($user);
            return;
        }
        if (!empty($_SESSION['sample_data_disabled'])) { $_SESSION['users_demo'] = []; return; }
        $rows = [
            ['Jamie', 'Reed', 'jreed', 'jamie.reed@example.com', 'admin', true],
            ['Taylor', 'Brooks', 'tbrooks', 'taylor.brooks@example.com', 'recruitment', true],
            ['Morgan', 'Lane', 'mlane', 'morgan.lane@example.com', 'scholarships', true],
            ['Alex', 'Rivera', 'arivera', 'alex.rivera@example.com', 'admissions', true],
            ['Sam', 'Carter', 'scarter', 'sam.carter@example.com', 'admissions', false],
        ];
        $_SESSION['users_demo'] = [];
        foreach ($rows as $index => [$first, $last, $username, $email, $role, $active]) {
            $id = 'user_' . ($index + 1);
            $_SESSION['users_demo'][$id] = ['id' => $id, 'first_name' => $first, 'last_name' => $last, 'username' => $username, 'email' => $email, 'roles' => [$role], 'active' => $active, 'revision' => 1];
        }
    }

    public static function all(): array { self::seed(); return $_SESSION['users_demo']; }
    public static function get(string $id): ?array { return self::all()[$id] ?? null; }

    public static function save(string $id, array $input, int $revision): string
    {
        self::seed();
        $existing = self::checkRevision($id, $revision);
        if ($id === '' && count(self::all()) >= 200) { throw new \RuntimeException('This demo supports up to 200 users.', 422); }
        $value = static function (string $key, int $limit) use ($input): string {
            if (!is_string($input[$key] ?? null) || trim($input[$key]) === '' || strlen($input[$key]) > $limit || preg_match('/[\x00-\x1F\x7F]/', $input[$key])) {
                throw new \RuntimeException('Enter valid user details within the field limits.', 422);
            }
            return trim($input[$key]);
        };
        $first = $value('first_name', 64); $last = $value('last_name', 64);
        $username = $value('username', 64); $email = $value('email', 254);
        $roles = self::normalizeRoles($input['roles'] ?? null);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D', $username)) { throw new \RuntimeException('Use a username of 3–64 letters, numbers, periods, underscores or hyphens.', 422); }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new \RuntimeException('Enter a valid email address.', 422); }
        foreach (self::all() as $otherId => $other) {
            if ($otherId !== $id && (strcasecmp($other['username'], $username) === 0 || strcasecmp($other['email'], $email) === 0)) {
                throw new \RuntimeException('That username or email is already assigned to a user, including inactive users.', 422);
            }
        }
        $active = $existing['active'] ?? true;
        self::protectAdministrator($id, $roles, $active);
        $id = $id ?: 'user_' . bin2hex(random_bytes(8));
        $_SESSION['users_demo'][$id] = ['id' => $id, 'first_name' => $first, 'last_name' => $last, 'username' => $username, 'email' => $email, 'roles' => $roles, 'active' => $active, 'revision' => ($existing['revision'] ?? 0) + 1];
        return $id;
    }

    public static function setActive(string $id, bool $active, int $revision): void
    {
        self::seed();
        $existing = self::checkRevision($id, $revision);
        if ($existing === null) { throw new \RuntimeException('User not found.', 404); }
        self::protectAdministrator($id, $existing['roles'], $active);
        $_SESSION['users_demo'][$id]['active'] = $active;
        $_SESSION['users_demo'][$id]['revision']++;
    }

    private static function checkRevision(string $id, int $revision): ?array
    {
        $existing = $id !== '' ? self::get($id) : null;
        if ($id !== '' && $existing === null) { throw new \RuntimeException('User not found.', 404); }
        if (($existing['revision'] ?? 0) !== $revision) { throw new \RuntimeException('This user changed in another tab. Reload before saving.', 409); }
        return $existing;
    }

    public static function normalizeRoles(mixed $roles): array
    {
        if (!is_array($roles) || !array_is_list($roles) || $roles === [] || count($roles) > count(WorkspaceAccess::ROLES)) { throw new \RuntimeException('Choose at least one valid staff role.', 422); }
        foreach ($roles as $role) { if (!is_string($role) || !isset(WorkspaceAccess::ROLES[$role])) { throw new \RuntimeException('Choose valid staff roles.', 422); } }
        if (in_array('admin', $roles, true)) { return ['admin']; }
        return array_values(array_filter(array_keys(WorkspaceAccess::ROLES), static fn (string $role): bool => in_array($role, $roles, true)
            && !(in_array($role, ['admissions', 'recruitment', 'scholarships','employment'], true) && in_array($role . '_admin', $roles, true))));
    }

    private static function protectAdministrator(string $id, array $roles, bool $active): void
    {
        $existing = self::get($id);
        if (!$existing || !in_array('admin', $existing['roles'], true) || !$existing['active'] || (in_array('admin', $roles, true) && $active)) { return; }
        foreach (self::all() as $otherId => $other) { if ($otherId !== $id && in_array('admin', $other['roles'], true) && $other['active']) { return; } }
        throw new \RuntimeException('Keep at least one active Administrator.', 422);
    }
}
