<?php
declare(strict_types=1);
namespace App\Modules\ValidationLists;

/** Explicit APPN reference specification verified against the supplied Colleague API catalog. */
final class AdmissionsReferenceSetup
{
    public const LISTS = [
        'academic-periods' => ['Terms', 'The term when the student plans to begin classes.'],
        'academic-programs' => ['Academic Programs', 'The academic program the student would like to pursue.'],
        'sites' => ['Locations', 'The campus or instructional site for the application.'],
        'admission-populations' => ['Admission Populations', 'The admission population associated with the application (APPN Admit Stat).'],
        'residency-types' => ['Residency Types', 'The residency classification for the application.'],
        'admission-application-influences' => ['Application Influences', 'What influenced the student to apply.'],
    ];

    public static function configure(string $connection): array
    {
        $before = $_SESSION;
        try {
            $configured = [];
            foreach (self::LISTS as $resource => [$name, $description]) {
                $matches = array_values(array_filter(DemoValidationLists::all(), static fn(array $list): bool => $list['source'] === 'api'
                    && ($list['connection'] ?? 'ethos-default') === $connection && EthosReferenceData::resourceFor($list) === $resource));
                if (count($matches) > 1) { throw new \RuntimeException('More than one list uses ' . $resource . '. Choose which list to use before running setup.', 409); }
                $existing = $matches[0] ?? null;
                if ($existing && $existing['resource'] === $resource && isset($existing['mapping'], $existing['connection'])) {
                    $configured[$resource] = $existing['id']; continue;
                }
                $input = ['name' => $existing['name'] ?? $name, 'description' => $existing['description'] ?? $description,
                    'source' => 'api', 'connection' => $connection, 'resource' => $resource,
                    'mapping' => $existing['mapping'] ?? ReferenceMapping::defaults(), 'items' => $existing['items'] ?? []];
                $saved = DemoValidationLists::save($existing['id'] ?? '', $input, $existing['revision'] ?? 0);
                $configured[$resource] = $saved['id'];
            }
            return $configured;
        } catch (\Throwable $error) { $_SESSION = $before; throw $error; }
    }
}
