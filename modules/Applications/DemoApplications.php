<?php
declare(strict_types=1);

namespace App\Modules\Applications;

require_once dirname(__DIR__) . '/ValidationLists/DemoValidationLists.php';
require_once __DIR__ . '/DemoApplicantProfile.php';
require_once __DIR__ . '/FormMappings.php';
require_once dirname(__DIR__, 2) . '/src/Core/FormUsage.php';
require_once dirname(__DIR__, 2) . '/src/Core/FormBranching.php';
require_once dirname(__DIR__, 2) . '/src/Core/FormFieldGroups.php';
use App\Modules\ValidationLists\DemoValidationLists as Lists;

final class ApplicationValidation extends \RuntimeException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}

/** Private session-only demo storage. No MariaDB or Ethos connection. */
final class DemoApplications
{
    public const MAX_FIELDS = 200;
    public const TYPES = ['text' => 'Short text', 'textarea' => 'Long text', 'email' => 'Email', 'tel' => 'Phone', 'date' => 'Date', 'number' => 'Number', 'select' => 'Dropdown', 'radio' => 'Single choice', 'checkbox' => 'Checkbox', 'section' => 'Section heading', 'step' => 'New step'];

    public static function seed(array $demo): void
    {
        Lists::seed();
        if (isset($_SESSION['application_demo'])) {
            if ($_SESSION['application_demo']['schema'] === []) {
                $_SESSION['application_demo']['records'] ??= [];
                return;
            }
            if (empty($_SESSION['application_demo']['listsIntegrated'])) {
                $_SESSION['application_demo']['schema'] = Lists::bindDefaults($_SESSION['application_demo']['schema']);
                $_SESSION['application_demo']['schema']['revision']++;
                $_SESSION['application_demo']['listsIntegrated'] = true;
            }
            if (!isset($_SESSION['application_demo']['records'])) { $_SESSION['application_demo']['records'] = self::initialRecords($demo, Lists::resolveSchema($_SESSION['application_demo']['schema'])); }
            return;
        }
        $schema = Lists::bindDefaults(self::starterForm());
        $records = self::initialRecords($demo, $schema);
        $_SESSION['application_demo'] = ['schema' => $schema, 'records' => $records, 'listsIntegrated' => true];
    }

    private static function starterForm(): array
    {
        return ['name' => 'General admissions application', 'description' => 'Tell us a little about the student and their plans for college.', 'revision' => 1, 'fields' => [
            ['id' => 'entry', 'type' => 'section', 'label' => 'College plans', 'help' => 'Choose a starting point. Staff can update these details later.', 'required' => false, 'options' => []],
            ['id' => 'term', 'type' => 'select', 'label' => 'Entry term', 'help' => '', 'required' => true, 'options' => ['Spring 2027', 'Fall 2027']],
            ['id' => 'program', 'type' => 'select', 'label' => 'Program of interest', 'help' => '', 'required' => true, 'options' => ['Nursing', 'Business Administration', 'Computer Science', 'Welding Technology', 'Education', 'General Studies']],
            ['id' => 'student_type', 'type' => 'radio', 'label' => 'Student type', 'help' => '', 'required' => true, 'options' => ['First-time college student', 'Transfer student', 'Returning student']],
            ['id' => 'contact', 'type' => 'section', 'label' => 'Stay in touch', 'help' => '', 'required' => false, 'options' => []],
            ['id' => 'phone', 'type' => 'tel', 'label' => 'Phone number', 'help' => 'Optional for this sample form.', 'required' => false, 'options' => []],
            ['id' => 'interests', 'type' => 'textarea', 'label' => 'What would you like us to know?', 'help' => 'Interests, questions, or a preferred time to connect.', 'required' => false, 'options' => []],
        ]];
    }

    public static function isStarterForm(array $form): bool
    {
        return \App\Core\SampleData::matchesStarterForm($form, self::starterForm());
    }

    public static function starterInUse(): bool
    {
        if (\App\Core\FormUsage::starterUsed('admissions')) { return true; }
        require_once dirname(__DIR__) . '/Workflows/WorkflowLibrary.php';
        try {
            return in_array('general', array_column(\App\Modules\Workflows\WorkflowLibrary::all(), 'formId'), true);
        } catch (\RuntimeException) {
            return true;
        }
    }

