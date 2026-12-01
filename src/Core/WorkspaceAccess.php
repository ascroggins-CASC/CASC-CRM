<?php
declare(strict_types=1);

namespace App\Core;
require_once __DIR__ . '/CrmModules.php';

/** Shared role policy; the current caller supplies a simulated local role. */
final class WorkspaceAccess
{
    public const ROLES = ['admin' => 'Administrator', 'admissions_admin' => 'Admissions Admin', 'admissions' => 'Admissions', 'recruitment_admin' => 'Recruitment Admin', 'recruitment' => 'Recruitment', 'scholarships_admin' => 'Scholarships Admin', 'scholarships' => 'Scholarships', 'employment_admin'=>'Employment Outcomes Admin', 'employment'=>'Employment Outcomes'];
    private const AREAS = ['admissions' => 'Admissions', 'recruitment' => 'Recruitment', 'scholarships' => 'Scholarships', 'employment'=>'Employment Outcomes'];

    public static function department(?string $role): ?string
    {
        if (!isset(self::ROLES[$role ?? '']) || $role === 'admin') { return null; }
        return str_ends_with($role, '_admin') ? substr($role, 0, -6) : $role;
    }

    public static function landing(?string $role): string
    {
        $routes=['admissions','recruiting','scholarships','employment'];
        $preferred=match(self::department($role)) {'recruitment'=>'recruiting','admissions'=>'admissions','scholarships'=>'scholarships','employment'=>'employment',default=>null};
        foreach(array_unique(array_filter(array_merge([$preferred],$routes))) as $route) { if(self::allows($role,$route))return $route; }
        return 'work';
    }

    public static function isModuleAdmin(?string $role, string $module): bool
    {
        return isset(self::AREAS[$module]) && ($role === 'admin' || $role === $module . '_admin');
    }

    /** Explicit capabilities: new configuration features must be registered here. */
    public static function can(?string $role, string $capability, string $module): bool
    {
        if (!isset(self::ROLES[$role ?? '']) || !isset(self::AREAS[$module]) || !CrmModules::enabled($module)) { return false; }
        $modules = match ($capability) {
            'records.work' => array_keys(self::AREAS),
            'forms.manage', 'validation-lists.use' => ['admissions', 'recruitment','scholarships','employment'],
            'validation-lists.manage', 'workflows.manage' => ['admissions'],
            'employment.view','employment.records.manage','employment.surveys.manage','employment.followups.manage','employment.reports.view','employment.configuration.manage'=>['employment'],
            default => [],
        };
        if (!in_array($module, $modules, true)) { return false; }
        if (in_array($capability, ['records.work', 'validation-lists.use','employment.view','employment.records.manage','employment.followups.manage','employment.reports.view'], true)) {
            return $role === 'admin' || self::department($role) === $module;
        }
        return self::isModuleAdmin($role, $module);
    }

    public static function allows(?string $role, string $page): bool
    {
        $pageModule=CrmModules::forPage($page);
        if ($pageModule !== null && !CrmModules::enabled($pageModule)) { return false; }
        if ($page === 'crm-config') { return $role === 'admin'; }
        if ($page === 'form-editor') {
            foreach (['admissions','recruitment','scholarships','employment'] as $area) {
                if (self::can($role, 'forms.manage', $area)) { return true; }
            }
            return false;
        }
        if ($page === 'application-import') { return $role === 'admin'; }
        if(in_array($page,['admissions-workflows','admissions-workflow'],true))return self::can($role,'workflows.manage','admissions');
        if(in_array($page,['field-groups','field-group','field-group-preview'],true))return $role==='admin';
        if(in_array($page,['scholarship-forms','scholarship-form','scholarship-form-preview'],true)) { return self::can($role,'forms.manage','scholarships'); }
        if(in_array($page,['employment-forms','employment-form','employment-form-preview'],true)) { return self::can($role,'forms.manage','employment'); }
        if ($pageModule === 'employment') {
            return self::can($role, match($page) {'employment-config'=>'employment.configuration.manage','employment-surveys'=>'employment.surveys.manage','employment-reporting'=>'employment.reports.view',default=>'employment.view'}, 'employment');
        }
        if (!isset(self::ROLES[$role ?? ''])) {
            return false;
        }
        $module = self::department($role);
        if ($role === 'admin' || $page === 'work' || ($module !== 'recruitment' && in_array($page, ['people', 'person'], true))) {
            return true;
        }
        if (in_array($page, ['application-form', 'application-forms', 'application-form-preview'], true)) { return self::can($role, 'forms.manage', 'admissions'); }
        if (in_array($page, ['recruitment-form', 'recruitment-forms', 'recruitment-form-preview'], true)) { return self::can($role, 'forms.manage', 'recruitment'); }
        if (in_array($page, ['validation-lists', 'validation-list-edit'], true)) { return self::can($role, 'validation-lists.manage', 'admissions'); }
        return match ($module) {
            'admissions' => in_array($page, ['admissions', 'application-edit', 'application-start'], true),
            'recruitment' => in_array($page, ['recruiting', 'recruiting-events', 'event', 'event-edit', 'prospects', 'prospect', 'inquiry-start', 'inquiry-new', 'inquiry'], true),
            'scholarships' => $page === 'scholarships',
            default => false,
        };
    }

    /** Scope on the server before views run, including related contact records. */
    public static function scope(array $data, ?string $role): array
    {
        foreach (['admissions'=>'admissions','scholarships'=>'scholarships','events'=>'recruitment'] as $key=>$area) { if (!CrmModules::enabled($area)) { $data[$key]=[]; } }
        $disabledLabels=[]; foreach (CrmModules::current() as $area=>$enabled) { if (!$enabled) { $disabledLabels[]=CrmModules::CATALOG[$area]['label']; } }
        foreach (['tasks','activity'] as $key) { $data[$key]=array_values(array_filter($data[$key],static fn($record)=>!in_array($record['area'],$disabledLabels,true))); }
        if ($role === 'admin') {
            return $data;
        }
        $role = self::department($role);
        $personIds = match ($role) {
            'admissions' => array_column($data['admissions'], 'person'),
            'scholarships' => array_column($data['scholarships'], 'person'),
            'recruitment' => array_merge(array_keys(array_filter($data['people'], static fn ($p) => $p['stage'] === 'Prospect')), ...array_column($data['events'], 'registrations')),
            default => [],
        };
        $data['people'] = array_intersect_key($data['people'], array_flip($personIds));
        foreach (['admissions', 'scholarships', 'events'] as $key) {
            if (($key === 'events' ? 'recruitment' : $key) !== $role) {
                $data[$key] = [];
            }
        }
        foreach (['tasks', 'activity'] as $key) {
            $data[$key] = array_values(array_filter($data[$key], static fn ($record) => $record['area'] === (self::AREAS[$role ?? ''] ?? '') && isset($data['people'][$record['person']])));
        }
        return $data;
    }
}
