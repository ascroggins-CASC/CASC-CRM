<?php
declare(strict_types=1);

namespace App\Modules\ValidationLists;

use App\Modules\ApiConfig\ApiConnections;
require_once dirname(__DIR__) . '/ApiConfig/EthosResourceCatalog.php';
if (!class_exists(ApiConnections::class)) { require_once dirname(__DIR__) . '/ApiConfig/ApiConnections.php'; }
use App\Modules\Applications\ApplicationValidation;

/** Read-only discovery and bounded previews. All entry points require the list-management policy. */
final class ApiResourceExplorer
{
    /** Configured resources are selectable offline; this does not assert live API access. */
    public static function configuredResources(string $connection): array
    {
        $options = EthosReferenceData::OPTIONS;
        foreach (DemoValidationLists::all() as $list) {
            if ($list['source'] !== 'api' || ($list['connection'] ?? ApiConnections::DEFAULT) !== $connection) { continue; }
            $resource = EthosReferenceData::resourceFor($list);
            if ($resource !== null) { $options[$resource] = $list['name'] . ' (' . $resource . ')'; }
        }
        ksort($options);
        $resources = [];
        foreach ($options as $resource => $label) { $resources[] = ['name' => $resource, 'label' => $label]; }
        return $resources;
    }

    public static function catalog(bool $refresh = false, string $connection = ApiConnections::DEFAULT, string $search = ''): array
    {
        if (strlen($search) > 120) { throw new ApplicationValidation(['Search using up to 120 characters.']); }
        $key = ApiConnections::revision($connection);
        $cached = $_SESSION['api_resource_catalogs'][$connection] ?? null;
        if (!$refresh && ($cached['key'] ?? null) === $key && ($cached['expires'] ?? 0) > time()) { return self::filterCatalog($cached['result'], $search); }
        $response = ApiConnections::run('resources', '', $connection);
        if (!$response['success']) { throw new \RuntimeException($response['message']); }
        $resources = $response['resources'] ?? self::normalize($response['data'] ?? []);
        if ($resources === []) { throw new \RuntimeException('Ethos discovery returned no recognized resources. Check resource access in API configuration.'); }
        $result = ['resources' => $resources, 'message' => 'Available Ethos resources. The preview checks read access for your application.'];
        $_SESSION['api_resource_catalogs'][$connection] = ['key' => $key, 'expires' => time() + 900, 'result' => $result];
        return self::filterCatalog($result, $search);
    }

    /** Equivalent to a case-insensitive %term% search over the cached names; no database or remote query required. */
    private static function filterCatalog(array $result, string $search): array
    {
        $needle = trim(trim($search), '*%');
        $total = count($result['resources']);
        $result['resources'] = array_values(array_filter($result['resources'], static fn ($entry) => $needle === '' || stripos($entry['name'], $needle) !== false));
        $result['totalResources'] = $total;
        $result['matchedResources'] = count($result['resources']);
        return $result;
    }

    /** Normalize only names/versions from discovery, never pass application configuration through. */
    public static function normalize(array $data): array { return \App\Modules\ApiConfig\EthosResourceCatalog::normalize($data); }

    /** Read an already loaded sample without discovery or transport. Saved choice codes live in the list store. */
    public static function cachedPreview(string $resource, string $connection): ?array
    {
        $key = hash('sha256', ApiConnections::revision($connection) . '|' . $connection . '|reverse-preview-v3|' . $resource . '|');
        $cached = $_SESSION['api_resource_previews'][$key] ?? null;
        return ($cached['expires'] ?? 0) > time() && isset($cached['result']['fields'], $cached['result']['fieldValues']) ? $cached['result'] : null;
    }