    private static function initialRecords(array $demo, array $schema): array
    {
        if (!empty($_SESSION['sample_data_disabled'])) { return []; }
        $records = [];
        foreach ($demo['admissions'] as $index => $row) {
            $person = $demo['people'][$row['person']];
            $id = 'APP-' . (1001 + $index);
            $records[$id] = ['id' => $id, 'name' => $person['name'], 'email' => $person['email'], 'status' => $row['status'] === 'Missing documents' ? 'Draft' : 'Ready for review', 'updated' => 'Nov 6, 2026', 'revision' => 1, 'schema' => $schema, 'values' => ['term' => Lists::codeForLabel('terms', $person['term']), 'program' => Lists::codeForLabel('academic_programs', $person['program']), 'student_type' => Lists::codeForLabel('student_type', 'First-time college student'), 'phone' => '', 'interests' => '']];
        }
        return $records;
    }

    public static function forms(): array
    {
        $general = $_SESSION['application_demo']['schema'];
        return ($general === [] ? [] : ['general' => $general]) + ($_SESSION['application_demo']['forms'] ?? []);
    }

    public static function schema(string $formId = 'general'): array
    {
        $schema = self::forms()[$formId] ?? null;
        if ($schema === null) { throw new \RuntimeException('Admissions form not found.', 404); }
        return Lists::resolveSchema($schema);
    }

    public static function createForm(mixed $name): string
    {
        if (!is_string($name) || trim($name) === '' || strlen($name) > 120) { throw new ApplicationValidation(['Enter a form name of 120 characters or fewer.']); }
        if (count(self::forms()) >= 50) { throw new ApplicationValidation(['This demo supports up to 50 Admissions forms.']); }
        $id = 'form_' . bin2hex(random_bytes(8));
        $_SESSION['application_demo']['forms'][$id] = ['name' => trim($name), 'description' => '', 'firstStep' => 'Your details', 'revision' => 1, 'fields' => []];
        return $id;
    }
    public static function records(): array { return $_SESSION['application_demo']['records']; }
    public static function deleteForm(string $id, int $revision): void
    {
        $form = self::forms()[$id] ?? null;
        if ($form === null) { throw new \RuntimeException('Admissions form not found.', 404); }
        if ($form['revision'] !== $revision) { throw new \RuntimeException('This form changed. Reload before deleting.', 409); }
        if ($id === 'general') {
            if (!self::isStarterForm($form) || self::starterInUse()) {
                throw new \RuntimeException('Only an untouched example form without saved applications or workflows can be removed.', 422);
            }
            $_SESSION['application_demo']['schema'] = [];
            return;
        }
        if (\App\Core\FormUsage::used('admissions', $id)) { throw new \RuntimeException('This form has been used by an application and cannot be deleted.', 422); }
        unset($_SESSION['application_demo']['forms'][$id]);
    }
    public static function record(string $id): ?array { return self::records()[$id] ?? null; }

