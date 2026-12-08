<?php
declare(strict_types=1);
namespace App\Core;

require_once __DIR__ . '/SampleData.php';

/** Minimal permanent usage ledger; contains no answers or person details. */
final class FormUsage
{
    public static function remember(string $module, string $id): void
    {
        $_SESSION['form_usage'][$module][$id] = true;
        // Distinguish former fixture-only usage of the built-in form in old workspaces.
        if ($id === 'general') { $_SESSION['form_usage'][$module]['record:general'] = true; }
    }

    public static function starterUsed(string $module): bool
    {
        self::backfill($_SESSION);
        return !empty($_SESSION['form_usage'][$module]['record:general']);
    }
    public static function backfill(array $session): void
    {
        foreach (['admissions' => $session['application_demo']['records'] ?? [], 'recruitment' => $session['recruitment_demo']['inquiries'] ?? []] as $module => $records) {
            foreach ($records as $record) {
                $id = $record['form_id'] ?? 'general';
                if (is_string($id) && !SampleData::isUntouchedRecord($record)) { self::remember($module, $id); }
            }
        }
    }
    public static function used(string $module, string $id): bool
    {
        self::backfill($_SESSION);
        return !empty($_SESSION['form_usage'][$module][$id]);
    }
}
