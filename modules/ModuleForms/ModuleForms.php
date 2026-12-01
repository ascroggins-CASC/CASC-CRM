<?php
declare(strict_types=1);
namespace App\Modules\ModuleForms;
use App\Modules\Applications\DemoApplications;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\ValidationLists\DemoValidationLists as Lists;

/** Additional module definitions reuse the existing builder and private shared configuration. */
final class ModuleForms
{
    public const LABELS=['scholarships'=>'Scholarships','employment'=>'Employment Outcomes'];
    public static function module(string $page): ?string
    {
        return match($page) {
            'scholarship-forms','scholarship-form','scholarship-form-preview'=>'scholarships',
            'employment-forms','employment-form','employment-form-preview'=>'employment',
            default=>null,
        };
    }
    public static function prefix(string $module): string { if(!isset(self::LABELS[$module]))throw new \RuntimeException('Unknown form module.',404);return $module==='scholarships'?'scholarship':'employment'; }
    public static function forms(string $module): array { self::prefix($module);return $_SESSION['additional_forms'][$module] ?? []; }
    public static function get(string $module,string $id): array { return self::forms($module)[$id] ?? throw new \RuntimeException('Form not found.',404); }
    public static function schema(string $module,string $id): array { return Lists::resolveSchema(self::get($module,$id)); }
    public static function create(string $module): string
    {
        if(count(self::forms($module))>=100)throw new ApplicationValidation(['This module is limited to 100 forms.']);
        $id='form_'.bin2hex(random_bytes(8));
        $_SESSION['additional_forms'][$module][$id]=['name'=>'Untitled '.strtolower(self::LABELS[$module]).' form','description'=>'','firstStep'=>'Your details','fields'=>[],'revision'=>1];
        return $id;
    }
    public static function save(string $module,string $id,mixed $input,int $revision): array
    {
        if(self::get($module,$id)['revision']!==$revision)throw new \RuntimeException('This form changed. Reload before saving.',409);
        if(is_array($input)&&isset($input['fieldMapping']))throw new ApplicationValidation(['Field mapping is not configured for this module yet.']);
        $schema=DemoApplications::validateSchema($input);$schema['revision']=$revision+1;
        Lists::assertNewReferencesAllowed($schema,self::get($module,$id));
        $_SESSION['additional_forms'][$module][$id]=Lists::definitionSchema($schema);
        return $schema;
    }
    public static function delete(string $module,string $id,int $revision): void
    {
        if(self::get($module,$id)['revision']!==$revision)throw new \RuntimeException('This form changed. Reload before deleting.',409);
        if(\App\Core\FormUsage::used($module,$id))throw new ApplicationValidation(['A used form cannot be deleted.']);
        unset($_SESSION['additional_forms'][$module][$id]);
    }
}