    public static function validateSchema(mixed $input): array
    {
        $text = static fn ($value, int $limit): bool => is_string($value) && strlen($value) <= $limit;
        if (!is_array($input) || !$text($input['name'] ?? null, 120) || trim($input['name']) === '' || !$text($input['description'] ?? null, 1000)
            || !is_array($input['fields'] ?? null) || !array_is_list($input['fields']) || count($input['fields']) > self::MAX_FIELDS) {
            throw new ApplicationValidation(['Give the form a name and keep it to ' . self::MAX_FIELDS . ' fields or fewer.']);
        }
        $firstStep = $input['firstStep'] ?? 'Your details';
        if (!$text($firstStep, 120) || trim($firstStep) === '') { throw new ApplicationValidation(['Give the first step a title (120 characters or fewer).']); }
        $fields = []; $ids = []; $stepCount = 1; $templateSlots=[];
        foreach ($input['fields'] as $field) {
            if (!is_array($field) || !is_string($field['listId'] ?? '') || strlen($field['listId'] ?? '') > 80) { throw new ApplicationValidation(['Choose a valid list source.']); }
            $linked = ($field['listId'] ?? '') !== '';
            if($linked && isset($field['listRevision']) && ($revisionList=Lists::get($field['listId']))!==null && (!is_int($field['listRevision']) || $field['listRevision']!==$revisionList['revision'])) {
                throw new \RuntimeException('A validation list changed while you were editing its choices. Reload the form editor before saving.',409);
            }
            if ($linked) { $field = Lists::resolveField($field); }
            if (!is_array($field) || !$text($field['id'] ?? null, 64) || !preg_match('/^[a-z][a-z0-9_]*$/', $field['id']) || isset($ids[$field['id']])
                || !is_string($field['type'] ?? null) || !isset(self::TYPES[$field['type']]) || !$text($field['label'] ?? null, 160) || trim($field['label']) === ''
                || !$text($field['help'] ?? null, 500) || !is_bool($field['required'] ?? null) || !is_array($field['options'] ?? null) || !array_is_list($field['options']) || count($field['options']) > ($linked ? Lists::choiceLimit(Lists::get($field['listId']) ?? []) : 50)) {
                throw new ApplicationValidation(['Each field needs a valid type, unique identity, and a label.']);
            }
            $options = []; $optionKeys = [];
            foreach ($field['options'] as $option) {
                if (!$text($option, 160) || trim($option) === '' || isset($optionKeys[trim($option)])) {
                    throw new ApplicationValidation(['Choices must be nonempty, unique, and no more than 160 characters each.']);
                }
                $options[] = trim($option);
                $optionKeys[trim($option)] = true;
            }
            $pendingApi = $linked && (Lists::get($field['listId'])['source'] ?? '') === 'api' && empty(Lists::get($field['listId'])['syncedAt']);
            if (in_array($field['type'], ['select', 'radio'], true) && $options === [] && !$pendingApi) {
                throw new ApplicationValidation(['Dropdown and single-choice fields need at least one choice.']);
            }
            $ids[$field['id']] = true;
            if ($field['type'] === 'step' && ++$stepCount > 10) { throw new ApplicationValidation(['Use no more than 10 steps in a form.']); }
            $normalized = ['id' => $field['id'], 'type' => $field['type'], 'label' => trim($field['label']), 'help' => trim($field['help']), 'required' => !in_array($field['type'], ['section', 'step'], true) && $field['required'], 'options' => in_array($field['type'], ['select', 'radio'], true) ? $options : []];
            if (isset($field['width'])) {
                if (!in_array($field['width'], ['full', 'half'], true)) { throw new ApplicationValidation(['Choose full or half width for a question.']); }
                $normalized['width'] = in_array($field['type'], ['section', 'step'], true) ? 'full' : $field['width'];
            }
            if (isset($field['searchable'])) {
                if (!is_bool($field['searchable'])) { throw new ApplicationValidation(['Choose a valid searchable dropdown setting.']); }
                $normalized['searchable'] = $field['type'] === 'select' && $field['searchable'];
            }
            if (isset($field['startRow'])) {
                if (!is_bool($field['startRow'])) { throw new ApplicationValidation(['Choose a valid row layout.']); }
                $normalized['startRow'] = !in_array($field['type'], ['section','step'], true) && $field['startRow'];
            }
            if (isset($field['outsideFieldGroup'])) {
                if (!is_bool($field['outsideFieldGroup'])) { throw new ApplicationValidation(['Choose a valid field group layout.']); }
                if ($field['outsideFieldGroup']) { $normalized['outsideFieldGroup'] = true; }
            }
            if (isset($field['branching'])) {
                if (!is_bool($field['branching'])) { throw new ApplicationValidation(['Choose a valid branching question setting.']); }
                $normalized['branching'] = in_array($field['type'], ['radio','checkbox'], true) && $field['branching'];
            }
            if (isset($field['choiceOrder'])) {
                if (!in_array($field['choiceOrder'], ['code', 'label', 'startOn'], true)) { throw new ApplicationValidation(['Choose a valid choice order.']); }
                $normalized['choiceOrder'] = $field['choiceOrder'];
            }
            if(array_key_exists('excludedChoices',$field)) {
                $excluded=Lists::excludedChoices($field['excludedChoices']);
                if(!$linked && $excluded!==[])throw new ApplicationValidation(['Custom choice hiding is available only for questions using a shared validation list.']);
                if($excluded!==[])$normalized['excludedChoices']=$excluded;
            }
            if ($linked) { $normalized['listId'] = $field['listId']; $normalized = Lists::resolveField($normalized); }
            if (isset($field['showWhen'])) { $normalized['showWhen'] = $field['showWhen']; }
            if(array_key_exists('postalLookup',$field))$normalized['postalLookup']=$field['postalLookup'];
            if(isset($field['fieldTemplate'])) {
                $normalized['fieldTemplate']=\App\Core\FormFieldGroups::normalize($field['fieldTemplate'],$normalized);
                $slotKey=$normalized['fieldTemplate']['group'].'.'.$normalized['fieldTemplate']['slot'];
                if(isset($templateSlots[$slotKey]))throw new ApplicationValidation(['This field group already contains that question.']);
                $templateSlots[$slotKey]=true;
            }
            $fields[] = $normalized;
        }
        foreach($fields as $field)if(!isset($field['fieldTemplate']))foreach(\App\Core\FormFieldGroups::definitions() as $group=>$definition)foreach($definition['slots'] as $slot=>$item)if($field['id']===$item['legacyId']&&isset($templateSlots[$group.'.'.$slot]))throw new ApplicationValidation(['This form already contains '.$item['label'].' for that field group.']);
        $fields = \App\Core\FormBranching::normalize($fields);
        require_once dirname(__DIR__).'/ApiConfig/PostalLookup.php';
        \App\Modules\ApiConfig\PostalLookup::validateBindings($fields);
        $result = ['name' => trim($input['name']), 'description' => trim($input['description']), 'firstStep' => trim($firstStep), 'fields' => $fields];
        if (isset($input['fieldMapping'])) { $result['fieldMapping'] = FormMappings::normalize($input['fieldMapping']); }
        return $result;
    }

