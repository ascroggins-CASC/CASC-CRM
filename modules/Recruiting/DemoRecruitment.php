<?php
declare(strict_types=1);

namespace App\Modules\Recruiting;

use App\Modules\Applications\ApplicationValidation;

/** Separate prospect/inquiry demo storage. Never creates an account or application. */
final class DemoRecruitment
{
    // Links only the original fictional event fixtures to separate prospect fixtures.
    public const EVENT_FIXTURE_IDS = ['P1001' => 'PR-1001', 'P1002' => 'PR-1002', 'P1003' => 'PR-1003', 'P1004' => 'PR-1004', 'P1005' => 'PR-1005'];
    public const STATUSES = ['New', 'In progress', 'Contacted', 'Closed'];

    public static function seed(): void
    {
        if (isset($_SESSION['recruitment_demo'])) { return; }
        if (!empty($_SESSION['sample_data_disabled'])) { $_SESSION['recruitment_demo'] = ['prospects'=>[], 'inquiries'=>[]]; return; }
        $prospects = [];
        foreach ([['PR-1001', 'Avery', 'Morgan', 'Nursing', 'Pine Valley High School'], ['PR-1002', 'Jordan', 'Ellis', 'Business Administration', 'Cedar Ridge High School'], ['PR-1003', 'Riley', 'Parker', 'Computer Science', 'Oak Creek High School'], ['PR-1004', 'Casey', 'Bennett', 'Welding Technology', 'Pine Valley High School'], ['PR-1005', 'Quinn', 'Hayes', 'Education', 'Cedar Ridge High School']] as [$id, $first, $last, $program, $school]) {
            $prospects[$id] = ['id' => $id, 'first_name' => $first, 'last_name' => $last, 'date_of_birth' => null, 'email' => strtolower($first . '.' . $last) . '@example.com', 'phone' => '', 'program_interest' => $program, 'school' => $school, 'account_id' => null];
        }
        $inquiries = [
            'INQ-1001' => ['id' => 'INQ-1001', 'prospect_id' => 'PR-1004', 'subject' => 'Visit the welding lab', 'message' => 'Could someone tell me about the welding program and help me schedule a visit?', 'contact_preference' => 'Email', 'status' => 'New', 'assigned_to' => 'Jamie Reed', 'notes' => '', 'revision' => 1, 'received' => 'Nov 6, 2026'],
            'INQ-1002' => ['id' => 'INQ-1002', 'prospect_id' => 'PR-1001', 'subject' => 'Questions about nursing', 'message' => 'I would like more information about nursing prerequisites and the next campus tour.', 'contact_preference' => 'Email', 'status' => 'In progress', 'assigned_to' => 'Taylor Brooks', 'notes' => 'Prepare program information before reaching out.', 'revision' => 1, 'received' => 'Nov 6, 2026'],
            'INQ-1003' => ['id' => 'INQ-1003', 'prospect_id' => 'PR-1002', 'subject' => 'Business transfer pathways', 'message' => 'Which universities can I transfer to after the business program?', 'contact_preference' => 'Email', 'status' => 'Contacted', 'assigned_to' => 'Jamie Reed', 'notes' => 'Sent sample follow-up information outside this demo.', 'revision' => 1, 'received' => 'Nov 5, 2026'],
        ];
        $_SESSION['recruitment_demo'] = compact('prospects', 'inquiries');
    }

    public static function prospects(): array { self::seed(); return $_SESSION['recruitment_demo']['prospects']; }
    public static function inquiries(): array { self::seed(); return $_SESSION['recruitment_demo']['inquiries']; }
    public static function prospect(string $id): ?array { return self::prospects()[$id] ?? null; }
    public static function inquiry(string $id): ?array { return self::inquiries()[$id] ?? null; }

    public static function record(array $input): string
    {
        $text = static fn (string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $prospectId = $text('prospect_id');
        $existing = $prospectId !== '' ? self::prospect($prospectId) : null;
        if ($prospectId !== '' && $existing === null) { throw new ApplicationValidation(['Choose an existing prospect.']); }
        $first = $text('first_name'); $last = $text('last_name'); $email = $text('email'); $phone = $text('phone'); $dob = $text('date_of_birth');
        $subject = $text('subject'); $message = $text('message'); $preference = $text('contact_preference');
        $errors = [];
        if (!$existing) {
            if ($first === '' || $last === '' || strlen($first) > 100 || strlen($last) > 100) { $errors[] = 'Enter first and last names (100 characters or fewer each).'; }
            if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid contact email.'; }
            if (strlen($phone) > 40 || strlen($text('program_interest')) > 160 || strlen($text('school')) > 160) { $errors[] = 'Keep contact and program details within the field limits.'; }
            if ($dob !== '' && (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $dob) || (\DateTimeImmutable::createFromFormat('!Y-m-d', $dob) ?: null)?->format('Y-m-d') !== $dob || $dob > date('Y-m-d'))) { $errors[] = 'Enter a valid date of birth that is not in the future, or leave it blank.'; }
        }
        if ($subject === '' || strlen($subject) > 160 || $message === '' || strlen($message) > 4000) { $errors[] = 'Enter a subject and a question (up to 4,000 characters).'; }
        if (!in_array($preference, ['Email', 'Phone'], true)) { $errors[] = 'Choose Email or Phone for follow-up.'; }
        if ($preference === 'Phone' && ($existing['phone'] ?? $phone) === '') { $errors[] = 'Provide a phone number for phone follow-up.'; }
        if (count(self::inquiries()) >= 100 || (!$existing && count(self::prospects()) >= 100)) { $errors[] = 'This demo supports up to 100 prospects and inquiries.'; }
        if ($errors !== []) { throw new ApplicationValidation($errors); }
        // No name/DOB deduplication: only an explicit existing prospect ID reuses a record.
        if (!$existing) {
            $prospectId = 'PR-' . strtoupper(bin2hex(random_bytes(5)));
            $_SESSION['recruitment_demo']['prospects'][$prospectId] = ['id' => $prospectId, 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $phone, 'date_of_birth' => $dob ?: null, 'program_interest' => $text('program_interest'), 'school' => $text('school'), 'account_id' => null];
        }
        $id = 'INQ-' . strtoupper(bin2hex(random_bytes(5)));
        $_SESSION['recruitment_demo']['inquiries'][$id] = ['id' => $id, 'prospect_id' => $prospectId, 'subject' => $subject, 'message' => $message, 'contact_preference' => $preference, 'status' => 'New', 'assigned_to' => '', 'notes' => '', 'revision' => 1, 'received' => 'Just now'];
        return $id;
    }

