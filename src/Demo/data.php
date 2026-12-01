<?php
declare(strict_types=1);

// Entirely fictional records, used only to demonstrate staff workflows.
return [
    'people' => [
        'P1001' => ['name' => 'Avery Morgan', 'email' => 'avery.morgan@example.com', 'school' => 'Pine Valley High School', 'program' => 'Nursing', 'term' => 'Fall 2027', 'owner' => 'Jamie Reed', 'stage' => 'Applicant', 'note' => 'Interested in the nursing pathway. Requested a campus tour before choosing a start term.'],
        'P1002' => ['name' => 'Jordan Ellis', 'email' => 'jordan.ellis@example.com', 'school' => 'Cedar Ridge High School', 'program' => 'Business Administration', 'term' => 'Fall 2027', 'owner' => 'Jamie Reed', 'stage' => 'Applicant', 'note' => 'Asked about business transfer pathways and scholarship deadlines.'],
        'P1003' => ['name' => 'Riley Parker', 'email' => 'riley.parker@example.com', 'school' => 'Oak Creek High School', 'program' => 'Computer Science', 'term' => 'Fall 2027', 'owner' => 'Taylor Brooks', 'stage' => 'Admitted', 'note' => 'Interested in software development and student organizations.'],
        'P1004' => ['name' => 'Casey Bennett', 'email' => 'casey.bennett@example.com', 'school' => 'Pine Valley High School', 'program' => 'Welding Technology', 'term' => 'Fall 2027', 'owner' => 'Jamie Reed', 'stage' => 'Prospect', 'note' => 'Met at a school visit. Would like to see the welding lab during Preview Day.'],
        'P1005' => ['name' => 'Quinn Hayes', 'email' => 'quinn.hayes@example.com', 'school' => 'Cedar Ridge High School', 'program' => 'Education', 'term' => 'Fall 2027', 'owner' => 'Taylor Brooks', 'stage' => 'Applicant', 'note' => 'Exploring elementary education and campus leadership opportunities.'],
        'P1006' => ['name' => 'Drew Collins', 'email' => 'drew.collins@example.com', 'school' => 'Oak Creek High School', 'program' => 'General Studies', 'term' => 'Spring 2027', 'owner' => 'Jamie Reed', 'stage' => 'Applicant', 'note' => 'Returning to college. Prefers afternoon appointments.'],
    ],
    'admissions' => [
        ['person' => 'P1001', 'status' => 'Missing documents', 'missing' => 'High school transcript', 'updated' => 'Nov 6, 2026'],
        ['person' => 'P1002', 'status' => 'Ready for review', 'missing' => 'None', 'updated' => 'Nov 6, 2026'],
        ['person' => 'P1003', 'status' => 'Admitted', 'missing' => 'None', 'updated' => 'Nov 5, 2026'],
        ['person' => 'P1005', 'status' => 'Missing documents', 'missing' => 'Residency documentation', 'updated' => 'Nov 5, 2026'],
        ['person' => 'P1006', 'status' => 'Ready for review', 'missing' => 'None', 'updated' => 'Nov 4, 2026'],
    ],
    'scholarships' => [
        ['person' => 'P1001', 'fund' => 'Campus Opportunity Scholarship', 'status' => 'Needs review', 'amount' => 1000, 'next' => 'Review personal statement'],
        ['person' => 'P1002', 'fund' => 'Community Leadership Award', 'status' => 'Missing documents', 'amount' => 1500, 'next' => 'Request recommendation letter'],
        ['person' => 'P1003', 'fund' => 'STEM Scholars Award', 'status' => 'Ready to award', 'amount' => 2000, 'next' => 'Confirm award recommendation'],
        ['person' => 'P1005', 'fund' => 'Campus Opportunity Scholarship', 'status' => 'Needs review', 'amount' => 1000, 'next' => 'Review eligibility checklist'],
    ],
    'tasks' => [
        ['person' => 'P1001', 'title' => 'Follow up on missing transcript', 'area' => 'Admissions', 'due' => 'Nov 5', 'status' => 'Overdue', 'owner' => 'Jamie Reed'],
        ['person' => 'P1002', 'title' => 'Review completed application', 'area' => 'Admissions', 'due' => 'Nov 6', 'status' => 'Today', 'owner' => 'Jamie Reed'],
        ['person' => 'P1002', 'title' => 'Request recommendation letter', 'area' => 'Scholarships', 'due' => 'Nov 6', 'status' => 'Today', 'owner' => 'Jamie Reed'],
        ['person' => 'P1004', 'title' => 'Confirm Preview Day visit', 'area' => 'Recruitment', 'due' => 'Nov 6', 'status' => 'Today', 'owner' => 'Jamie Reed'],
        ['person' => 'P1006', 'title' => 'Schedule admissions appointment', 'area' => 'Admissions', 'due' => 'Nov 9', 'status' => 'Upcoming', 'owner' => 'Jamie Reed'],
        ['person' => 'P1001', 'title' => 'Review scholarship personal statement', 'area' => 'Scholarships', 'due' => 'Nov 6', 'status' => 'Today', 'owner' => 'Jamie Reed'],
        ['person' => 'P1003', 'title' => 'Confirm STEM award recommendation', 'area' => 'Scholarships', 'due' => 'Nov 9', 'status' => 'Upcoming', 'owner' => 'Jamie Reed'],
        ['person' => 'P1001', 'title' => 'Confirm campus tour program interests', 'area' => 'Recruitment', 'due' => 'Nov 6', 'status' => 'Today', 'owner' => 'Jamie Reed'],
        ['person' => 'P1005', 'title' => 'Prepare Preview Day welcome list', 'area' => 'Recruitment', 'due' => 'Nov 9', 'status' => 'Upcoming', 'owner' => 'Jamie Reed'],
    ],
    'events' => [
        'E101' => ['name' => 'Fall Campus Preview Day', 'type' => 'Campus event', 'date' => 'Nov 12, 2026', 'day' => '12', 'month' => 'NOV', 'time' => '9:00 AM – 12:00 PM', 'location' => 'Student Center', 'owner' => 'Jamie Reed', 'capacity' => 40, 'description' => 'Welcome prospective students for campus tours, program introductions, and a conversation with admissions staff.', 'registrations' => ['P1001', 'P1002', 'P1004', 'P1005'], 'checked' => []],
        'E102' => ['name' => 'Pine Valley School Visit', 'type' => 'School visit', 'date' => 'Nov 17, 2026', 'day' => '17', 'month' => 'NOV', 'time' => '10:00 AM – 11:30 AM', 'location' => 'Pine Valley High School', 'owner' => 'Taylor Brooks', 'capacity' => 20, 'description' => 'Meet interested students and introduce available programs, application steps, and scholarship opportunities.', 'registrations' => ['P1004', 'P1001'], 'checked' => []],
        'E103' => ['name' => 'Scholarship Help Session', 'type' => 'Workshop', 'date' => 'Nov 19, 2026', 'day' => '19', 'month' => 'NOV', 'time' => '2:00 PM – 3:00 PM', 'location' => 'Student Center · Room 104', 'owner' => 'Jamie Reed', 'capacity' => 15, 'description' => 'Help students prepare scholarship materials and understand the review process.', 'registrations' => ['P1002', 'P1003', 'P1005'], 'checked' => []],
    ],
    'activity' => [
        ['person' => 'P1001', 'title' => 'Transcript follow-up assigned', 'area' => 'Admissions', 'time' => 'Nov 6 · 10:20 AM'],
        ['person' => 'P1002', 'title' => 'Application ready for review', 'area' => 'Admissions', 'time' => 'Nov 6 · 9:45 AM'],
        ['person' => 'P1003', 'title' => 'STEM scholarship review completed', 'area' => 'Scholarships', 'time' => 'Nov 5 · 3:15 PM'],
        ['person' => 'P1004', 'title' => 'Registered for Campus Preview Day', 'area' => 'Recruitment', 'time' => 'Nov 5 · 1:10 PM'],
    ],
];
