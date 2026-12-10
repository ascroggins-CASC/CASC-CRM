<?php
declare(strict_types=1);

namespace App\Modules\ValidationLists;
require_once __DIR__ . '/ReferenceMapping.php';
require_once dirname(__DIR__, 2) . '/src/Core/SampleData.php';

/** Private snapshot and choice mapping for reference data. */
final class EthosReferenceData
{
    public const INSTITUTION_LIMIT = 50000;
    public const RESOURCES = ['terms' => 'academic-periods', 'academic_programs' => 'academic-programs'];
    public const OPTIONS = ['academic-periods' => 'Academic periods (Terms)', 'academic-programs' => 'Academic programs'];

    public static function resourceFor(array $list): ?string
    {
        $resource = $list['resource'] ?? '';
        if (isset(self::OPTIONS[$resource])) { return $resource; }
        if (isset($list['mapping']) && preg_match('/^[a-z][a-z0-9-]{0,119}$/D', $resource)) { return $resource; }
        return $resource === '' || str_contains($resource, ' ') ? (self::RESOURCES[$list['id'] ?? ''] ?? null) : null;
    }

    public static function read(): array
    {
        $path = dirname(\App\Core\SampleData::path()) . '/ethos-reference.json';
        if (!is_file($path) || filesize($path) > 15000000) {
            throw new \RuntimeException('Fetch the Colleague reference data with php scripts/ethos.php refresh first.');
        }
        try { $snapshot = json_decode((string) file_get_contents($path), true, 24, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \RuntimeException('The reference snapshot is unreadable. Run the export again.'); }
        if (($snapshot['format'] ?? null) !== 1 || !is_string($snapshot['fetchedAt'] ?? null)
            || !is_array($snapshot['resources'] ?? null)) { throw new \RuntimeException('Invalid reference snapshot. Run the export again.'); }
        return $snapshot;
    }

    public static function items(string $resource, array $records, ?array $mapping = null, bool $allowTermDates = false): array
    {
        $limit = $resource === 'educational-institutions' ? self::INSTITUTION_LIMIT : 10000;
        if ((!in_array($resource, self::RESOURCES, true) && $mapping === null) || !array_is_list($records) || count($records) > $limit) {
            throw new \RuntimeException('Invalid reference resource.');
        }
        $mapping = ReferenceMapping::normalize($mapping ?? ReferenceMapping::defaults(), $allowTermDates && $resource === 'academic-periods');
        $items = []; $ids = []; $codes = [];
        foreach ($records as $record) {
            if (!is_array($record)) { throw new \RuntimeException('The resource contains a row that cannot be mapped.'); }
            $id = $record['id'] ?? null; $code = ReferenceMapping::value($record, $mapping['code']); $label = ReferenceMapping::value($record, $mapping['label']);
            if (!is_string($id) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $id)
                || !is_string($code) || strlen($code) > 160 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_. -]*$/D', $code) || trim($code) !== $code
                || !is_string($label) || trim($label) === '' || strlen($label) > 160 || isset($ids[strtolower($id)]) || isset($codes[strtolower($code)])) {
                throw new \RuntimeException('The mapping produced missing, invalid, or duplicate codes, labels, or source IDs. Nothing was imported.');
            }
            $ids[strtolower($id)] = true; $codes[strtolower($code)] = true;
            $item = ['code' => $code, 'label' => trim($label), 'description' => '', 'active' => true, 'ethosId' => $id,
                'sourceDescription' => ReferenceMapping::value($record, $mapping['description']) ?? '', 'eligible' => true];
            if ($resource === 'academic-periods') {
                $item['startOn'] = self::date($record['startOn'] ?? null);
                $item['endOn'] = self::date($record['endOn'] ?? null);
                $item['category'] = $record['category']['type'] ?? '';
                if ($item['endOn'] < $item['startOn']) { throw new \RuntimeException('A term has inconsistent dates. Nothing was imported.'); }
                $item['eligible'] = in_array($item['category'], ['term', 'subterm'], true) && $item['endOn'] >= gmdate('Y-m-d')
                    && (!isset($mapping['termStartFrom']) || $item['startOn'] >= $mapping['termStartFrom'])
                    && (!isset($mapping['termStartThrough']) || $item['startOn'] <= $mapping['termStartThrough']);
            } elseif ($resource === 'academic-programs') {
                if (!in_array($record['status'] ?? null, ['active', 'inactive'], true)) { throw new \RuntimeException('A program has no recognized status. Nothing was imported.'); }
                $item['sourceStatus'] = $record['status'];
                $item['eligible'] = $record['status'] === 'active';
            } elseif ($resource === 'educational-institutions') {
                if (!in_array($record['type'] ?? null, ['secondarySchool', 'postSecondarySchool'], true)) { throw new \RuntimeException('An institution has no recognized school type. Nothing was imported.'); }
                $item['sourceType'] = $record['type'];
                $item['eligible'] = ($record['homeInstitution'] ?? '') !== 'home';
            }
            if ($mapping['active'] !== '') { $item['eligible'] = $item['eligible'] && ReferenceMapping::matchesAvailability($record, $mapping['active'], $mapping['activeValue']); }
            $items[] = $item;
        }
        return $items;
    }

    private static function date(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})(?:T|$)/D', $value, $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) { throw new \RuntimeException('A term is missing valid dates. Nothing was imported.'); }
        return substr($value, 0, 10);
    }
}
