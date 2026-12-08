<?php
declare(strict_types=1);

namespace App\Modules\ApiConfig;

use App\Core\SampleData;

require_once dirname(__DIR__, 2) . '/src/Core/SampleData.php';

final class EthosConfiguration
{
    public const DEFAULT_CONNECTION = 'ethos-default';
    public static function validateId(string $id): void
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $id)) { throw new \RuntimeException('Invalid API connection.'); }
    }
    private static function privateDirectory(): string
    {
        return dirname(SampleData::path()) . '/ethos-connections';
    }

    private static function path(string $connection = self::DEFAULT_CONNECTION, bool $write = false): string
    {
        self::validateId($connection);
        $path = self::privateDirectory() . '/' . $connection . '.json';
        if ($write || is_file($path)) { return $path; }
        return dirname(__DIR__, 2) . ($connection === self::DEFAULT_CONNECTION ? '/config/ethos.local.json' : '/config/api-connections/' . $connection . '.json');
    }
    public static function exists(string $connection): bool { return $connection === self::DEFAULT_CONNECTION || is_file(self::path($connection)); }
    public static function connections(): array
    {
        $ids = SampleData::includesExamples() || is_file(self::path()) ? [self::DEFAULT_CONNECTION] : [];
        $files = glob(dirname(__DIR__, 2) . '/config/api-connections/*.json') ?: [];
        $files = array_merge($files, glob(self::privateDirectory() . '/*.json') ?: []);
        foreach ($files as $path) { $id = basename($path, '.json'); if (preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $id) && $id !== self::DEFAULT_CONNECTION) { $ids[] = $id; } }
        $connections = [];
        foreach (array_slice(array_unique($ids), 0, 20) as $id) { $settings = self::display($id); $connections[$id] = ['id' => $id, 'name' => $settings['connection_name'], 'provider' => $settings['provider'], 'sis' => $settings['sis'], 'configured' => $settings['keyConfigured']]; }
        return $connections;
    }

    private static function settings(string $connection = self::DEFAULT_CONNECTION): array
    {
        if (!is_file(self::path($connection))) { return ['environment' => 'CoCampus TEST', 'region' => 'US', 'base_url' => 'https://integrate.elluciancloud.com', 'api_key' => '', 'versions' => ['academic-periods' => '16', 'academic-programs' => '15']]; }
        try { $data = json_decode((string) file_get_contents(self::path($connection)), true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \RuntimeException('The private API configuration contains invalid JSON. Correct it locally before continuing.'); }
        if (!is_array($data)) { throw new \RuntimeException('The private API configuration is invalid.'); }
        return $data;
    }

    public static function revision(string $connection = self::DEFAULT_CONNECTION): string { return is_file(self::path($connection)) ? hash_file('sha256', self::path($connection)) : 'new'; }

    public static function display(string $connection = self::DEFAULT_CONNECTION): array
    {
        $settings = self::settings($connection);
        $settings += ['connection_name' => 'Ellucian Ethos', 'provider' => 'ethos', 'sis' => 'colleague'];
        $settings['keyConfigured'] = is_string($settings['api_key'] ?? null) && $settings['api_key'] !== '';
        unset($settings['api_key']);
        return $settings;
    }

    public static function save(array $input, string $connection = self::DEFAULT_CONNECTION): void
    {
        if (!is_string($input['config_revision'] ?? null) || !hash_equals(self::revision($connection), $input['config_revision'])) { throw new \RuntimeException('Configuration changed in another tab. Reload before saving.', 409); }
        $old = self::settings($connection);
        $environment = trim(is_string($input['environment'] ?? null) ? $input['environment'] : '');
        $key = is_string($input['api_key'] ?? null) ? $input['api_key'] : '';
        if ($key === '') { $key = $old['api_key'] ?? ''; }
        if (strlen($environment) > 120 || !preg_match('/\bTEST\b/i', $environment) || preg_match('/\bPROD(?:UCTION)?\b/i', $environment)) { throw new \RuntimeException('Use a TEST environment label, such as CoCampus TEST.'); }
        if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{10,200}$/D', $key)) { throw new \RuntimeException('Enter a valid API key without Bearer or whitespace.'); }
        $name = trim(is_string($input['connection_name'] ?? null) ? $input['connection_name'] : ($old['connection_name'] ?? 'Ellucian Ethos'));
        $provider = $input['provider'] ?? $old['provider'] ?? 'ethos';
        $sis = $input['sis'] ?? $old['sis'] ?? 'colleague';
        if ($name === '' || strlen($name) > 120 || $provider !== 'ethos' || !in_array($sis, ['colleague', 'banner'], true)) { throw new \RuntimeException('Choose a name, supported connector, and SIS profile.'); }

        $versions = [];
        foreach (['academic-periods', 'academic-programs'] as $resource) {
            $version = $input[$resource] ?? $old['versions'][$resource] ?? ($resource === 'academic-periods' ? '16' : '15');
            if (!is_string($version) || !preg_match('/^\d+(?:\.\d+){0,2}$/D', $version) || strlen($version) > 20) { throw new \RuntimeException('Enter valid numeric resource versions.'); }
            $versions[$resource] = $version;
        }
        $settings = ['connection_name' => $name, 'provider' => $provider, 'sis' => $sis, 'environment' => $environment, 'region' => 'US', 'base_url' => 'https://integrate.elluciancloud.com', 'api_key' => $key, 'versions' => $versions];
        $path = self::path($connection, true);
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) { throw new \RuntimeException('Private configuration directory could not be created.'); }
        $lock = @fopen($directory . '/connections.lock', 'c');
        if ($lock === false) { throw new \RuntimeException('Private configuration could not be saved.'); }
        $temp = false;
        try {
            if (!flock($lock, LOCK_EX)) { throw new \RuntimeException('Private configuration could not be locked.'); }
            if (!hash_equals(self::revision($connection), $input['config_revision'])) {
                throw new \RuntimeException('Configuration changed in another tab. Reload before saving.', 409);
            }
            if ($connection !== self::DEFAULT_CONNECTION && !self::exists($connection) && count(self::connections()) >= 20) {
                throw new \RuntimeException('This workspace supports up to 20 API connections.');
            }
            $temp = @tempnam($directory, 'ethos-');
            if ($temp === false || dirname($temp) !== realpath($directory)
                || @file_put_contents($temp, json_encode($settings, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n") === false
                || !@rename($temp, $path)) { throw new \RuntimeException('Private configuration could not be saved.'); }
        } finally {
            if ($temp !== false && is_file($temp)) { unlink($temp); }
            fclose($lock);
        }
    }

    /** Run allowlisted operations against the fixed U.S. Ethos endpoint. */
    public static function run(string $action, string $resource = '', string $version = '', string $connection = self::DEFAULT_CONNECTION): array
    {
        if (!in_array($action, ['test', 'refresh', 'resources', 'preview', 'fetch'], true)) { throw new \RuntimeException('Choose a supported Ethos action.'); }
        if (in_array($action, ['preview', 'fetch'], true) && !preg_match('/^[a-z][a-z0-9-]{0,119}$/D', $resource)) { throw new \RuntimeException('Choose a valid resource.'); }
        self::validateId($connection);
        if (!self::exists($connection)) { throw new \RuntimeException('API connection not found.'); }
        require_once __DIR__ . '/EthosHttpClient.php';
        $settings = self::settings($connection);
        $label = $settings['environment'] ?? '';
        if (!is_string($label) || !preg_match('/\bTEST\b/i', $label) || preg_match('/\bPROD(?:UCTION)?\b/i', $label)) {
            throw new \RuntimeException('Configure a TEST connection before accessing Ethos.');
        }
        $key = is_string($settings['api_key'] ?? null) ? $settings['api_key'] : '';
        return $action === 'refresh' ? self::refreshSnapshot($connection, $key) : EthosHttpClient::run($action, $resource, $key);
    }

    private static function refreshSnapshot(string $connection, #[\SensitiveParameter] string $key): array
    {
        $resources = [];
        foreach (['academic-periods', 'academic-programs'] as $resource) {
            $result = EthosHttpClient::run('fetch', $resource, $key);
            if (!$result['success']) { return $result; }
            $resources[$resource] = $result['data'];
        }
        $directory = dirname(SampleData::path());
        $temp = @tempnam($directory, 'ethos-reference-');
        try {
            $data = ['format' => 1, 'connection' => $connection, 'fetchedAt' => gmdate('c'), 'resources' => $resources];
            $json = json_encode($data, JSON_THROW_ON_ERROR);
            if ($temp === false || dirname($temp) !== realpath($directory) || strlen($json) > 15000000
                || @file_put_contents($temp, $json) !== strlen($json)
                || !@rename($temp, $directory . '/ethos-reference.json')) {
                throw new \RuntimeException('The complete Ethos snapshot could not be saved. The previous snapshot was kept.');
            }
        } finally {
            if ($temp !== false && is_file($temp)) { unlink($temp); }
        }
        return ['success' => true, 'message' => 'Reference snapshot refreshed. Open Validation lists to load choices.'];
    }
}
