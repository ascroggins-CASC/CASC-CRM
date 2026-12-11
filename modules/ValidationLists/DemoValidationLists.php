<?php
declare(strict_types=1);

namespace App\Modules\ValidationLists;

use App\Core\FormFieldGroups;
use App\Modules\Applications\ApplicationValidation;
require_once __DIR__ . '/EthosReferenceData.php';
require_once dirname(__DIR__, 2) . '/src/Core/FormFieldGroups.php';

/** Reusable reference lists in private demo sessions; no API calls are made. */
final class DemoValidationLists
{
    private const MAX_LISTS = 100;

    /** Institution directories are larger than ordinary reference lists; all imports remain bounded. */
    public static function choiceLimit(array $list): int
    {
        return ($list['source'] ?? '') === 'api' && ($list['resource'] ?? '') === 'educational-institutions' ? EthosReferenceData::INSTITUTION_LIMIT : 500;
    }
    private const STARTER_BINDINGS = [
        'terms' => 'term', 'academic_programs' => 'program', 'student_type' => 'student_type',
        'example_terms' => 'term', 'example_academic_programs' => 'program', 'example_student_type' => 'student_type',
    ];

    public static function seed(): void
    {
        if (isset($_SESSION['validation_lists'])) { return; }

        $item = static fn (string $code, string $label, string $description = ''): array => compact('code', 'label', 'description') + ['active' => true];
        $_SESSION['validation_lists'] = [
            'terms' => ['id' => 'terms', 'name' => 'Terms', 'description' => 'The term when the student plans to begin classes.', 'source' => 'api', 'resource' => '', 'revision' => 1, 'items' => [$item('2027SP', 'Spring 2027', 'Classes beginning in spring 2027.'), $item('2027FA', 'Fall 2027', 'Classes beginning in fall 2027.')]],
            'academic_programs' => ['id' => 'academic_programs', 'name' => 'Academic Programs', 'description' => 'The academic program the student would like to pursue.', 'source' => 'api', 'resource' => '', 'revision' => 1, 'items' => [$item('NURS', 'Nursing'), $item('BUS', 'Business Administration'), $item('CS', 'Computer Science'), $item('WELD', 'Welding Technology'), $item('EDUC', 'Education'), $item('GEN', 'General Studies')]],
            'student_type' => ['id' => 'student_type', 'name' => 'Student Type', 'description' => 'Choose the category that best describes the student’s college experience.', 'source' => 'local', 'resource' => '', 'revision' => 1, 'items' => [$item('FIRST', 'First-time college student', 'Has not attended college after completing high school. Prior concurrent enrollment alone does not change this sample category.'), $item('TRANSFER', 'Transfer student', 'Has attended another college after high school and plans to transfer here.'), $item('RETURNING', 'Returning student', 'Previously attended this college and is returning after a break.')]],
        ];
    }

    public static function all(): array { self::seed(); return $_SESSION['validation_lists']; }
    public static function get(string $id): ?array
    {
        return $id === FormFieldGroups::MONTHS_LIST_ID ? FormFieldGroups::monthsList() : (self::all()[$id] ?? null);
    }

    /** Retire a list from new selections without changing existing forms or record snapshots. */
    public static function setDisabled(string $id,bool $disabled,int $revision): array
    {
        $list=self::get($id);
        if(!$list || !empty($list['builtIn']))throw new \RuntimeException('Validation list not found.',404);
        if($list['revision']!==$revision)throw new \RuntimeException('This list changed. Reload before changing its status.',409);
        if(($list['disabled']??false)===$disabled)return $list;
        $list['disabled']=$disabled;$list['revision']++;
        return self::store($list);
    }

    /** A disabled list may remain on its existing question, but cannot be assigned elsewhere. */
    public static function assertNewReferencesAllowed(array $schema,array $previous): void
    {
        $oldFields=array_column($previous['fields']??[],null,'id');
        foreach($schema['fields']??[] as $field) {
            $id=$field['listId']??'';
            if($id!=='' && !empty(self::get($id)['disabled']) && ($oldFields[$field['id']]['listId']??'')!==$id) {
                throw new ApplicationValidation(['The "'.self::get($id)['name'].'" list is disabled for new use. Choose another list for "'.$field['label'].'", or enable it in Validation lists.']);
            }
        }
        foreach($schema['fieldMapping']['rows']??[] as $fieldId=>$row) {
            $id=$row['referenceList']??'';
            if($id!=='' && !empty(self::get($id)['disabled']) && ($previous['fieldMapping']['rows'][$fieldId]['referenceList']??$oldFields[$fieldId]['listId']??'')!==$id) {
                throw new ApplicationValidation(['The "'.self::get($id)['name'].'" list is disabled. Choose another reference list or enable it first.']);
            }
        }
        foreach($schema['fieldMapping']['constants']??[] as $key=>$constant) {
            $id=$constant['list']??'';
            if($id!=='' && !empty(self::get($id)['disabled']) && ($previous['fieldMapping']['constants'][$key]['list']??'')!==$id) {
                throw new ApplicationValidation(['The "'.self::get($id)['name'].'" list is disabled. Choose another Colleague default or enable it first.']);
            }
        }
    }

