<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoProspectLink.php';
require dirname(__DIR__) . '/src/Core/WorkspaceAccess.php';
use App\Modules\Recruiting\DemoRecruitment as Recruitment;
use App\Modules\Recruiting\ProspectMatcher as Matcher;
use App\Modules\Recruiting\DemoProspectLink as Link;
use App\Modules\Applications\ApplicationValidation;
use App\Core\WorkspaceAccess;
$expect = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function (callable $action, int $code = 0) use ($expect): void {
    try { $action(); } catch (RuntimeException $error) { $expect($code === 0 || $error->getCode() === $code, 'Wrong rejection status'); return; }
    throw new RuntimeException('Invalid change was accepted');
};
$_SESSION = [];
$input = ['first_name' => 'Test', 'last_name' => 'Prospect', 'date_of_birth' => '2005-04-12', 'email' => 'test.prospect@example.com',
    'phone' => '', 'subject' => 'Program question', 'message' => 'Tell me about nursing.', 'contact_preference' => 'Email'];
$inquiryId = Recruitment::record($input);
$inquiry = Recruitment::inquiry($inquiryId);
$id = $inquiry['prospect_id'];
$expect(Recruitment::prospect($id)['account_id'] === null, 'Inquiry created an account link');
$expect(!isset($_SESSION['application_demo']), 'Inquiry created an application session');
$before = Recruitment::prospects();
$secondId = Recruitment::record(['prospect_id' => $id] + $input);
$expect(Recruitment::prospects() === $before, 'Repeat inquiry duplicated or edited prospect');
Recruitment::update($inquiryId, ['revision' => '1', 'status' => 'Contacted', 'assigned_to' => 'Recruiter', 'notes' => 'Followed up']);
$reject(fn () => Recruitment::update($inquiryId, ['revision' => '1', 'status' => 'Closed', 'assigned_to' => '', 'notes' => '']), 409);
$expect(Recruitment::inquiry($inquiryId)['status'] === 'Contacted', 'Stale update changed status');
foreach (['2005-02-30', "2005-04\0-12", '2999-01-01'] as $date) { $reject(fn () => Recruitment::record(array_replace($input, ['date_of_birth' => $date]))); }
$reject(fn () => Recruitment::record(array_replace($input, ['contact_preference' => 'Phone'])));
$identity = $input + ['email_verified' => true];
$expect(Matcher::candidates($identity) === [$id], 'Exact match missing');
$expect(Matcher::candidates(array_replace($identity, ['first_name' => ' TEST ', 'email' => ' TEST.PROSPECT@EXAMPLE.COM '])) === [$id], 'Name/email normalization failed');
foreach (['email_verified' => false, 'last_name' => 'Other', 'email' => 'other@example.com', 'date_of_birth' => '2005-04-13'] as $key => $value) {
    $expect(Matcher::candidates(array_replace($identity, [$key => $value])) === [], 'Partial or unverified identity matched');
}
$expect(Matcher::candidates(array_replace($identity, ['date_of_birth' => "2005-04-12\0"])) === [], 'Malformed birthdate matched');
$expect(Matcher::confirm($identity, 'DEMO-TEST', false) === null, 'Linked without confirmation');
Link::begin($input); $pending = Link::pending();
$expect($pending !== null && Recruitment::prospect($id)['account_id'] === null, 'Match linked before confirmation');
$reject(fn () => Link::decide(['nonce' => 'wrong', 'decision' => 'yes']), 409);
Link::decide(['nonce' => $pending['nonce'], 'decision' => 'no']);
$expect(Recruitment::prospect($id)['account_id'] === null, 'Decline linked prospect');
Link::begin($input); $pending = Link::pending();
$_SESSION['prospect_link_preview']['expires'] = time() - 1;
$reject(fn () => Link::decide(['nonce' => $pending['nonce'], 'decision' => 'yes']), 409);
Link::begin($input); $pending = Link::pending();
$duplicateId = Recruitment::inquiry(Recruitment::record($input))['prospect_id'];
$expect(count(Matcher::candidates($identity)) === 2, 'Duplicate records silently merged');
Link::decide(['nonce' => $pending['nonce'], 'decision' => 'yes']);
$expect(Recruitment::prospect($id)['account_id'] === null && $_SESSION['prospect_link_result'] === 'changed', 'Stale candidate linked');
Link::begin($input);
$expect(Link::pending() === null && $_SESSION['prospect_link_result'] === 'ambiguous', 'Ambiguous match offered confirmation');
$_SESSION['recruitment_demo']['prospects'][$duplicateId]['email'] = 'different@example.com';
Link::begin($input); $pending = Link::pending();
Link::decide(['nonce' => $pending['nonce'], 'decision' => 'yes']);
$expect(Recruitment::prospect($id)['account_id'] === $pending['account_id'], 'Confirmation did not link');
$expect(Recruitment::inquiry($inquiryId)['prospect_id'] === $id && Recruitment::inquiry($secondId)['prospect_id'] === $id, 'History lost after linking');
$expect(Matcher::confirm($identity, 'DEMO-OTHER', true) === null, 'Existing link overwritten');
$reject(fn () => Link::decide(['nonce' => $pending['nonce'], 'decision' => 'yes']), 409);
Link::begin($input); $expect(Link::pending() === null, 'Already linked prospect offered again');
$data = require dirname(__DIR__) . '/src/Demo/data.php';
$recruitment = Recruitment::workspace(WorkspaceAccess::scope($data, 'recruitment'), 'recruitment');
foreach (array_keys($recruitment['people']) as $personId) { $expect(str_starts_with($personId, 'PR-'), 'Applicant leaked into Recruitment'); }
foreach (['admissions', 'scholarships'] as $role) {
    $scoped = WorkspaceAccess::scope($data, $role);
    $expect(!isset($scoped['people'][$id]), 'Prospect leaked into another department');
    $expect(!WorkspaceAccess::allows($role, 'inquiry-new') && !WorkspaceAccess::allows($role, 'prospect-link-preview'), 'Other department can change prospects');
}
echo "Recruitment intake, follow-up, matching, confirmation, history, and isolation passed.\n";