    public static function saveSchema(mixed $input, int $revision, string $formId = 'general'): array
    {
        if ($revision !== self::schema($formId)['revision']) {
            throw new \RuntimeException('This form changed in another tab. Reload before saving again.', 409);
        }
        if (is_array($input) && !isset($input['fieldMapping']) && isset(self::forms()[$formId]['fieldMapping'])) { $input['fieldMapping'] = self::forms()[$formId]['fieldMapping']; }
        $schema = self::validateSchema($input);
        $coreFieldText = array_key_exists('coreFieldText', $input)
            ? DemoApplicantProfile::validateFieldText($input['coreFieldText'])
            : (self::forms()[$formId]['coreFieldText'] ?? []);
        if ($coreFieldText !== []) { $schema['coreFieldText'] = $coreFieldText; }
        $hiddenCoreFields = array_key_exists('hiddenCoreFields', $input)
            ? DemoApplicantProfile::validateHiddenFields($input['hiddenCoreFields'])
            : (self::forms()[$formId]['hiddenCoreFields'] ?? []);
        if ($hiddenCoreFields !== []) { $schema['hiddenCoreFields'] = $hiddenCoreFields; }
        Lists::assertNewReferencesAllowed($schema,self::forms()[$formId]);
        if(array_filter($schema['fields'],static fn($f)=>isset($f['fieldTemplate']))) {
            $suggested=FormMappings::suggestions($schema,'admissions');
            $schema['fieldMapping'] ??= $suggested;
            foreach($schema['fields'] as $field)if(isset($field['fieldTemplate'],$suggested['rows'][$field['id']])&&!isset($schema['fieldMapping']['rows'][$field['id']]))$schema['fieldMapping']['rows'][$field['id']]=$suggested['rows'][$field['id']];
        }
        $schema['revision'] = $revision + 1;
        if ($formId === 'general') { $_SESSION['application_demo']['schema'] = Lists::definitionSchema($schema); }
        else { $_SESSION['application_demo']['forms'][$formId] = Lists::definitionSchema($schema); }
        return $schema;
    }