    public static function isStarterExample(array $list): bool
    {
        return isset(self::STARTER_BINDINGS[$list['id'] ?? '']) && $list['revision'] === 1
            && empty($list['resource']) && empty($list['syncedAt']);
    }

    /** Recheck all form definitions and retained record usage before removing a list. */
    public static function deletionBlocker(string $id): ?string
    {
        if ($id === FormFieldGroups::MONTHS_LIST_ID) { return 'The built-in Months list cannot be deleted.'; }
        if ($id === FormFieldGroups::TERMS_LIST_ID) { return 'The delivered Terms list cannot be deleted.'; }
        $example = self::isStarterExample(self::get($id) ?? []);
        $starterField = $example ? self::STARTER_BINDINGS[$id] : null;
        $forms = array_merge([$_SESSION['application_demo']['schema'] ?? [], $_SESSION['recruitment_form'] ?? []], array_values($_SESSION['application_demo']['forms'] ?? []), array_values($_SESSION['recruitment_forms'] ?? []));
        foreach($_SESSION['additional_forms'] ?? [] as $moduleForms) { $forms=array_merge($forms,array_values($moduleForms)); }
        foreach ($forms as $index => $form) {
            foreach ($form['fields'] ?? [] as $field) {
                if (($field['listId'] ?? '') === $id && !($index === 0 && $field['id'] === $starterField)) {
                    return 'This list is referenced by a form. Remove it from every form before deleting it.';
                }
            }
            foreach (array_merge($form['fieldMapping']['rows'] ?? [], $form['fieldMapping']['constants'] ?? []) as $mapping) {
                if (($mapping['referenceList'] ?? '') === $id) { return 'This list is referenced by a form mapping.'; }
            }
        }
        $fixtureChoices = [];
        $hasOrdinaryRecords = false;
        foreach (array_merge(array_values($_SESSION['application_demo']['records'] ?? []), array_values($_SESSION['recruitment_demo']['inquiries'] ?? [])) as $record) {
            // Preserve untouched demo snapshots without counting them as use by a real record.
            $fixture = $example && ($record['revision'] ?? 0) === 1
                && in_array($record['id'] ?? '', ['APP-1001', 'APP-1002', 'APP-1003', 'APP-1004', 'APP-1005', 'INQ-1001', 'INQ-1002', 'INQ-1003'], true);
            $hasOrdinaryRecords = $hasOrdinaryRecords || !$fixture;
            foreach ($record['schema']['fields'] ?? [] as $field) {
                if (($field['listId'] ?? '') !== $id) { continue; }
                if (!$fixture || $field['id'] !== $starterField) { return 'This list is retained in a saved record and cannot be deleted.'; }
                $value = $record['values'][$starterField] ?? '';
                if (is_string($value) && $value !== '') { $fixtureChoices[] = strtolower($value); }
            }
        }
        $used = self::usedCodes($id);
        if ($used !== [] && ($hasOrdinaryRecords || array_diff($used, $fixtureChoices) !== [])) {
            return 'This list has been used in saved applications or inquiries and cannot be deleted.';
        }
        return null;
    }

