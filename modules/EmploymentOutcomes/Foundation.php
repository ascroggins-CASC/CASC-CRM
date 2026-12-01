<?php
declare(strict_types=1);
namespace App\Modules\EmploymentOutcomes;

/** Contracts for later workflows; no transport, identity creation or sensitive record reads. */
final class Foundation
{
    public const REFERENCE_ROLES=['employment_status','employment_type','industry','verification_status','followup_status','reporting_category'];
    public static function validationLists(): array
    {
        return array_filter(\App\Modules\ValidationLists\DemoValidationLists::all(),static fn($list)=>in_array($list['moduleScope'] ?? 'shared',['shared','employment'],true));
    }
    public static function surveyContract(): array
    {
        return ['builder'=>'shared','formKeyRequired'=>true,'formRevisionRequired'=>true,'personKeyRequired'=>true,'reportingProgramRequired'=>true,'repeatSubmissions'=>true,'preserveSnapshots'=>true];
    }
    // Academic integration must implement this contract through the centralized connector boundary.
    // It may return academic facts; it must never write employment records during synchronization.
}