    public static function validateAnswers(array $schema, mixed $input, bool $ready): array
    {
        if (!is_array($input)) { throw new ApplicationValidation(['Application answers are invalid.']); }
        $errors = []; $answers = [];
        $visible = \App\Core\FormBranching::visibility($schema['fields'], $input);
        foreach ($schema['fields'] as $field) {
            if (in_array($field['type'], ['section', 'step'], true)) { continue; }
            if (empty($visible[$field['id']])) { $answers[$field['id']] = ''; continue; }
            $value = $input[$field['id']] ?? '';
            if (!is_string($value) || strlen($value) > 4000) { $errors[] = $field['label'] . ': use a text value of 4,000 characters or fewer.'; continue; }
            $value = trim($value);
            if ($ready && $field['required'] && $value === '') { $errors[] = $field['label'] . ' is required for review.'; }
            if ($value !== '') {
                $valid = match ($field['type']) {
                    'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
                    'select', 'radio' => in_array($value, $field['options'], true),
                    'checkbox' => $value === '1',
                    'number' => is_numeric($value) && is_finite((float) $value),
                    'date' => preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1 && (\DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null)?->format('Y-m-d') === $value,
                    default => true,
                };
                if (!$valid) { $errors[] = $field['label'] . ': enter a valid value.'; }
            }
            $answers[$field['id']] = $value;
        }
        if ($errors !== []) { throw new ApplicationValidation($errors); }
        return $answers;
    }

