<?php
declare(strict_types=1);

namespace App\Core;

/** One catalog for the form library's navigation and server-side selection. */
final class FormNavigation
{
    public const MODULES = [
        'admissions' => ['label'=>'Admissions', 'list'=>'application-forms', 'editor'=>'application-form'],
        'recruitment' => ['label'=>'Recruitment', 'list'=>'recruitment-forms', 'editor'=>'recruitment-form'],
        'scholarships' => ['label'=>'Scholarships', 'list'=>'scholarship-forms', 'editor'=>'scholarship-form'],
        'employment' => ['label'=>'Employment Outcomes', 'list'=>'employment-forms', 'editor'=>'employment-form'],
    ];

    public static function allowed(?string $role): array
    {
        return array_filter(self::MODULES, static fn($module) => WorkspaceAccess::can($role, 'forms.manage', $module), ARRAY_FILTER_USE_KEY);
    }

    public static function url(string $module): string
    {
        return page_url('form-editor') . '&module=' . rawurlencode($module);
    }
}
