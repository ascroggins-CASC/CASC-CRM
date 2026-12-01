<?php
declare(strict_types=1);

require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
use App\Modules\Applications\DemoApplications as Store;
use App\Modules\Applications\ApplicationValidation;

$_SESSION = [];
$expect = static function (bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } };
$fails = static function (callable $action, string $class, int $code = 0) use ($expect): void {
    try { $action(); } catch (RuntimeException $error) {
        $expect($error instanceof $class && ($code === 0 || $error->getCode() === $code), 'Unexpected validation failure: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('An invalid operation was accepted.');
};
Store::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$first = Store::schema();
$draft = Store::saveApplication('', ['revision' => '1', 'applicant_name' => 'Sample Applicant', 'applicant_email' => '', 'status' => 'Draft', 'answers' => []]);
$expect(Store::record($draft)['status'] === 'Draft', 'Incomplete draft was not saved');
$fails(static fn () => Store::saveApplication($draft, ['revision' => '1', 'applicant_name' => 'Sample Applicant', 'applicant_email' => 'sample@example.com', 'status' => 'Ready for review', 'answers' => []]), ApplicationValidation::class);
$readyInput = ['revision' => '1', 'applicant_name' => 'Sample Applicant', 'applicant_email' => 'sample@example.com', 'status' => 'Ready for review', 'answers' => ['term' => '2027FA', 'program' => 'NURS', 'student_type' => 'TRANSFER']];
Store::saveApplication($draft, $readyInput);
$expect(Store::record($draft)['status'] === 'Ready for review', 'Complete application was not ready');
$fails(static fn () => Store::saveApplication($draft, $readyInput), RuntimeException::class, 409);
$changed = $first;
$changed['fields'] = array_values(array_filter($changed['fields'], static fn ($f) => $f['id'] !== 'program'));
$saved = Store::saveSchema($changed, 1);
$expect($saved['revision'] === 2, 'Form revision did not advance');
$old = Store::record($draft);
$expect($old['values']['program'] === 'NURS' && $old['schema'] === $first, 'Form edits changed existing application answers or schema');
$fails(static fn () => Store::saveSchema($first, 1), RuntimeException::class, 409);
$fails(static fn () => Store::saveApplication('', $readyInput), RuntimeException::class, 409);
$invalid = $saved; $invalid['fields'][] = $invalid['fields'][0];
$fails(static fn () => Store::validateSchema($invalid), ApplicationValidation::class);
$invalid = $first; unset($invalid['fields'][1]['listId']); $invalid['fields'][1]['options'] = ['Fall', 'Fall'];
$fails(static fn () => Store::validateSchema($invalid), ApplicationValidation::class);
$invalid = $first; $invalid['fields'][1]['type'] = 'file';
$fails(static fn () => Store::validateSchema($invalid), ApplicationValidation::class);
$invalid = $first; $invalid['fields'][1]['label'] = [];
$fails(static fn () => Store::validateSchema($invalid), ApplicationValidation::class);
$moved = $first; $moved['fields'][1]['outsideFieldGroup'] = true;
$expect(Store::validateSchema($moved)['fields'][1]['outsideFieldGroup'] === true, 'Moving a question out of its group was lost on save');
$moved['fields'][1]['outsideFieldGroup'] = 'true';
$fails(static fn () => Store::validateSchema($moved), ApplicationValidation::class);
$fails(static fn () => Store::validateAnswers($first, ['term' => 'Unlisted term'], false), ApplicationValidation::class);
$fails(static fn () => Store::validateAnswers($first, ['term' => ['Fall 2027']], false), ApplicationValidation::class);
$types = ['fields' => [
    ['id' => 'date', 'type' => 'date', 'label' => 'Visit date', 'required' => false],
    ['id' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => false],
    ['id' => 'confirm', 'type' => 'checkbox', 'label' => 'Confirm', 'required' => true],
]];
$fails(static fn () => Store::validateAnswers($types, ['date' => '2027-02-30'], false), ApplicationValidation::class);
$fails(static fn () => Store::validateAnswers($types, ['email' => 'not-an-email'], false), ApplicationValidation::class);
$fails(static fn () => Store::validateAnswers($types, ['confirm' => 'false'], true), ApplicationValidation::class);
$answer = Store::validateAnswers($types, ['date' => '2028-02-29', 'email' => 'sample@example.com', 'confirm' => '1', 'unknown' => 'ignored'], true);
$expect(!isset($answer['unknown']), 'Unknown answers were persisted');
echo "Applications passed: drafts, ready-state validation, schema snapshots, stale writes, field types, and choice validation.\n";
