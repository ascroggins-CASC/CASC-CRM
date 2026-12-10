<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
use App\Modules\ValidationLists\EthosReferenceData as Reference;
$_SESSION = [];
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$expect = static function ($ok, $message) { if (!$ok) { throw new RuntimeException($message); } };
$period = static fn ($code, $start, $end, $category = 'term', $n = 1) => ['id' => sprintf('00000000-0000-4000-8000-%012d', $n), 'code' => $code, 'title' => $code, 'startOn' => $start, 'endOn' => $end, 'category' => ['type' => $category]];
$records = [$period('NOW', '2000-01-01', '2099-01-01'), $period('FUTURE', '2098-01-01', '2099-01-01', 'subterm', 2), $period('OLD', '2000-01-01', '2001-01-01', 'term', 3), $period('YEAR', '2000-01-01', '2099-01-01', 'year', 4)];
$snapshot = ['format' => 1, 'fetchedAt' => '2026-11-09T20:00:00Z', 'resources' => ['academic-periods' => $records]];
$before = Apps::record('APP-1001');
Lists::import('terms', 1, $snapshot);
$list = Lists::get('terms');
$expect(array_column(Lists::active($list), 'code') === ['NOW', 'FUTURE'], 'Term dates/category filtering failed');
$registration = array_replace(\App\Modules\ValidationLists\ReferenceMapping::defaults(), ['active' => '/registration', 'activeValue' => null]);
$registrationRecords = $records;
$registrationRecords[0]['registration'] = null;
$registrationRecords[1]['registration'] = 'closed';
$registrationRecords[] = $period('EMPTY', '2098-01-01', '2099-01-01', 'term', 6) + ['registration' => ''];
$registrationRecords[] = $period('OMITTED', '2098-01-01', '2099-01-01', 'term', 7);
$filtered = Reference::items('academic-periods', $registrationRecords, $registration);
$expect(array_column(array_filter($filtered, static fn ($item) => $item['eligible']), 'code') === ['NOW', 'EMPTY', 'OMITTED'],
    'Blank registration values did not respect the existing term date and category rules');
$expect(Apps::record('APP-1001') === $before, 'Import changed a historical snapshot');
$list['items'][0]['active'] = false;
$saved = Lists::save('terms', $list, 2);
$expect(isset($saved['items'][0]['ethosId']), 'Local visibility save discarded GUID');
$records[] = $period('NEW', '2098-01-01', '2099-01-01', 'term', 5);
$snapshot['resources']['academic-periods'] = $records;
Lists::import('terms', 3, $snapshot);
$list = Lists::get('terms');
$expect(array_column(Lists::active($list), 'code') === ['FUTURE'], 'Refresh reset visibility or enabled a new choice');
$bad = $list; $bad['items'][0]['label'] = 'Forged';
try { Lists::save('terms', $bad, 4); throw new LogicException('Changed API label accepted'); } catch (\App\Modules\Applications\ApplicationValidation) {}
$bad = $list; foreach ($bad['items'] as &$item) { $item['active'] = false; } unset($item);
try { Lists::save('terms', $bad, 4); throw new LogicException('Empty linked list accepted'); } catch (\App\Modules\Applications\ApplicationValidation) {}
$expect(Lists::get('terms') === $list, 'Failed save partially mutated list');
try { Lists::import('terms', 3, $snapshot); throw new LogicException('Stale import accepted'); } catch (RuntimeException $e) { $expect($e->getCode() === 409, 'Wrong stale response'); }
$programs = Reference::items('academic-programs', [
    ['id' => '00000000-0000-4000-8000-000000000001', 'code' => 'A', 'title' => 'Active', 'status' => 'active'],
    ['id' => '00000000-0000-4000-8000-000000000002', 'code' => 'I', 'title' => 'Inactive', 'status' => 'inactive'],
]);
$expect($programs[0]['eligible'] && !$programs[1]['eligible'], 'Program status filtering failed');
$expect(!Lists::eligible(['eligible' => true, 'endOn' => '2000-01-01']), 'Term did not expire between refreshes');
$rejected = false;
try { Reference::items('academic-periods', [$records[0], $records[0]]); } catch (RuntimeException) { $rejected = true; }
$expect($rejected, 'Duplicate identity accepted');
$new = Lists::save('', ['name' => 'Second terms list', 'description' => '', 'source' => 'api', 'resource' => 'academic-periods', 'items' => []], 0);
$fetches = 0;
$fetch = static function () use (&$fetches, $snapshot) { $fetches++; return $snapshot; };
Lists::refresh($new['id'], 1, $fetch);
$expect($fetches === 1 && count(Lists::active(Lists::get($new['id']))) === 3, 'Selected API resource did not fetch and import automatically');
try { Lists::refresh($new['id'], 1, $fetch); } catch (RuntimeException $error) { $expect($error->getCode() === 409, 'Wrong stale refresh response'); }
$expect($fetches === 1, 'Stale request fetched data');
$beforeFailure = Lists::get($new['id']);
try { Lists::refresh($new['id'], 2, static function () { throw new RuntimeException('Synthetic offline failure'); }); } catch (RuntimeException) {}
$expect(Lists::get($new['id']) === $beforeFailure, 'Failed fetch changed the saved list');
$range = $registration + ['termStartFrom' => '2098-01-01', 'termStartThrough' => '2098-01-01'];
$filteredTerms = $snapshot;
$filteredTerms['resources']['academic-periods'][1]['registration'] = null;
$filteredTerms['resources']['academic-periods'][4]['registration'] = 'closed';

