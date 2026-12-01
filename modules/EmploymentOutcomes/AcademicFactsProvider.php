<?php
declare(strict_types=1);
namespace App\Modules\EmploymentOutcomes;

/** Future adapter uses the centralized connector and existing ExternalPersonIdentities ledger.
 * No endpoint selection or live transport is implemented by this interface.
 */
interface AcademicFactsProvider
{
    /** Authorized CRM person key plus connection; return sourced academic facts, never employment writes. */
    public function forPerson(string $crmPersonKey, string $connectionKey): array;
}
