<?php
declare(strict_types=1);

namespace App\Modules\Admissions;

/** Prepare only: callers supply read-only reference lookups. This class never sends a person/application POST. */
final class ColleagueTestPreparation
{
    public static function prepare(array $input, callable $readResource): array
    {
        foreach (['firstName', 'lastName', 'termCode', 'programCode'] as $field) {
            if (!is_string($input[$field] ?? null) || trim($input[$field]) === '' || strlen($input[$field]) > 160) { throw new \RuntimeException('Enter valid test names, term code, and program code in the private input file.'); }
        }
        $dob = $input['dateOfBirth'] ?? '';
        $date = is_string($dob) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $dob) : false;
        if (!$date || $date->format('Y-m-d') !== $dob || $dob > gmdate('Y-m-d')) { throw new \RuntimeException('Enter a valid ISO date of birth in the private input file.'); }
        if (!is_string($input['ssn'] ?? null) || !preg_match('/^[0-9]{9}$/D', $input['ssn'])) { throw new \RuntimeException('Enter a nine-digit SSN in the private input file. Its value will not be displayed.'); }
        $term = self::find($readResource('academic-periods'), trim($input['termCode']));
        $program = self::find($readResource('academic-programs'), trim($input['programCode']));
        if (!in_array($term['category']['type'] ?? '', ['term', 'subterm'], true) || !is_string($term['endOn'] ?? null) || substr($term['endOn'], 0, 10) < gmdate('Y-m-d')) { throw new \RuntimeException('The chosen academic period is not a current/future term.'); }
        if (($program['status'] ?? null) !== 'active') { throw new \RuntimeException('The chosen academic program is not active.'); }
        $nil = '00000000-0000-0000-0000-000000000000';
        return [
            'preparedAt' => gmdate('c'), 'mode' => 'prepare-only',
            'personRequest' => ['id' => $nil, 'names' => ['legal' => ['firstName' => trim($input['firstName']), 'lastName' => trim($input['lastName'])]],
                'matchingCriteria' => ['dateOfBirth' => $dob, 'credential' => ['type' => 'ssn', 'value' => $input['ssn']]]],
            'applicationTemplate' => ['id' => $nil, 'applicant' => ['id' => null], 'academicPeriod' => ['id' => $term['id']],
                'applicationAcademicPrograms' => [['program' => ['id' => $program['id']]]], 'referenceId' => 'CRM-TEST-' . bin2hex(random_bytes(8))],
            'pendingFields' => ['applicationTemplate.applicant.id'],
            'references' => ['term' => ['code' => $term['code'], 'id' => $term['id']], 'program' => ['code' => $program['code'], 'id' => $program['id']]],
        ];
    }

    private static function find(mixed $rows, string $code): array
    {
        if (!is_array($rows)) { throw new \RuntimeException('The reference lookup did not return a list.'); }
        $matches = array_values(array_filter($rows, static fn ($row) => is_array($row) && is_string($row['code'] ?? null) && strcasecmp($row['code'], $code) === 0));
        if (count($matches) !== 1 || !is_string($matches[0]['id'] ?? null) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $matches[0]['id'])) {
            throw new \RuntimeException('A selected code could not be resolved to one reference GUID. Check the private input codes.');
        }
        return $matches[0];
    }
}