    public static function preview(string $resource, string $version, string $connection = ApiConnections::DEFAULT, bool $refresh = false): array
    {
        $version = ''; // Always use the resource's default representation.
        if (!preg_match('/^[a-z][a-z0-9-]{0,119}$/D', $resource) || ($version !== '' && !preg_match('/^\d+(?:\.\d+){0,2}$/D', $version))) { throw new ApplicationValidation(['Choose a valid resource and version.']); }
        // A selected-resource preview must never start full catalog discovery.
        $cachedCatalog = $_SESSION['api_resource_catalogs'][$connection] ?? null;
        $catalogEntries = ($cachedCatalog['key'] ?? null) === ApiConnections::revision($connection) ? ($cachedCatalog['result']['resources'] ?? []) : [];
        $selected = null;
        foreach (array_merge($catalogEntries, self::configuredResources($connection)) as $entry) { if ($entry['name'] === $resource) { $selected = $entry; break; } }
        if ($selected === null || ($version !== '' && !in_array($version, $selected['versions'], true))) { throw new ApplicationValidation(['Choose a resource and version from the available list.']); }
        $cacheKey = hash('sha256', ApiConnections::revision($connection) . '|' . $connection . '|reverse-preview-v3|' . $resource . '|' . $version);
        $cached = $_SESSION['api_resource_previews'][$cacheKey] ?? null;
        if (!$refresh && ($cached['expires'] ?? 0) > time() && isset($cached['result']['fields'], $cached['result']['fieldValues'])) { return $cached['result']; }
        $response = ApiConnections::run('preview', $resource, $connection);
        if (!$response['success']) { throw new \RuntimeException($response['message']); }
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $result = self::table($data);
        $result['fields'] = ReferenceMapping::fields($data);
        $visiblePaths = array_map(static fn ($column) => '/' . str_replace(['~','/'], ['~0','~1'], (string) $column), $result['columns']);
        $extraPaths = array_diff($result['fields'], $visiblePaths);
        $result['fieldRows'] = [];
        foreach (array_slice($data, 0, 20) as $record) {
            if (!is_array($record)) { continue; }
            $row = [];
            foreach ($extraPaths as $path) {
                $row[$path] = mbSafeExcerpt(ReferenceMapping::value($record, $path) ?? '', 160);
            }
            $result['fieldRows'][] = $row;
        }
        $result['fieldValues'] = ReferenceMapping::distinctValues($data, $result['fields']);
        $result['order'] = in_array($response['order'] ?? '', ['startOn-desc', 'api-reversed', 'sample-reversed'], true) ? $response['order'] : '';
        $result += ['total' => ctype_digit($response['total'] ?? '') ? $response['total'] : '', 'mediaType' => substr($response['mediaType'] ?? '', 0, 180), 'importSupported' => $selected['importSupported'] ?? false];
        // Keep at most five small previews per private session, with a two-minute lifetime.
        $_SESSION['api_resource_previews'] = array_slice($_SESSION['api_resource_previews'] ?? [], -4, null, true);
        $_SESSION['api_resource_previews'][$cacheKey] = ['expires' => time() + 120, 'result' => $result];
        return $result;
    }

    public static function table(array $data): array
    {
        $rows = []; $columns = [];
        foreach (array_slice($data, 0, 20) as $record) {
            if (!is_array($record)) { continue; }
            $row = [];
            foreach (array_slice($record, 0, 25, true) as $key => $value) {
                if (preg_match('/password|secret|token|ssn|socialSecurity/i', (string) $key)) { continue; }
                $column = substr((string) $key, 0, 120);
                if (!isset($columns[$column]) && count($columns) >= 25) { continue; }
                $columns[$column] = true;
                $text = is_array($value) ? json_encode(self::safeValue($value), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE) : (is_bool($value) ? ($value ? 'true' : 'false') : (string) ($value ?? ''));
                $row[$column] = mbSafeExcerpt($text, 1500);
            }
            $rows[] = $row;
        }
        return ['columns' => array_keys($columns), 'rows' => $rows];
    }

    private static function safeValue(array $value, int $depth = 0): array
    {
        if ($depth > 12) { return ['…']; }
        $safe = [];
        foreach ($value as $key => $part) {
            if (preg_match('/password|secret|token|ssn|socialSecurity/i', (string) $key)) { continue; }
            $safe[$key] = is_array($part) ? self::safeValue($part, $depth + 1) : $part;
        }
        return $safe;
    }
}

/** No mbstring dependency; keep JSON valid when a cell is shortened. */
function mbSafeExcerpt(string $text, int $limit): string
{
    if (strlen($text) <= $limit) { return $text; }
    $part = substr($text, 0, $limit);
    while ($part !== '' && preg_match('//u', $part) !== 1) { $part = substr($part, 0, -1); }
    return $part . '…';
}
