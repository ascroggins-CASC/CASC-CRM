<?php
declare(strict_types=1);
namespace App\Core;

/** Keys/receipts for browser recovery in the local demo; never production authentication. */
final class DraftRecovery
{
    public static function key(string $area, string $record = 'new'): string
    {
        $_SESSION['draft_recovery_namespace'] ??= bin2hex(random_bytes(16));
        return 'cocampus:recovery:' . $_SESSION['draft_recovery_namespace'] . ':' . $area . ':' . $record;
    }

    public static function version(array $schema, string|int $revision = 0): string
    {
        return hash('sha256', json_encode([$schema, (string) $revision], JSON_THROW_ON_ERROR));
    }

    public static function saved(string $area, string $record = 'new'): void
    {
        $_SESSION['draft_recovery_receipts'][] = self::key($area, $record);
    }

    public static function receipts(): string
    {
        $keys = array_values(array_unique($_SESSION['draft_recovery_receipts'] ?? []));
        unset($_SESSION['draft_recovery_receipts']);
        return '<script type="application/json" id="draft-recovery-receipts">' . json_encode($keys, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) . '</script>';
    }
}