    public static function delete(string $id, int $revision): void
    {
        $list = self::get($id);
        if (!$list) { throw new \RuntimeException('Validation list not found.', 404); }
        if ($revision !== $list['revision']) { throw new \RuntimeException('This list changed. Reload before deleting it.', 409); }
        if ($reason = self::deletionBlocker($id)) { throw new ApplicationValidation([$reason]); }
        if (self::isStarterExample($list) && !empty($_SESSION['application_demo']['schema']['fields'])) {
            $schema = &$_SESSION['application_demo']['schema'];
            foreach ($schema['fields'] as &$field) {
                if (($field['listId'] ?? '') !== $id) { continue; }
                $field['options'] = array_column(self::choicesForField($list, $field), 'label');
                foreach (['listId', 'listRevision', 'listName', 'listDescription', 'listResource', 'choiceOrder', 'excludedChoices', 'optionDetails'] as $key) {
                    unset($field[$key]);
                }
                $schema['revision']++;
            }
            unset($field);
        }
        unset($_SESSION['validation_lists'][$id]);
    }
    /** Bounded list-maintenance pages; source rows stay on the server. */
    public static function choicePage(array $list, array $request = []): array
    {
        $query = $request['query'] ?? ''; $page = $request['page'] ?? '1';
        if (!is_string($query) || strlen($query) > 120 || !is_string($page) || !ctype_digit($page) || strlen($page) > 7 || (int)$page < 1) { throw new ApplicationValidation(['Choose a valid page and a search of 120 characters or fewer.']); }
        if (isset($request['revision']) && (string)$list['revision'] !== $request['revision']) { throw new \RuntimeException('This list changed. Reload before editing choices.', 409); }
        $indices = []; $query = trim($query);
        foreach ($list['items'] as $index => $item) { if ($query === '' || stripos($item['label'] . ' ' . $item['code'], $query) !== false) { $indices[] = $index; } }
        usort($indices, static fn(int $a, int $b): int => strnatcasecmp($list['items'][$a]['label'], $list['items'][$b]['label']) ?: strcmp($list['items'][$a]['code'], $list['items'][$b]['code']));
        $matches = count($indices); $pages = max(1, (int)ceil($matches / 50)); $number = min((int)$page, $pages);
        $items = []; foreach (array_slice($indices, ($number - 1) * 50, 50) as $index) { $items[] = $list['items'][$index]; }
        return ['items'=>$items,'page'=>$number,'pages'=>$pages,'matches'=>$matches,'total'=>count($list['items']),'revision'=>$list['revision']];
    }

    public static function listEditorData(array $list): array
    {
        if (count($list['items']) <= 500) { return $list; }
        $page = self::choicePage($list);
        $list['items'] = $page['items']; $list['paged'] = true; $list['pagination'] = array_diff_key($page, ['items'=>true]);
        return $list;
    }

    /** Merge only local overrides; normal save still enforces source ownership and revisions. */
    public static function expandItemEdits(string $id, mixed $input, int $revision): mixed
    {
        if (!is_array($input) || !array_key_exists('itemEdits', $input)) { return $input; }
        $existing = self::get($id);
        if (!$existing) { throw new \RuntimeException('Validation list not found.', 404); }
        if ($revision !== $existing['revision']) { throw new \RuntimeException('This list changed. Reload before saving.', 409); }
        if ($existing['source'] !== 'api' || ($input['source'] ?? '') !== 'api' || count($existing['items']) <= 500
            || isset($input['items']) || !is_array($input['itemEdits']) || !array_is_list($input['itemEdits']) || count($input['itemEdits']) > 500) { throw new ApplicationValidation(['Save at most 500 choice edits at a time. API choices must keep their source.']); }
        $edits = [];
        foreach ($input['itemEdits'] as $edit) {
            if (!is_array($edit) || !is_string($edit['code'] ?? null) || !is_string($edit['description'] ?? null) || strlen($edit['description']) > 1000 || !is_bool($edit['active'] ?? null)
                || array_diff(array_keys($edit), ['code','description','active']) || isset($edits[$edit['code']])) { throw new ApplicationValidation(['Edit only choice descriptions and visibility.']); }
            $edits[$edit['code']] = $edit;
        }
        $input['items'] = $existing['items'];
        foreach ($existing['items'] as $index => $item) {
            if (!isset($edits[$item['code']])) { continue; }
            $edit = $edits[$item['code']]; $input['items'][$index]['description'] = $edit['description']; $input['items'][$index]['active'] = $edit['active']; unset($edits[$item['code']]);
        }
        if ($edits) { throw new ApplicationValidation(['A choice was not found. Reload the list before saving.']); }
        unset($input['itemEdits'], $input['paged'], $input['pagination']);
        return $input;
    }
    public static function active(array $list): array { return array_values(array_filter($list['items'], static fn ($item) => $item['active'] && self::eligible($item))); }

    public static function eligible(array $item): bool
    {
        return ($item['eligible'] ?? true) && (!isset($item['endOn']) || $item['endOn'] >= gmdate('Y-m-d'));
    }