    public static function eventRegistrations(string $eventId): array
    {
        return array_values($_SESSION['recruitment_event_registrations'][$eventId] ?? []);
    }

    public static function registerEvent(string $eventId, array $event, array $input): void
    {
        $text = static fn (string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $first = $text('first_name');
        $last = $text('last_name');
        $email = strtolower($text('email'));
        if ($first === '' || $last === '' || strlen($first) > 100 || strlen($last) > 100
            || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || preg_match('/\A[^\p{Cc}]+\z/u', $first . $last) !== 1) {
            throw new ApplicationValidation(['Enter a first name, last name, and valid email address.']);
        }
        if (isset($_SESSION['recruitment_event_registrations'][$eventId][$email])) {
            return;
        }
        $count = count($event['registrations']) + count(self::eventRegistrations($eventId));
        if (isset($event['capacity']) && $count >= $event['capacity']) {
            throw new ApplicationValidation(['This event has reached capacity.']);
        }
        if (count(self::prospects()) >= 100) {
            throw new ApplicationValidation(['The local preview has reached its prospect limit.']);
        }
        $id = 'PR-' . strtoupper(bin2hex(random_bytes(5)));
        $_SESSION['recruitment_demo']['prospects'][$id] = [
            'id' => $id, 'first_name' => $first, 'last_name' => $last, 'email' => $email,
            'phone' => '', 'date_of_birth' => null, 'program_interest' => '', 'school' => '', 'account_id' => null,
        ];
        $_SESSION['recruitment_event_registrations'][$eventId][$email] = $id;
    }

    public static function update(string $id, array $input): void
    {
        $record = self::inquiry($id);
        if (!$record) { throw new \RuntimeException('Inquiry not found.', 404); }
        if (!is_string($input['revision'] ?? null) || !ctype_digit($input['revision']) || (int) $input['revision'] !== $record['revision']) { throw new \RuntimeException('This inquiry changed in another tab. Reload before saving.', 409); }
        if (!is_string($input['status'] ?? null) || !in_array($input['status'], self::STATUSES, true) || !is_string($input['assigned_to'] ?? null) || strlen($input['assigned_to']) > 100 || !is_string($input['notes'] ?? null) || strlen($input['notes']) > 4000) { throw new ApplicationValidation(['Choose a valid status and keep follow-up notes within 4,000 characters.']); }
        $record['status'] = $input['status']; $record['assigned_to'] = trim($input['assigned_to']); $record['notes'] = trim($input['notes']); $record['revision']++;
        $_SESSION['recruitment_demo']['inquiries'][$id] = $record;
    }

    /** Adapt old event fixtures for display only, without linking prospects to applicants. */
    public static function workspace(array $demo, string $role): array
    {
        $contacts = [];
        foreach (self::prospects() as $id => $p) { $contacts[$id] = ['name' => $p['first_name'] . ' ' . $p['last_name'], 'email' => $p['email'], 'school' => $p['school'], 'program' => $p['program_interest'], 'term' => 'Not selected', 'owner' => 'Recruitment office', 'stage' => 'Prospect']; }
        $demo['people'] = $role === 'recruitment' ? $contacts : $demo['people'] + $contacts;
        foreach ($demo['events'] as &$event) { $event['registrations'] = array_values(array_filter(array_map(static fn ($id) => self::EVENT_FIXTURE_IDS[$id] ?? null, $event['registrations']))); } unset($event);
        $demo['tasks'] = array_values(array_filter($demo['tasks'], static fn ($row) => $row['area'] !== 'Recruitment'));
        $demo['activity'] = array_values(array_filter($demo['activity'], static fn ($row) => $row['area'] !== 'Recruitment'));
        foreach (self::inquiries() as $inquiry) {
            if (in_array($inquiry['status'], ['New', 'In progress'], true)) { $demo['tasks'][] = ['person' => $inquiry['prospect_id'], 'title' => 'Follow up: ' . $inquiry['subject'], 'area' => 'Recruitment', 'due' => 'Next step', 'status' => $inquiry['status'], 'owner' => $inquiry['assigned_to']]; }
            $demo['activity'][] = ['person' => $inquiry['prospect_id'], 'title' => 'Inquiry received: ' . $inquiry['subject'], 'area' => 'Recruitment', 'time' => $inquiry['received']];
        }
        return $demo;
    }
}
