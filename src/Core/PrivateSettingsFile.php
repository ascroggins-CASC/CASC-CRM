<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class PrivateSettingsFile
{
    private string $path;

    public function __construct(string $name)
    {
        $directory = dirname(getenv('CRM_THEME_STORE') ?: dirname(__DIR__, 2) . '/storage/site-theme.json');
        $this->path = $directory . '/' . $name . '.json';
    }

    public function read(): array
    {
        clearstatcache(true, $this->path);
        if (!is_file($this->path)) { return ['revision' => 'new', 'values' => []]; }
        $json = @file_get_contents($this->path);
        $values = $json === false ? null : json_decode($json, true);
        if (!is_array($values)) { throw new RuntimeException('Private settings are unavailable.', 503); }
        return ['revision' => hash('sha256', $json), 'values' => $values];
    }

    public function save(mixed $revision, callable $update): void
    {
        $lock = @fopen($this->path . '.lock', 'c');
        if ($lock === false) { throw new RuntimeException('Private settings could not be saved.', 503); }
        $temporary = false;
        try {
            if (!flock($lock, LOCK_EX)) { throw new RuntimeException('Private settings are busy.', 503); }
            $current = $this->read();
            if (!is_string($revision) || !hash_equals($current['revision'], $revision)) {
                throw new RuntimeException('These settings changed. Reload before saving.', 409);
            }
            $json = json_encode($update($current['values']), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $temporary = @tempnam(dirname($this->path), 'settings-');
            if ($temporary === false || (PHP_OS_FAMILY !== 'Windows' && !@chmod($temporary, 0600))
                || @file_put_contents($temporary, $json) !== strlen($json) || !@rename($temporary, $this->path)) {
                throw new RuntimeException('Private settings could not be saved.', 503);
            }
        } finally {
            if ($temporary !== false && is_file($temporary)) { @unlink($temporary); }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
