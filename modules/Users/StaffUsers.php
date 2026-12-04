<?php
declare(strict_types=1);
namespace App\Modules\Users;
require_once dirname(__DIR__, 2) . '/src/Core/WorkspaceAccess.php';
require_once __DIR__ . '/DemoUsers.php';

/** Durable local staff accounts. No demo session is allowed to provision these accounts. */
final class StaffUsers
{
    public static function path(): string { return getenv('CRM_STAFF_STORE') ?: dirname(__DIR__, 2) . '/storage/staff-users.json'; }
    public static function enabled(): bool { return is_file(self::path()) || is_file(self::path() . '.enabled'); }
    private static function validatePassword(string $password): void
    {
        if (strlen($password) > 128 || preg_match('/\A.{12,}\z/usD', $password) !== 1 || str_contains($password, "\0")) { throw new \RuntimeException('Use at least 12 characters and no more than 128 bytes for the password.', 422); }
    }
    private static function hash(#[\SensitiveParameter] string $password): string
    {
        self::validatePassword($password);
        return password_hash($password, PASSWORD_ARGON2ID);
    }
    private static function read(): array
    {
        try { $data = json_decode((string) @file_get_contents(self::path()), true, 24, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \RuntimeException('Staff account storage is unavailable. Sign-in remains required.', 503); }
        if (!is_array($data) || ($data['format'] ?? null) !== 1 || !is_array($data['users'] ?? null) || !is_array($data['attempts'] ?? null) || !is_string($data['dummy_hash'] ?? null)) { throw new \RuntimeException('Staff account storage is invalid. Sign-in remains required.', 503); }
        foreach ($data['users'] as $id => $user) {
            if (!is_array($user) || ($user['id'] ?? null) !== $id || !is_string($user['password_hash'] ?? null) || !is_int($user['auth_version'] ?? null)
                || !is_int($user['revision'] ?? null) || !is_bool($user['active'] ?? null) || !is_array($user['roles'] ?? null)) { throw new \RuntimeException('Staff account storage is invalid.', 503); }
            foreach (['first_name', 'last_name', 'username', 'email'] as $field) { if (!is_string($user[$field] ?? null)) { throw new \RuntimeException('Staff account storage is invalid.', 503); } }
            try { if (DemoUsers::normalizeRoles($user['roles']) !== $user['roles']) { throw new \RuntimeException(); } }
            catch (\RuntimeException) { throw new \RuntimeException('Staff account storage is invalid.', 503); }
        }
        return $data;
    }
    private static function transaction(callable $callback): mixed
    {
        $lock = @fopen(self::path() . '.lock', 'c');
        if ($lock === false) { throw new \RuntimeException('Staff account storage is unavailable.', 503); }
        $temporary = null;
        try {
            if (!flock($lock, LOCK_EX)) { throw new \RuntimeException('Staff account storage is busy.', 503); }
            $data = self::enabled() ? self::read() : ['format' => 1, 'users' => [], 'attempts' => [], 'dummy_hash' => self::hash(bin2hex(random_bytes(24)))];
            $result = $callback($data);
            $temporary = tempnam(dirname(self::path()), 'staff-account-');
            if ($temporary === false || file_put_contents($temporary, json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n") === false
                || !rename($temporary, self::path())) { throw new \RuntimeException('Staff account changes could not be saved.', 503); }
            // Keep authentication enabled if the account file is subsequently missing/corrupt.
            if (!is_file(self::path() . '.enabled') && file_put_contents(self::path() . '.enabled', "Named staff sign-in is required.\n", LOCK_EX) === false) { throw new \RuntimeException('Authentication marker could not be saved.', 503); }
            return $result;
        } finally { if ($temporary !== null && is_file($temporary)) { unlink($temporary); } fclose($lock); }
    }
    private static function publicUser(array $user): array { unset($user['password_hash']); return $user; }
    public static function all(): array { return array_map(self::publicUser(...), self::read()['users']); }
    public static function get(string $id): ?array { return self::all()[$id] ?? null; }
    public static function validateBootstrap(array $input, #[\SensitiveParameter] string $password): void
    {
        self::details($input);
        self::validatePassword($password);
    }
    public static function bootstrap(array $input, #[\SensitiveParameter] string $password): void
    {
        if (PHP_SAPI !== 'cli' && !(class_exists(\App\Core\SetupAccess::class, false) && \App\Core\SetupAccess::authorized())) {
            throw new \RuntimeException('Staff initialization requires installer authorization.', 403);
        }
        self::transaction(static function (array &$data) use ($input, $password): void {
            if ($data['users'] !== []) { throw new \RuntimeException('Staff sign-in is already initialized.', 409); }
            self::saveInto($data, '', array_replace($input, ['roles' => ['admin']]), 0, $password);
        });
    }
    public static function save(string $id, array $input, int $revision): string
    {
        $password = $input['password'] ?? '';
        if (!is_string($password) || !is_string($input['password_confirm'] ?? '')) { throw new \RuntimeException('Enter valid password fields.', 422); }
        if ($password !== ($input['password_confirm'] ?? '')) { throw new \RuntimeException('The passwords do not match.', 422); }
        return self::transaction(static fn (array &$data): string => self::saveInto($data, $id, $input, $revision, $password));
    }
    private static function saveInto(array &$data, string $id, array $input, int $revision, string $password): string
    {
        $existing = $id !== '' ? ($data['users'][$id] ?? null) : null;
        if ($id !== '' && !$existing) { throw new \RuntimeException('User not found.', 404); }
        if (($existing['revision'] ?? 0) !== $revision) { throw new \RuntimeException('This user changed in another tab. Reload before saving.', 409); }
        $fields = self::details($input);
        $roles = DemoUsers::normalizeRoles($input['roles'] ?? null);
        foreach ($data['users'] as $otherId => $other) {
            if ($otherId !== $id && (strcasecmp($fields['username'], $other['username']) === 0 || strcasecmp($fields['email'], $other['email']) === 0)) { throw new \RuntimeException('That username or email is already assigned, including inactive users.', 422); }
        }
        if (!$existing && count($data['users']) >= 200) { throw new \RuntimeException('This local account store supports up to 200 users.', 422); }
        self::protectAdmin($data, $id, $roles, $existing['active'] ?? true);
        $hash = $password !== '' ? self::hash($password) : ($existing['password_hash'] ?? null);
        if ($hash === null) { throw new \RuntimeException('Set an initial password for this user.', 422); }
        $id = $id ?: 'staff_' . bin2hex(random_bytes(8));
        $securityChange = $existing && ($password !== '' || $roles !== $existing['roles']);
        $data['users'][$id] = ['id' => $id] + $fields + ['roles' => $roles, 'active' => $existing['active'] ?? true, 'revision' => ($existing['revision'] ?? 0) + 1,
            'auth_version' => ($existing['auth_version'] ?? 1) + ($securityChange ? 1 : 0), 'password_hash' => $hash];
        return $id;
    }
    private static function details(array $input): array
    {
        $fields = [];
        foreach (['first_name' => 64, 'last_name' => 64, 'username' => 64, 'email' => 254] as $key => $limit) {
            if (!is_string($input[$key] ?? null) || trim($input[$key]) === '' || strlen($input[$key]) > $limit || preg_match('/[\x00-\x1F\x7F]/', $input[$key])) { throw new \RuntimeException('Enter valid staff details within the field limits.', 422); }
            $fields[$key] = trim($input[$key]);
        }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D', $fields['username']) || !filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) { throw new \RuntimeException('Enter a valid username and email address.', 422); }
        return $fields;
    }
    private static function protectAdmin(array $data, string $id, array $roles, bool $active): void
    {
        $existing = $data['users'][$id] ?? null;
        if (!$existing || !in_array('admin', $existing['roles'], true) || !$existing['active'] || ($active && in_array('admin', $roles, true))) { return; }
        foreach ($data['users'] as $otherId => $other) { if ($otherId !== $id && $other['active'] && in_array('admin', $other['roles'], true)) { return; } }
        throw new \RuntimeException('Keep at least one active Administrator.', 422);
    }
    public static function setActive(string $id, bool $active, int $revision): void
    {
        self::transaction(static function (array &$data) use ($id, $active, $revision): void {
            $user = $data['users'][$id] ?? null;
            if (!$user) { throw new \RuntimeException('User not found.', 404); }
            if ($user['revision'] !== $revision) { throw new \RuntimeException('This user changed in another tab. Reload before saving.', 409); }
            self::protectAdmin($data, $id, $user['roles'], $active);
            $data['users'][$id]['active'] = $active;
            $data['users'][$id]['revision']++;
            $data['users'][$id]['auth_version']++;
        });
    }
    public static function authenticate(string $username, string $password, string $address): ?array
    {
        return self::transaction(static function (array &$data) use ($username, $password, $address): ?array {
            $now = time();
            $data['attempts'] = array_filter($data['attempts'], static fn (array $entry): bool => $entry['until'] > $now);
            $pair = hash('sha256', $address . '|' . strtolower(trim($username)));
            $peer = hash('sha256', $address);
            if (($data['attempts'][$pair]['count'] ?? 0) >= 5 || ($data['attempts'][$peer]['count'] ?? 0) >= 30) { return null; }
            $found = null;
            foreach ($data['users'] as $user) { if (strcasecmp($user['username'], trim($username)) === 0) { $found = $user; break; } }
            $valid = strlen($password) <= 128 && password_verify($password, $found['password_hash'] ?? $data['dummy_hash']);
            if (!$found || !$found['active'] || !$valid) {
                if (count($data['attempts']) >= 2000) { array_shift($data['attempts']); }
                foreach ([$pair, $peer] as $key) { $data['attempts'][$key] = ['count' => ($data['attempts'][$key]['count'] ?? 0) + 1, 'until' => $data['attempts'][$key]['until'] ?? ($now + 900)]; }
                return null;
            }
            unset($data['attempts'][$pair]);
            return self::publicUser($found);
        });
    }
    public static function changePassword(string $id, int $authVersion, string $current, string $password, string $confirmation): array
    {
        if ($password !== $confirmation) { throw new \RuntimeException('The new passwords do not match.', 422); }
        return self::transaction(static function (array &$data) use ($id, $authVersion, $current, $password): array {
            $user = $data['users'][$id] ?? null;
            if (!$user || !$user['active'] || $user['auth_version'] !== $authVersion || !password_verify($current, $user['password_hash'])) { throw new \RuntimeException('The current password could not be verified.', 422); }
            $data['users'][$id]['password_hash'] = self::hash($password);
            $data['users'][$id]['auth_version']++;
            $data['users'][$id]['revision']++;
            return self::publicUser($data['users'][$id]);
        });
    }
}