    /** Commit current settings and fetched choices together; a failed load must preserve the prior list/forms. */
    public static function saveAndRefresh(string $id, mixed $input, int $revision, ?callable $fetch = null): array
    {
        if (!is_array($input) || ($input['source'] ?? null) !== 'api') { throw new ApplicationValidation(['Choose API as the source before loading choices.']); }
        // Validate the complete draft before fetching without publishing it to the session.
        $before = $_SESSION;
        try {
            $draft = self::save($id, self::expandItemEdits($id, $input, $revision), $revision);
            [$resource, $connection] = self::referenceSource($draft);
        } finally {
            $_SESSION = $before;
        }
        unset($before, $draft);

        $snapshot = ($fetch ?? self::fetchSnapshot(...))($resource, $connection);

        // The HTTP caller reloads current state after the fetch. Validate again against it.
        $before = $_SESSION;
        try {
            $saved = self::save($id, self::expandItemEdits($id, $input, $revision), $revision);
            self::import($saved['id'], $saved['revision'], $snapshot);
            return self::get($saved['id']);
        } catch (\Throwable $error) {
            $_SESSION = $before;
            throw $error;
        }
    }

    /** Fetch first, then atomically replace the session list; failed fetches never import an old cache. */
    public static function refresh(string $id, int $revision, ?callable $fetch = null): void
    {
        $list = self::get($id);
        [$resource, $connection] = self::referenceSource($list);
        if ($list['revision'] !== $revision) { throw new \RuntimeException('This list changed. Reload before refreshing.', 409); }
        self::import($id, $revision, ($fetch ?? self::fetchSnapshot(...))($resource, $connection));
    }

    private static function referenceSource(?array $list): array
    {
        $resource = $list !== null && $list['source'] === 'api' ? EthosReferenceData::resourceFor($list) : null;
        if ($resource === null) {
            throw new ApplicationValidation(['Choose a supported Colleague resource and save the list before refreshing.']);
        }
        return [$resource, $list['connection'] ?? 'ethos-default'];
    }

    public static function fetchSnapshot(string $resource, string $connection): array
    {
        require_once dirname(__DIR__) . '/ApiConfig/ApiConnections.php';
        \App\Modules\ApiConfig\ApiConnections::requireImportSupport($connection);
        $result = \App\Modules\ApiConfig\ApiConnections::run('fetch', $resource, $connection);
        if (!$result['success']) { throw new ApplicationValidation([$result['message']]); }
        return ['connection' => $connection, 'fetchedAt' => gmdate('c'), 'resources' => [$resource => $result['data']]];
    }

    public static function import(string $id, int $revision, ?array $snapshot = null): void
    {
        $list = self::get($id);
        if (!$list || $list['source'] !== 'api' || EthosReferenceData::resourceFor($list) === null) { throw new ApplicationValidation(['Choose a supported Colleague resource and save the list before refreshing.']); }
        if ($list['revision'] !== $revision) { throw new \RuntimeException('This list changed. Reload before importing.', 409); }
        $fromFile = $snapshot === null;
        $snapshot ??= EthosReferenceData::read(); $resource = EthosReferenceData::resourceFor($list);
        $connection = $list['connection'] ?? 'ethos-default';
        if (($snapshot['connection'] ?? ($fromFile ? 'ethos-default' : $connection)) !== $connection) { throw new ApplicationValidation(['The fetched data belongs to another API connection.']); }
        $records = $snapshot['resources'][$resource] ?? null;
        if (!is_array($records)) { throw new ApplicationValidation(['The snapshot is missing this resource. Run the export again.']); }
        $incoming = EthosReferenceData::items($resource, $records, $list['mapping'] ?? null,
            allowTermDates: $id === FormFieldGroups::TERMS_LIST_ID);
        $old = array_column($list['items'], null, 'code'); $merged = [];
        foreach ($incoming as $item) {
            $previous = $old[$item['code']] ?? null;
            if (!$item['eligible'] && !$previous) { continue; }
            if (isset($previous['ethosId']) && strcasecmp($previous['ethosId'], $item['ethosId']) !== 0) {
                throw new ApplicationValidation(['A code now identifies a different Colleague record. Review the mapping before importing.']);
            }
            $item['active'] = $previous['active'] ?? !isset($list['syncedAt']);
            $item['description'] = $previous && $previous['description'] !== ($previous['sourceDescription'] ?? '') ? $previous['description'] : $item['sourceDescription'];
            // Keep source descriptions separate from editable local help.
            if (strlen($item['description']) > 1000) { $item['description'] = ''; }
            $merged[$item['code']] = $item;
        }
        foreach ($old as $code => $item) {
            if (!isset($merged[$code])) { $item['eligible'] = false; $merged[$code] = $item; }
        }
        if (count($merged) > self::choiceLimit($list)) { throw new ApplicationValidation(['The complete reference resource exceeds this list\'s choice limit. Nothing was imported.']); }
        $list['items'] = array_values($merged); $list['resource'] = $resource;
        $list['syncedAt'] = $snapshot['fetchedAt']; $list['revision']++;
        self::store($list);
    }