    public static function saveApplication(string $id, array $input): string
    {
        $existing = $id === '' ? null : self::record($id);
        if ($id !== '' && $existing === null) { throw new \RuntimeException('Application not found.', 404); }
        $formId = $existing['form_id'] ?? ($existing !== null ? 'general' : ($input['form_id'] ?? 'general'));
        if (!is_string($formId)) { throw new ApplicationValidation(['Choose an Admissions form.']); }
        if ($existing !== null && isset($input['form_id']) && $input['form_id'] !== $formId) { throw new ApplicationValidation(['An application cannot switch forms.']); }
        if ((int) ($input['revision'] ?? 0) !== ($existing['revision'] ?? self::schema($formId)['revision'])) {
            throw new \RuntimeException('The application or form changed in another tab. Reload before saving.', 409);
        }
        $schema = $existing['schema'] ?? self::schema($formId);
        $structuredName = array_key_exists('applicant_first_name', $input) || array_key_exists('applicant_last_name', $input);
        $firstName = $input['applicant_first_name'] ?? ''; $lastName = $input['applicant_last_name'] ?? '';
        $name = $structuredName && is_string($firstName) && is_string($lastName) ? trim(trim($firstName) . ' ' . trim($lastName)) : ($input['applicant_name'] ?? '');
        $email = $input['applicant_email'] ?? '';
        $optionalNames = DemoApplicantProfile::optionalNames($existing ?? []);
        $legacyNames = is_array($input['answers'] ?? null) ? $input['answers'] : [];
        $middleHidden = DemoApplicantProfile::isCoreHidden($schema, 'core_middle_name');
        $suffixHidden = DemoApplicantProfile::isCoreHidden($schema, 'core_suffix');
        $middleName = $middleHidden ? $optionalNames['middle_name'] : ($input['applicant_middle_name'] ?? $legacyNames['middle_name'] ?? $optionalNames['middle_name']);
        $suffix = $suffixHidden ? $optionalNames['suffix'] : ($input['applicant_suffix'] ?? $legacyNames['name_suffix'] ?? $optionalNames['suffix']);
        $status = $input['status'] ?? '';
        $errors = [];
        if (!is_string($middleName) || strlen($middleName) > 100 || !is_string($suffix) || strlen($suffix) > 100) { $errors[] = 'Use text middle names and suffixes of 100 characters or fewer each.'; }
        if (!is_string($name) || strlen($name) > ($structuredName ? 201 : 160) || trim($name) === '') { $errors[] = 'Enter an applicant name within the field limits.'; }
        if ($structuredName && (!is_string($firstName) || !is_string($lastName) || strlen($firstName) > 100 || strlen($lastName) > 100)) { $errors[] = 'Use text legal names of 100 characters or fewer each.'; }
        if ($structuredName && $status === 'Ready for review' && (!is_string($firstName) || !is_string($lastName) || trim($firstName) === '' || trim($lastName) === '')) { $errors[] = 'Legal first and last names are required for review.'; }
        if (!is_string($email) || strlen($email) > 254 || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)) { $errors[] = 'Enter a valid applicant email.'; }
        if (!in_array($status, ['Draft', 'Ready for review'], true)) { $errors[] = 'Choose Draft or Ready for review.'; }
        if ($status === 'Ready for review' && $email === '') { $errors[] = 'Applicant email is required for review.'; }
        $answerInput = $input['answers'] ?? [];
        // Older snapshots keep their original answer keys as well as the core identity values.
        if (is_array($answerInput)) {
            foreach ($schema['fields'] as $field) {
                if (!DemoApplicantProfile::isOptionalNameField($field)) { continue; }
                $middle = $field['id'] === 'middle_name';
                $coreKey = $middle ? 'applicant_middle_name' : 'applicant_suffix';
                if ($middle ? $middleHidden : $suffixHidden) {
                    $answerInput[$field['id']] = $existing['values'][$field['id']] ?? '';
                } elseif (array_key_exists($coreKey, $input)) {
                    $answerInput[$field['id']] = $input[$coreKey];
                }
            }
        }
        try { $answers = self::validateAnswers($schema, $answerInput, $status === 'Ready for review'); }
        catch (ApplicationValidation $error) { $errors = array_merge($errors, $error->errors); }
        if ($errors !== []) { throw new ApplicationValidation($errors); }
        if ($existing === null && count(self::records()) >= 100) { throw new ApplicationValidation(['This sample workspace is limited to 100 applications.']); }
        if ($existing !== null) { Lists::rememberUsage($existing['schema'], $existing['values']); }
        Lists::rememberUsage($schema, $answers);
        $id = $existing['id'] ?? 'APP-' . strtoupper(bin2hex(random_bytes(4)));
        $names = $structuredName ? ['first_name' => trim($firstName), 'last_name' => trim($lastName)] : DemoApplicantProfile::names(['name' => $name]);
        $record = ['id' => $id, 'name' => trim($name), 'first_name' => $names['first_name'], 'last_name' => $names['last_name'], 'email' => trim($email), 'status' => $status, 'updated' => 'Just now', 'revision' => ($existing['revision'] ?? 0) + 1, 'schema' => $schema, 'values' => $answers,'form_id'=>$formId,'middle_name'=>trim($middleName),'suffix'=>trim($suffix)];
        require_once dirname(__DIR__).'/Workflows/WorkflowLibrary.php';
        if($status==='Ready for review')$record=\App\Modules\Workflows\WorkflowLibrary::onReady($record,$existing);
        elseif(isset($existing['workflow']))$record['workflow']=$existing['workflow'];
        $_SESSION['application_demo']['records'][$id]=$record;
        \App\Core\FormUsage::remember('admissions', $formId);
        return $id;
    }

    public static function receiveWorkflowItem(string $id,string $key,int $revision,bool $received): void
    {
        $record=self::record($id);
        if(!$record)throw new \RuntimeException('Application not found.',404);
        if($record['revision']!==$revision)throw new \RuntimeException('The application changed. Reload before updating its checklist.',409);
        if(!isset($record['workflow']['requirements'][$key]))throw new ApplicationValidation(['This supplemental item is no longer on the checklist.']);
        $record['workflow']['requirements'][$key]['received']=$received;
        $record['workflow']['requirements'][$key]['receivedAt']=gmdate('c');
        $record['workflow']['requirements'][$key]['receivedBy']=\App\Core\StaffAuth::user()['id']??'local-preview';
        $record['revision']++;$record['updated']='Just now';$_SESSION['application_demo']['records'][$id]=$record;
    }
}
