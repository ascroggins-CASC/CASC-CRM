<?php
declare(strict_types=1);
namespace App\Core;
require_once __DIR__ . '/FormUsage.php';

/** Shared definitions/reference choices only. Never stores users, sessions or application answers. */
final class WorkspaceConfiguration
{
    private static ?int $revision = null;
    private static array $before = [];
    private static array $loadedConfiguration = [];
    private static ?string $fingerprint = null;
    private static bool $cleanupRegistered = false;
    /** Shared definitions are loaded from their durable store, never needed in the next session file. */
    private static function releaseDefinitions(): void
    {
        unset($_SESSION['validation_lists'], $_SESSION['application_demo']['schema'], $_SESSION['application_demo']['forms'], $_SESSION['application_demo']['listsIntegrated'], $_SESSION['recruitment_form'], $_SESSION['recruitment_forms'], $_SESSION['additional_forms']);
    }
    public static function path(): string
    {
        return getenv('CRM_WORKSPACE_CONFIG') ?: ((getenv('CRM_STAFF_STORE') ? dirname(getenv('CRM_STAFF_STORE')) : dirname(__DIR__, 2) . '/storage') . '/workspace-configuration.json');
    }
    public static function available(): bool { return is_file(self::path()); }
    private static function read(): array
    {
        try { $raw = (string) @file_get_contents(self::path()); $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \RuntimeException('Shared form and list configuration is unavailable.', 503); }
        if (!is_array($data) || ($data['format'] ?? null) !== 1 || !is_int($data['revision'] ?? null) || !is_array($data['configuration'] ?? null)) { throw new \RuntimeException('Shared form and list configuration is invalid.', 503); }
        self::validate($data['configuration']);
        $data['_fingerprint'] = hash('sha256', $raw);
        return $data;
    }
    private static function validate(array $config): void
    {
        if (array_key_exists('include_examples', $config) && !is_bool($config['include_examples'])) {
            throw new \RuntimeException('The workspace example setting is invalid.', 503);
        }
        if(isset($config['additional_forms'])) {
            if(!is_array($config['additional_forms']))throw new \RuntimeException('Module forms are invalid.',503);
            foreach($config['additional_forms'] as $module=>$forms) {
                if(!in_array($module,['scholarships','employment'],true)||!is_array($forms))throw new \RuntimeException('Module forms are invalid.',503);
                foreach($forms as $id=>$form) { if(!is_string($id)||!is_array($form)||!is_string($form['name']??null)||!is_array($form['fields']??null)||!is_int($form['revision']??null))throw new \RuntimeException('Module form definition is invalid.',503); }
            }
        }
        if (isset($config['form_usage'])) {
            if (!is_array($config['form_usage'])) { throw new \RuntimeException('Form usage protection is invalid.', 503); }
            foreach ($config['form_usage'] as $module => $forms) {
                if (!in_array($module, ['admissions', 'recruitment','scholarships','employment'], true) || !is_array($forms)) { throw new \RuntimeException('Form usage protection is invalid.', 503); }
                foreach ($forms as $used) { if ($used !== true) { throw new \RuntimeException('Form usage protection is invalid.', 503); } }
            }
        }
        foreach (['validation_lists','admissions_schema','admissions_forms','recruitment_schema','recruitment_forms','usage'] as $key) {
            if (!is_array($config[$key] ?? null)) { throw new \RuntimeException('Shared configuration is incomplete.', 503); }
        }
        $generalForms = array_filter([$config['admissions_schema'], $config['recruitment_schema']], static fn (array $schema): bool => $schema !== []);
        foreach (array_merge($generalForms, array_values($config['admissions_forms']), array_values($config['recruitment_forms'])) as $form) {
            if (!is_array($form) || !is_string($form['name'] ?? null) || !is_array($form['fields'] ?? null) || !is_int($form['revision'] ?? null)) { throw new \RuntimeException('Shared form definition is invalid.', 503); }
        }
        foreach ($config['validation_lists'] as $id => $list) { if (!is_array($list) || ($list['id'] ?? null) !== $id || !is_array($list['items'] ?? null) || !is_int($list['revision'] ?? null)) { throw new \RuntimeException('Shared validation list is invalid.', 503); } }
    }
    public static function capture(): array
    {
        FormUsage::backfill($_SESSION);
        $settings = isset($_SESSION['include_examples']) ? ['include_examples' => $_SESSION['include_examples']] : [];
        return $settings + ['validation_lists' => $_SESSION['validation_lists'] ?? [], 'admissions_schema' => $_SESSION['application_demo']['schema'] ?? [],
            'admissions_forms' => $_SESSION['application_demo']['forms'] ?? [], 'recruitment_schema' => $_SESSION['recruitment_form'] ?? [],
            'recruitment_forms' => $_SESSION['recruitment_forms'] ?? [], 'usage' => $_SESSION['validation_list_usage'] ?? [], 'form_usage' => $_SESSION['form_usage'] ?? [], 'additional_forms'=>$_SESSION['additional_forms'] ?? []];
    }
    private static function apply(array $config): void
    {
        unset($_SESSION['include_examples']);
        if (isset($config['include_examples'])) { $_SESSION['include_examples'] = $config['include_examples']; }
        $_SESSION['validation_lists'] = $config['validation_lists'];
        $_SESSION['additional_forms'] = $config['additional_forms'] ?? [];
        $_SESSION['application_demo']['schema'] = $config['admissions_schema'];
        $_SESSION['application_demo']['forms'] = $config['admissions_forms'];
        $_SESSION['application_demo']['listsIntegrated'] = true;
        $_SESSION['recruitment_form'] = $config['recruitment_schema'];
        $_SESSION['recruitment_forms'] = $config['recruitment_forms'];
        $_SESSION['validation_list_usage'] = $config['usage'];
        $_SESSION['form_usage'] = array_replace_recursive($_SESSION['form_usage'] ?? [], $config['form_usage'] ?? []);
    }
    public static function load(): void
    {
        if (!self::available()) { if (is_file(self::path() . '.enabled')) { throw new \RuntimeException('Shared configuration is missing; no defaults were substituted.', 503); } return; }
        // Free the previous request's cached lists before decoding large school directories.
        // Authentication, operational records, snapshots and usage ledgers remain in the session.
        self::$before = [];
        self::$loadedConfiguration = [];
        self::releaseDefinitions();
        $data = self::read();
        self::apply($data['configuration']);
        self::$revision = $data['revision'];
        self::$fingerprint = $data['_fingerprint'];
        self::$loadedConfiguration = $data['configuration'];
        self::$before = $_SESSION;
        if (!self::$cleanupRegistered) {
            self::$cleanupRegistered = true;
            register_shutdown_function(static function (): void {
                if (session_status() === PHP_SESSION_ACTIVE) { self::releaseDefinitions(); }
            });
        }
    }
    public static function initialize(?array $config = null): void
    {
        if (PHP_SAPI !== 'cli' && !(class_exists(SetupAccess::class, false) && SetupAccess::authorized())) {
            throw new \RuntimeException('Workspace initialization requires installer authorization.', 403);
        }
        require_once __DIR__ . '/FormFieldGroups.php';
        $config ??= ['include_examples' => false, 'validation_lists' => FormFieldGroups::starterLists()] + array_fill_keys([
            'admissions_schema', 'admissions_forms',
            'recruitment_schema', 'recruitment_forms', 'usage', 'form_usage', 'additional_forms',
        ], []);
        self::validate($config);
        $lock = @fopen(self::path() . '.lock', 'c');
        if ($lock === false) { throw new \RuntimeException('Shared configuration is unavailable.', 503); }
        try {
            if (!flock($lock, LOCK_EX)) { throw new \RuntimeException('Shared configuration is busy.', 503); }
            if (self::available() || is_file(self::path() . '.enabled')) { throw new \RuntimeException('Shared configuration already exists or needs recovery; nothing was replaced.', 409); }
            self::write(['format' => 1, 'revision' => 1, 'configuration' => $config]);
            if (file_put_contents(self::path() . '.enabled', "Shared form/list configuration is required.\n", LOCK_EX) === false) { throw new \RuntimeException('Shared configuration marker could not be saved.', 503); }
        } finally { fclose($lock); }
    }
    public static function closeSession(): bool
    {
        if (self::$revision !== null) { self::releaseDefinitions(); }
        return session_write_close();
    }

