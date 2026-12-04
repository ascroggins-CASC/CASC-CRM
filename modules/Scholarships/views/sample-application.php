<?php
$applicantDetails = [
    'Legal name' => 'Elena June Navarro',
    'Preferred name' => 'Lena',
    'Email' => 'elena.navarro@example.test',
    'Phone' => '(202) 555-0147',
    'Date of birth' => 'August 14, 2008',
    'Mailing address' => '241 Juniper Way, Sampleton, OK 73000',
];
$education = [
    'Applicant type' => 'First-time college student',
    'High school' => 'Juniper Valley High School',
    'Graduation' => 'May 2027',
    'Cumulative GPA' => '3.82 / 4.00',
    'Entry term' => 'Fall 2027',
    'Program of interest' => 'Nursing, AAS',
    'Enrollment plans' => 'Full time',
    'First-generation student' => 'Yes',
];
$details = [
    'Scholarship' => 'Access and Opportunity Scholarship',
    'Application ID' => 'SAMPLE-SCH-001',
    'Submitted' => 'November 20, 2026',
    'Award cycle' => '2027–2028',
    'Proposed award' => '$1,500',
];
$materials = [
    'Unofficial high school transcript' => 'Received',
    'Counselor recommendation' => 'Received',
    'Community service summary' => 'Received',
    'Applicant certification' => 'Signed on November 20, 2026',
];
?>
<a class="back-link" href="<?= e(page_url('scholarships')) ?>">&larr; Scholarships</a>
<div class="page-head">
    <div><p class="eyebrow">SAMPLE SCHOLARSHIP APPLICATION</p><h1>Elena “Lena” Navarro</h1><p class="muted intro">Access and Opportunity Scholarship · 2027–2028</p></div>
    <?= badge('Needs review') ?>
</div>
<p class="notice" role="note">Fictional application for reviewing the Scholarships workflow. The status, award, and supporting materials are examples.</p>

<div class="admin-fields">
<?php foreach (['Application summary' => $details, 'Applicant information' => $applicantDetails, 'Education and enrollment' => $education, 'Supporting materials' => $materials] as $heading => $fields): ?>
    <section class="card admin-form-card">
        <h2><?= e($heading) ?></h2>
        <dl class="scholarship-sample-details">
            <?php foreach ($fields as $label => $answer): ?>
                <div><dt><?= e($label) ?></dt><dd><?= e($answer) ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </section>
<?php endforeach; ?>
</div>
<section class="card admin-form-card">
    <h2>Activities and service</h2>
    <dl class="scholarship-sample-details">
        <div><dt>Volunteer experience</dt><dd>Helped stock and pack food boxes for the Juniper Valley Food Pantry twice a month. Completed 74 service hours over two school years.</dd></div>
        <div><dt>Work experience</dt><dd>Works 12 hours per week at a grocery store and trains new cashiers.</dd></div>
        <div><dt>School activities</dt><dd>Science Club treasurer and peer tutor for introductory biology.</dd></div>
    </dl>
</section>
<section class="card admin-form-card">
    <h2>Written responses</h2>
    <div class="scholarship-sample-details">
        <div><h3>What are your education and career goals?</h3><p>I want to become a registered nurse and work in a rural clinic. When my grandmother needed regular follow-up care, I saw how much a nurse could do by explaining the next step in plain language. Tutoring classmates taught me to notice when someone needs a different explanation. I want to bring that patience to my nursing program and eventually to the patients I care for.</p></div>
        <div><h3>How would this scholarship help you?</h3><p>I’m saving part of each paycheck for tuition, but books and commuting will still stretch my budget. This award would help cover my first year’s supplies and transportation. It would also let me take fewer evening shifts during clinical rotations so I have time to prepare and keep up with my coursework.</p></div>
    </div>
</section>