    /** Remember selections, not merely choices offered in a form snapshot. Never clear usage on edits. */
    public static function rememberUsage(array $schema, array $values): void
    {
        foreach ($schema['fields'] ?? [] as $field) {
            $listId = $field['listId'] ?? '';
            $value = $values[$field['id']] ?? '';
            if (is_string($listId) && $listId !== '' && in_array($field['type'], ['select', 'radio'], true) && is_string($value) && $value !== '') {
                $_SESSION['validation_list_usage'][$listId][strtolower($value)] = true;
            }
        }
    }

    /** Backfill existing demo records and retain earlier selections when answers change later. */
    public static function usedCodes(string $id): array
    {
        foreach (array_merge(array_values($_SESSION['application_demo']['records'] ?? []), array_values($_SESSION['recruitment_demo']['inquiries'] ?? [])) as $record) {
            self::rememberUsage($record['schema'] ?? [], $record['values'] ?? []);
        }
        return array_keys($_SESSION['validation_list_usage'][$id] ?? []);
    }

    public static function resolveField(array $field): array
    {
        $id = $field['listId'] ?? '';
        if ($id === '') { return $field; }
        $list = is_string($id) ? self::get($id) : null;
        if ($list === null) { throw new ApplicationValidation(['Choose an existing validation list.']); }
        if (!in_array($field['type'] ?? null, ['select', 'radio'], true)) { throw new ApplicationValidation(['Validation lists can be used on dropdown and single-choice fields.']); }
        $field['optionDetails'] = self::choicesForField($list,$field);
        $field['options'] = array_column($field['optionDetails'], 'code');
        $field['listId'] = $list['id']; $field['listRevision'] = $list['revision'];
        $field['listName'] = $list['name']; $field['listDescription'] = $list['description'];
        $field['listResource'] = EthosReferenceData::resourceFor($list) ?? '';
        $field['choiceOrder'] = EthosReferenceData::resourceFor($list) === 'academic-periods' ? 'startOn' : (($field['choiceOrder'] ?? '') === 'code' ? 'code' : 'label');
        return $field;
    }

    /** Question-specific hiding only narrows the source-owned active choices. */
    public static function excludedChoices(mixed $codes): array
    {
        if(!is_array($codes)||!array_is_list($codes)||count($codes)>50000)throw new ApplicationValidation(['Choose a valid set of choices to hide.']);
        $seen=[];
        foreach($codes as $code) {
            if(!is_string($code)||$code===''||strlen($code)>160||trim($code)!==$code||preg_match('/[\x00-\x1f]/',$code)||isset($seen[$code]))throw new ApplicationValidation(['Hidden choices must use unique, valid choice codes.']);
            $seen[$code]=true;
        }
        return $codes;
    }

    public static function choicesForField(array $list,array $field): array
    {
        $excluded=array_fill_keys(self::excludedChoices($field['excludedChoices']??[]),true);
        return array_values(array_filter(self::active($list),static fn($item)=>!isset($excluded[$item['code']])));
    }

    /** Bounded, read-only popup pages for all form editors, including module admins. */
    public static function editorChoicePage(array $request): array
    {
        if(!is_string($request['list_id']??null)||!($list=self::get($request['list_id'])))throw new \RuntimeException('Validation list not found.',404);
        $raw=$request['excluded_choices']??'[]';
        if(!is_string($raw)||strlen($raw)>500000)throw new ApplicationValidation(['The choice selection is too large.']);
        try{$excluded=self::excludedChoices(json_decode($raw,true,8,JSON_THROW_ON_ERROR));}
        catch(\JsonException){throw new ApplicationValidation(['The hidden choices could not be read.']);}
        if(!is_string($request['revision']??null)||(string)$list['revision']!==$request['revision'])throw new \RuntimeException('This validation list changed. Reload the form editor before customizing its choices.',409);
        $list['items']=self::active($list);
        return self::choicePage($list,$request)+['name'=>$list['name'],'hiddenCount'=>count($list['items'])-count(self::choicesForField($list,['excludedChoices'=>$excluded]))];
    }

    public static function resolveSchema(array $schema): array
    {
        $schema['fields'] = array_map([self::class, 'resolveField'], $schema['fields']);
        return $schema;
    }

    /** Definitions retain references; saved application/inquiry snapshots retain resolved choices. */
    public static function definitionSchema(array $schema): array
    {
        foreach ($schema['fields'] as &$field) {
            if (!empty($field['listId'])) {
                $field['options'] = [];
                unset($field['optionDetails'], $field['listRevision'], $field['listName'], $field['listDescription'], $field['listResource']);
            }
        }
        unset($field);
        return $schema;
    }