    public static function commit(): void
    {
        if (self::$revision === null) { return; }
        $lock = @fopen(self::path() . '.lock', 'c');
        if ($lock === false) { $_SESSION = self::$before; throw new \RuntimeException('Shared configuration is unavailable.', 503); }
        try {
            if (!flock($lock, LOCK_EX)) { throw new \RuntimeException('Shared configuration is busy.', 503); }
            // A streaming fingerprint detects every concurrent replacement without decoding
            // a second 49,000-school directory while the first copy is still in use.
            $currentFingerprint = @hash_file('sha256', self::path());
            if ($currentFingerprint === false) { throw new \RuntimeException('Shared configuration is unavailable.', 503); }
            if (!hash_equals(self::$fingerprint ?? '', $currentFingerprint)) { throw new \RuntimeException('A shared form or validation list changed in another session. Reload before saving.', 409); }
            $config = self::capture(); self::validate($config);
            if ($config !== self::$loadedConfiguration) {
                self::$fingerprint = self::write(['format' => 1, 'revision' => self::$revision + 1, 'configuration' => $config]);
                self::$revision++;
                self::$loadedConfiguration = $config;
            }
            self::$before = $_SESSION;
        } catch (\Throwable $error) { $_SESSION = self::$before; throw $error; }
        finally { fclose($lock); }
    }
    private static function write(array $data): string
    {
        $temporary = tempnam(dirname(self::path()), 'workspace-config-');
        if ($temporary === false) { throw new \RuntimeException('Shared configuration could not be saved.', 503); }
        try {
            $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
            $fingerprint = hash('sha256', $encoded);
            if (file_put_contents($temporary, $encoded) === false || !rename($temporary, self::path())) { throw new \RuntimeException('Shared configuration could not be saved.', 503); }
            return $fingerprint;
        } finally { if (is_file($temporary)) { unlink($temporary); } }
    }
}
