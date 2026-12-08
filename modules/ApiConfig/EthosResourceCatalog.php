<?php
declare(strict_types=1);
namespace App\Modules\ApiConfig;

final class EthosResourceCatalog
{
    public static function normalize(array $data): array
    {
        $found = [];
        $walk = static function (mixed $node, bool $resourceContext = false, int $depth = 0) use (&$walk, &$found): void {
            if (!is_array($node) || $depth > 20) { return; }
            $name = $node['resourceName'] ?? $node['name'] ?? null;
            if (is_string($name) && preg_match('/^[a-z][a-z0-9-]{0,119}$/D', $name)
                && ($resourceContext || isset($node['resourceName']) || isset($node['versions']) || isset($node['representations']))) {
                $versions = [];
                $scan = static function (mixed $value, int $level = 0) use (&$scan, &$versions): void {
                    if ($level > 8) { return; }
                    if (is_array($value)) { foreach ($value as $part) { $scan($part, $level + 1); } }
                    elseif (is_string($value) && preg_match('/^(?:v)?(\d+(?:\.\d+){0,2})$/D', $value, $m)) { $versions[$m[1]] = true; }
                    elseif (is_string($value) && preg_match('/\.v(\d+(?:\.\d+){0,2})\+json$/D', $value, $m)) { $versions[$m[1]] = true; }
                };
                $scan($node['versions'] ?? $node['representations'] ?? []);
                $found[$name] ??= [];
                $found[$name] += $versions;
            }
            foreach ($node as $key => $child) {
                if (is_array($child)) { $walk($child, (array_is_list($node) && $resourceContext) || in_array($key, ['resources', 'resourceSubscriptions', 'ownerOverrides'], true), $depth + 1); }
            }
        };
        if (array_is_list($data)) {
            foreach ($data as $entry) {
                $walk($entry, is_array($entry) && array_keys($entry) === ['name']);
            }
        } else {
            $walk($data);
        }
        ksort($found); $result = [];
        foreach ($found as $name => $versions) {
            $versions = array_map('strval', array_keys($versions)); usort($versions, static fn ($a, $b) => version_compare($b, $a));
            $result[] = ['name' => $name, 'versions' => $versions, 'importSupported' => in_array($name, ['academic-periods', 'academic-programs'], true)];
        }
        return $result;
    }
}