    /** Form editing needs catalog metadata, not thousands of selectable school rows. */
    public static function editorCatalog(): array
    {
        $catalog = [];
        foreach ([...self::all(), FormFieldGroups::monthsList()] as $list) {
            $entry = $list;
            $entry['activeCount'] = count(self::active($list));
            $entry['items'] = [];
            $entry['deferred'] = true;
            $catalog[] = $entry;
        }
        return $catalog;
    }

    public static function editorChoices(mixed $requests): array
    {
        if (!is_array($requests) || !array_is_list($requests) || count($requests) > 100) { throw new ApplicationValidation(['Choose valid validation lists.']); }
        $result = [];
        foreach ($requests as $request) {
            if (!is_array($request) || !is_string($request['id'] ?? null) || !is_int($request['revision'] ?? null)) { throw new ApplicationValidation(['Choose a valid list revision.']); }
            $list = self::get($request['id']);
            if (!$list) { throw new \RuntimeException('Validation list not found.', 404); }
            if ($request['revision'] !== $list['revision']) { throw new \RuntimeException('A validation list changed. Reload the editor before previewing or configuring its answers.', 409); }
            $entry = $list;
            $entry['items'] = self::active($list);
            $entry['activeCount'] = count($entry['items']);
            $entry['deferred'] = false;
            $result[$list['id']] = $entry;
        }
        return array_values($result);
    }

    /** Search only choices authorized by the current form or its historical snapshot. */
    public static function searchFieldChoices(array $field, array $request): array
    {
        $query = $request['query'] ?? ''; $code = $request['code'] ?? '';
        if (!is_string($query) || strlen($query) > 120 || !is_string($code) || strlen($code) > 160) { throw new ApplicationValidation(['Use a search of 120 characters or fewer.']); }
        if (!is_string($request['list_revision'] ?? null) || !ctype_digit($request['list_revision'])) { throw new ApplicationValidation(['Choose a valid list revision.']); }
        if (($field['type'] ?? '') !== 'select' || empty($field['listId']) || ($request['list_id'] ?? null) !== $field['listId']) { throw new \RuntimeException('This list is not available to this form question.', 403); }
        if ((string)($request['list_revision'] ?? '') !== (string)($field['listRevision'] ?? '')) { throw new \RuntimeException('This list changed. Reload the form before searching.', 409); }
        $query = trim($query); $items = []; $matches = 0;
        if ($code === '' && strlen($query) < 2) { return ['items'=>[], 'more'=>false, 'matches'=>0]; }
        foreach ($field['optionDetails'] ?? [] as $choice) {
            $match = $code !== '' ? $choice['code'] === $code : stripos($choice['label'] . ' ' . $choice['code'], $query) !== false;
            if (!$match) { continue; }
            $matches++;
            if (count($items) < 50) { $items[] = ['code'=>$choice['code'],'label'=>$choice['label'],'description'=>$choice['description'] ?? '']; }
        }
        usort($items, static fn(array $a,array $b): int => strnatcasecmp($a['label'],$b['label']) ?: strcmp($a['code'],$b['code']));
        return ['items'=>$items,'more'=>$matches > count($items),'matches'=>$matches];
    }

    public static function searchEditorChoices(array $request): array
    {
        if (!is_string($request['list_id'] ?? null) || self::get($request['list_id']) === null) { throw new \RuntimeException('Validation list not found.', 404); }
        $raw=$request['excluded_choices']??'[]';
        if(!is_string($raw)||strlen($raw)>500000)throw new ApplicationValidation(['The choice selection is too large.']);
        try{$excluded=self::excludedChoices(json_decode($raw,true,8,JSON_THROW_ON_ERROR));}
        catch(\JsonException){throw new ApplicationValidation(['The hidden choices could not be read.']);}
        return self::searchFieldChoices(self::resolveField(['type'=>'select','listId'=>$request['list_id'],'excludedChoices'=>$excluded]), $request);
    }

    /** Bind only the untouched original choice fields; never alter custom fields or saved applications. */
    public static function bindDefaults(array $schema): array
    {
        $defaults = ['term' => 'terms', 'program' => 'academic_programs', 'student_type' => 'student_type'];
        foreach ($schema['fields'] as &$field) {
            $list = isset($defaults[$field['id']]) ? self::get($defaults[$field['id']]) : null;
            if ($list && empty($field['listId']) && in_array($field['type'], ['select', 'radio'], true) && $field['options'] === array_column($list['items'], 'label')) {
                $field['listId'] = $list['id'];
            }
        }
        unset($field);
        return self::resolveSchema($schema);
    }

    public static function codeForLabel(string $id, string $label): string
    {
        foreach (self::get($id)['items'] ?? [] as $item) { if ($item['label'] === $label) { return $item['code']; } }
        return $label;
    }

