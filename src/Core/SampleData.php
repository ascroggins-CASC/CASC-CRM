<?php
declare(strict_types=1);
namespace App\Core;

/** Disable built-in fixtures without touching accounts, form/list configuration or manually entered records. */
final class SampleData
{
    public static function path(): string
    {
        return (getenv('CRM_STAFF_STORE') ? dirname(getenv('CRM_STAFF_STORE')) : dirname(__DIR__, 2) . '/storage') . '/sample-data-disabled';
    }
    public static function disabled(): bool { return is_file(self::path()); }

    public static function includesExamples(): bool { return $_SESSION['include_examples'] ?? true; }
    public static function data(): array
    {
        return self::disabled() ? array_fill_keys(['people','admissions','scholarships','tasks','events','activity'], []) : require dirname(__DIR__) . '/Demo/data.php';
    }
    public static function apply(): void
    {
        if (!self::disabled()) { return; }
        $_SESSION['sample_data_disabled'] = true;
        foreach (['APP-1001','APP-1002','APP-1003','APP-1004','APP-1005'] as $id) { unset($_SESSION['application_demo']['records'][$id]); }
        $fixtureProspects = ['PR-1001','PR-1002','PR-1003','PR-1004','PR-1005'];
        foreach ($fixtureProspects as $id) { unset($_SESSION['recruitment_demo']['prospects'][$id]); }
        foreach ($_SESSION['recruitment_demo']['inquiries'] ?? [] as $id => $record) {
            if (in_array($id, ['INQ-1001','INQ-1002','INQ-1003'], true) || in_array($record['prospect_id'] ?? '', $fixtureProspects, true)) { unset($_SESSION['recruitment_demo']['inquiries'][$id]); }
        }
        unset($_SESSION['applicant_profile_demo'], $_SESSION['prospect_link_preview'], $_SESSION['prospect_link_result']);
    }
}