$rangeInput = array_replace($list, ['resource' => 'academic-periods', 'mapping' => $range, 'kind' => 'academic_terms']);
$legacy = Lists::saveAndRefresh('terms', $rangeInput, 4, static fn () => $filteredTerms);
$expect(!isset($legacy['kind']) && !isset($legacy['mapping']['termStartFrom']) && !isset($legacy['mapping']['termStartThrough'])
    && array_key_exists('activeValue', $legacy['mapping']) && $legacy['mapping']['activeValue'] === null,
    'An ordinary API list accepted date bounds or lost Blank availability');
$_SESSION['validation_lists']['terms']['mapping'] = $range;
Lists::import('terms', $legacy['revision'], $filteredTerms);
$expect(array_column(Lists::get('terms')['items'], null, 'code')['NOW']['eligible'],
    'An ordinary API list applied previously saved date bounds');

$deliveredId = \App\Core\FormFieldGroups::TERMS_LIST_ID;
$starter = \App\Core\FormFieldGroups::starterLists()[$deliveredId];
$_SESSION['validation_lists'][$deliveredId] = $starter;
$rangeInput = array_replace($starter, ['source' => 'api', 'resource' => 'academic-periods', 'mapping' => $range]);
$savedRange = Lists::saveAndRefresh($deliveredId, $rangeInput, $starter['revision'], static fn () => $filteredTerms);
$expect($savedRange['mapping'] === $range && array_column(Lists::active($savedRange), 'code') === ['FUTURE'],
    'Term bounds were not saved or applied inclusively on delivered Terms');
$expect((array_column(Apps::schema()['fields'], null, 'id')['term']['listId'] ?? null) === 'terms'
    && Apps::record('APP-1001') === $before, 'Adding a delivered Term date filter changed a form link or historical snapshot');
foreach ([['termStartFrom' => '2098-02-30'], ['termStartFrom' => '2098-01-02']] as $invalid) {
    $rejected = false;
    try { Reference::items('academic-periods', $records, array_replace($range, $invalid), allowTermDates: true); }
    catch (\App\Modules\Applications\ApplicationValidation) { $rejected = true; }
    $expect($rejected, 'An invalid or reversed date range was accepted');
}
echo "Ethos reference checks passed: filtering, GUIDs, visibility, refresh defaults, history, stale versions, ownership, last-active guard.\n";