    public static function save(string $id, mixed $input, int $revision): array
    {
        $existing = $id === '' ? null : self::get($id);
        if ($id !== '' && ($existing === null || !empty($existing['builtIn']))) { throw new \RuntimeException('Validation list not found.', 404); }
        if ($revision !== ($existing['revision'] ?? 0)) { throw new \RuntimeException('This list changed in another tab. Reload before saving.', 409); }
        $text = static fn ($v, $length): bool => is_string($v) && strlen($v) <= $length;
        if (!is_array($input) || !$text($input['name'] ?? null, 120) || trim($input['name']) === '' || !$text($input['description'] ?? null, 1000)
            || !in_array($input['source'] ?? null, ['local', 'api'], true) || !$text($input['resource'] ?? null, 160)
            || !is_array($input['items'] ?? null) || !array_is_list($input['items']) || count($input['items']) > self::choiceLimit($input)) {
            throw new ApplicationValidation(['Enter a list name, source, and valid choices within the reference limit.']);
        }
        // Switching source preserves the list identity, choice codes, and application snapshots.
        $items = []; $codes = [];
        foreach ($input['items'] as $row) {
            if (!is_array($row) || !$text($row['code'] ?? null, 160) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_. -]*$/D', $row['code']) || trim($row['code']) !== $row['code']
                || isset($codes[strtolower($row['code'])]) || !$text($row['label'] ?? null, 160) || trim($row['label']) === '' || !$text($row['description'] ?? null, 1000) || !is_bool($row['active'] ?? null)) {
                throw new ApplicationValidation(['Each choice needs a unique code, label, description, and active flag.']);
            }
            $codes[strtolower($row['code'])] = true;
            $items[] = ['code' => $row['code'], 'label' => trim($row['label']), 'description' => trim($row['description']), 'active' => $row['active']];
        }
        $byCode = array_column($items, null, 'code');
        $usedCodes = array_fill_keys(self::usedCodes($id), true);
        foreach ($existing['items'] ?? [] as $old) {
            if (!isset($byCode[$old['code']]) && isset($usedCodes[strtolower($old['code'])])) {
                throw new ApplicationValidation(['The code "' . $old['code'] . '" has been used in an application or inquiry. Deactivate it instead of removing or renaming it.']);
            }
        }
        if ($input['source'] === 'api' && ($existing['source'] ?? null) === 'api') {
            $synced = isset($existing['syncedAt']);
            $managed = static fn (array $rows): array => array_map(static fn ($row) => $synced ? [$row['code'], $row['label']] : [$row['code'], $row['label'], $row['active']], $rows);
            if ($managed($items) !== $managed($existing['items'] ?? [])) { throw new ApplicationValidation(['API choices are read-only. Choose Custom to maintain these values in the CRM.']); }
            if ($synced) {
                $original = array_column($existing['items'], null, 'code');
                foreach ($items as &$item) { $item += $original[$item['code']]; } unset($item);
            }
        }
        if ($existing === null && count(self::all()) >= self::MAX_LISTS) { throw new ApplicationValidation(['This demo supports up to 100 lists.']); }
        $id = $existing['id'] ?? 'list_' . bin2hex(random_bytes(6));
        $saved = ['id' => $id, 'name' => trim($input['name']), 'description' => trim($input['description']), 'source' => $input['source'], 'resource' => trim($input['resource']), 'items' => $items, 'revision' => $revision + 1];
        $deliveredTerms = $id === FormFieldGroups::TERMS_LIST_ID;
        if ($deliveredTerms) { $saved['kind'] = 'academic_terms'; }
        if ($saved['source'] === 'api' && $deliveredTerms && $saved['resource'] !== 'academic-periods') {
            throw new ApplicationValidation(['Choose Academic periods as the API resource for this Terms list.']);
        }
        if(isset($existing['disabled']))$saved['disabled']=$existing['disabled'];
        if ($existing === null) {
            $saved['createdAt'] = gmdate('Y-m-d\TH:i:s\Z');
            $saved['createdBy'] = self::auditActor();
        } else {
            foreach (['createdAt','createdBy'] as $key) { if (array_key_exists($key, $existing)) { $saved[$key] = $existing[$key]; } }
        }
        if ($saved['source'] === 'api' && isset($input['mapping'])) {
            $saved['mapping'] = ReferenceMapping::normalize($input['mapping'], allowTermDates: $deliveredTerms);
            if (!preg_match('/^[a-z][a-z0-9-]{0,119}$/D', $saved['resource'])) { throw new ApplicationValidation(['Choose an API resource for this mapping.']); }
            if (isset($existing['syncedAt']) && ($saved['resource'] !== $existing['resource'] || $saved['mapping']['code'] !== ($existing['mapping']['code'] ?? '/code'))) {
                throw new ApplicationValidation(['An imported list must keep its resource and code mapping. Create another list to use different codes.']);
            }
        } elseif ($saved['source'] === 'api' && isset($existing['mapping'])) { $saved['mapping'] = $existing['mapping']; }
        if ($saved['source'] === 'api') {
            $connection = $input['connection'] ?? $existing['connection'] ?? 'ethos-default';
            if (!is_string($connection) || !preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $connection)) { throw new ApplicationValidation(['Choose a valid API connection.']); }
            if (isset($existing['syncedAt']) && $connection !== ($existing['connection'] ?? 'ethos-default')) { throw new ApplicationValidation(['An imported list must keep its API connection. Create another list to use a different source.']); }
            if (isset($input['connection']) && $connection !== 'ethos-default') {
                require_once dirname(__DIR__) . '/ApiConfig/ApiConnections.php';
                \App\Modules\ApiConfig\ApiConnections::get($connection);
            }
            $saved['connection'] = $connection;
        }
        if (isset($existing['syncedAt']) && $saved['source'] === 'api') { $saved['syncedAt'] = $existing['syncedAt']; $saved['resource'] = $existing['resource']; }
        if (isset($input['moduleScope']) || isset($existing['moduleScope'])) {
            $scope=$input['moduleScope'] ?? $existing['moduleScope'];
            if (!in_array($scope,['shared','admissions','recruitment','scholarships','employment'],true)) { throw new ApplicationValidation(['Choose a valid validation list module.']); }
            $saved['moduleScope']=$scope;
        }
        return self::store($saved);
    }

    private static function auditActor(): array
    {
        $actor = class_exists(\App\Core\StaffAuth::class) ? \App\Core\StaffAuth::user() : null;
        return $actor ? ['id'=>$actor['id'], 'name'=>trim($actor['first_name'] . ' ' . $actor['last_name']) ?: $actor['username']]
            : ['id'=>null, 'name'=>PHP_SAPI === 'cli' ? 'System / script' : 'Preview session'];
    }

    private static function store(array $saved): array
    {
        $id = $saved['id'];
        // Do not allow a live form's list to lose every active choice.
        $forms = array_merge([$_SESSION['application_demo']['schema'] ?? [], $_SESSION['recruitment_form'] ?? []], array_values($_SESSION['application_demo']['forms'] ?? []), array_values($_SESSION['recruitment_forms'] ?? []));
        foreach($_SESSION['additional_forms'] ?? [] as $moduleForms) { $forms=array_merge($forms,array_values($moduleForms)); }
        foreach (array_merge(...array_map(static fn ($form) => $form['fields'] ?? [], $forms)) as $field) {
            if (($field['listId'] ?? '') === $id && self::choicesForField($saved,$field) === []) { throw new ApplicationValidation(['This change would leave "'.($field['label']??'a form question').'" without any available choices. Update its customized choices before changing the shared list.']); }
        }
        $saved['modifiedAt'] = gmdate('Y-m-d\TH:i:s\Z');
        $saved['modifiedBy'] = self::auditActor();
        $_SESSION['validation_lists'][$id] = $saved;
        foreach($_SESSION['additional_forms'] ?? [] as $module=>$moduleForms) {
            foreach($moduleForms as $formId=>$form) {
                foreach($form['fields'] as $field) { if(($field['listId'] ?? '')===$id) { $_SESSION['additional_forms'][$module][$formId]['revision']++;break; } }
            }
        }
        foreach ($_SESSION['application_demo']['forms'] ?? [] as $formId => $form) {
            foreach ($form['fields'] as $field) {
                if (($field['listId'] ?? '') === $id) { $_SESSION['application_demo']['forms'][$formId]['revision']++; break; }
            }
        }
        foreach ($_SESSION['application_demo']['schema']['fields'] ?? [] as $field) {
            if (($field['listId'] ?? '') === $id) { $_SESSION['application_demo']['schema']['revision']++; break; }
        }
        foreach ($_SESSION['recruitment_form']['fields'] ?? [] as $field) {
            if (($field['listId'] ?? '') === $id) { $_SESSION['recruitment_form']['revision']++; break; }
        }
        foreach ($_SESSION['recruitment_forms'] ?? [] as $formId => $form) {
            foreach ($form['fields'] as $field) { if (($field['listId'] ?? '') === $id) { $_SESSION['recruitment_forms'][$formId]['revision']++; break; } }
        }
        return $saved;
    }
}
