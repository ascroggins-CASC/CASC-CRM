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
    private static function path(string $connection = self::DEFAULT_CONNECTION): string
    {
        self::validateId($connection);
        return dirname(__DIR__, 2) . ($connection === self::DEFAULT_CONNECTION ? '/config/ethos.local.json' : '/config/api-connections/' . $connection . '.json');
    }
    public static function exists(string $connection): bool { return $connection === self::DEFAULT_CONNECTION || is_file(self::path($connection)); }
    public static function connections(): array
    {
        $ids = SampleData::includesExamples() || is_file(self::path()) ? [self::DEFAULT_CONNECTION] : [];
        foreach (glob(dirname(__DIR__, 2) . '/config/api-connections/*.json') ?: [] as $path) { $id = basename($path, '.json'); if (preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $id) && $id !== self::DEFAULT_CONNECTION) { $ids[] = $id; } }
        $connections = [];
        foreach (array_slice($ids, 0, 20) as $id) { $settings = self::display($id); $connections[$id] = ['id' => $id, 'name' => $settings['connection_name'], 'provider' => $settings['provider'], 'sis' => $settings['sis'], 'configured' => $settings['keyConfigured']]; }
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
        if ($connection !== self::DEFAULT_CONNECTION && !self::exists($connection) && count(self::connections()) >= 20) { throw new \RuntimeException('This local workspace supports up to 20 API connections.'); }
        $versions = [];
        foreach (['academic-periods', 'academic-programs'] as $resource) {
            $version = $input[$resource] ?? $old['versions'][$resource] ?? ($resource === 'academic-periods' ? '16' : '15');
            if (!is_string($version) || !preg_match('/^\d+(?:\.\d+){0,2}$/D', $version) || strlen($version) > 20) { throw new \RuntimeException('Enter valid numeric resource versions.'); }
            $versions[$resource] = $version;
        }
        $settings = ['connection_name' => $name, 'provider' => $provider, 'sis' => $sis, 'environment' => $environment, 'region' => 'US', 'base_url' => 'https://integrate.elluciancloud.com', 'api_key' => $key, 'versions' => $versions];
        $directory = dirname(self::path($connection));
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) { throw new \RuntimeException('Private configuration directory could not be created.'); }
        $temp = tempnam($directory, 'ethos-');
        if ($temp === false) { throw new \RuntimeException('Private configuration could not be saved.'); }
        try {
            if (file_put_contents($temp, json_encode($settings, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n", LOCK_EX) === false || !rename($temp, self::path($connection))) { throw new \RuntimeException('Private configuration could not be saved.'); }
        } finally { if (is_file($temp)) { unlink($temp); } }
    }

    /** Fixed local script and allowlisted actions; credentials never enter command arguments. */
    public static function run(string $action, string $resource = '', string $version = '', string $connection = self::DEFAULT_CONNECTION): array
    {
        if (!in_array($action, ['test', 'refresh', 'resources', 'preview', 'fetch'], true) || PHP_OS_FAMILY !== 'Windows' || !function_exists('proc_open')) { throw new \RuntimeException('The native PowerShell connection is unavailable on this host.'); }
        if (in_array($action, ['preview', 'fetch'], true) && !preg_match('/^[a-z][a-z0-9-]{0,119}$/D', $resource)) { throw new \RuntimeException('Choose a valid resource.'); }
        self::validateId($connection);
        if (!self::exists($connection)) { throw new \RuntimeException('API connection not found.'); }
        $root = dirname(__DIR__, 2);
        $command = ['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', $root . '/scripts/ethos-admin.ps1', '-Action', $action];
        if (in_array($action, ['preview', 'fetch'], true)) { $command = array_merge($command, ['-Resource', $resource]); }
        if ($connection !== self::DEFAULT_CONNECTION) { $command = array_merge($command, ['-ConnectionId', $connection]); }
        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root, null, ['bypass_shell' => true]);
        if (!is_resource($process)) { throw new \RuntimeException('PowerShell could not start.'); }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
        $institutionFetch = $action === 'fetch' && $resource === 'educational-institutions';
        $outputLimit = $institutionFetch ? 32000000 : 10000000;
        $output = ''; $deadline = microtime(true) + ($institutionFetch ? 900 : (in_array($action, ['refresh', 'fetch'], true) ? 300 : 100));
        do {
            $output .= stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]); // Never display raw process errors or traces.
            $status = proc_get_status($process);
            if (!$status['running']) { break; }
            if (microtime(true) > $deadline || strlen($output) > $outputLimit) {
                proc_terminate($process); fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
                throw new \RuntimeException('The API check timed out. Check connectivity and try again.');
            }
            usleep(50000);
        } while (true);
        $output .= stream_get_contents($pipes[1]);
        fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
        if (strlen($output) > $outputLimit) { throw new \RuntimeException('The complete API response exceeds the reference size limit. Nothing was imported.'); }
        $result = json_decode(trim($output), true);
        if (!is_array($result) || !is_bool($result['success'] ?? null) || !is_string($result['message'] ?? null)) { throw new \RuntimeException('The API check could not complete. Verify PowerShell and the private configuration on this host.'); }
        $key = self::settings($connection)['api_key'] ?? '';
        $result['message'] = substr($result['message'], 0, 2000);
        if (is_string($key) && $key !== '') { $result['message'] = str_replace($key, '[hidden]', $result['message']); }
        return $result;
    }
}
