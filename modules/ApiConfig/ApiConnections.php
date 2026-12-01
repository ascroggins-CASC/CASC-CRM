<?php
declare(strict_types=1);

namespace App\Modules\ApiConfig;

require_once __DIR__ . '/EthosConfiguration.php';
require_once __DIR__ . '/EthosResourceCatalog.php';

interface ApiConnector
{
    public function revision(): string;
    public function run(string $action, string $resource = ''): array;
}

final class EthosConnector implements ApiConnector
{
    public function __construct(private string $id) {}
    public function revision(): string { return EthosConfiguration::revision($this->id); }
    public function run(string $action, string $resource = ''): array
    {
        $result = EthosConfiguration::run($action, $resource, '', $this->id);
        if ($action === 'resources' && $result['success']) { $result['resources'] = EthosResourceCatalog::normalize($result['data'] ?? []); unset($result['data']); }
        return $result;
    }
}

/** Small connector registry. New providers register here; shared list/UI code does not implement authentication. */
final class ApiConnections
{
    public const DEFAULT = 'ethos-default';
    public static function all(): array { return EthosConfiguration::connections(); }
    public static function get(string $id): array
    {
        EthosConfiguration::validateId($id);
        if (!EthosConfiguration::exists($id)) { throw new \RuntimeException('API connection not found.', 404); }
        $settings = EthosConfiguration::display($id);
        return ['id' => $id, 'name' => $settings['connection_name'], 'provider' => $settings['provider'], 'sis' => $settings['sis'], 'configured' => $settings['keyConfigured']];
    }
    private static function connector(string $id): ApiConnector
    {
        $connection = self::get($id);
        return match ($connection['provider']) { 'ethos' => new EthosConnector($id), default => throw new \RuntimeException('This API connector is not implemented.') };
    }
    public static function revision(string $id = self::DEFAULT): string { return self::connector($id)->revision(); }
    public static function run(string $action, string $resource = '', string $id = self::DEFAULT): array { return self::connector($id)->run($action, $resource); }
    public static function requireImportSupport(string $id): void
    {
        if (self::get($id)['sis'] !== 'colleague') { throw new \RuntimeException('Banner connections support Ethos testing and previews. Banner-specific import rules must be verified before importing choices.', 409); }
    }
}
