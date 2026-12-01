<?php
$employmentTabs=['employment'=>'Overview','employment-students'=>'Student Outcomes','employment-records'=>'Employment Records','employment-surveys'=>'Outcome Surveys','employment-reporting'=>'Reporting','employment-config'=>'Configuration'];
?>
<div class="page-head"><div><p class="eyebrow">CAREER SERVICES</p><h1>Employment Outcomes</h1><p class="muted intro">Track employment outcomes across campus initiatives.</p></div><span class="preview-label">Foundation</span></div>
<nav class="form-mapping-tabs employment-tabs" aria-label="Employment Outcomes"><?php foreach($employmentTabs as $route=>$label): if(!$canView($route)) continue; ?><a href="<?= e(page_url($route)) ?>" <?= $page===$route ? 'aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
<?php if($page==='employment'): ?>
<div class="notice">Employment data storage and collection workflows are not connected yet. No student or employer data has been created. Grant definitions will be configured when reporting requirements are available.</div>
<section class="stat-grid overview-stats" aria-label="Employment overview">
<?php foreach(['Students Tracked','Employed Students','Employment Rate','Pending Follow-ups','Survey Response Rate'] as $metric): ?><div class="card stat"><span class="stat-label"><?= e($metric) ?></span><div class="stat-value">&mdash;</div><p class="muted small"><?= str_contains($metric,'Rate') ? 'Reporting definition pending' : 'Data source not connected' ?></p></div><?php endforeach; ?>
</section>
<?php $summaryArea='Employment Outcomes';require dirname(__DIR__,3).'/templates/module-work-summary.php'; ?>
<?php else:
$employmentMessages=[
'employment-students'=>['Student Outcomes','Outcomes will link to existing CRM people after identity storage is connected. No separate student roster is created.'],
'employment-records'=>['Employment Records','The schema supports multiple jobs and employers, collection dates, event dates, verification and retained history. Record entry is not available in this foundation.'],
'employment-surveys'=>['Outcome Surveys','Create and preview survey form definitions using Employment forms. Linking surveys to people and reporting initiatives, collecting repeated responses, and survey delivery are not connected yet.'],
'employment-reporting'=>['Reporting','A reporting view is defined in the migration. Rates, denominators, reporting periods and grant rules await approved definitions. No export or rate calculation is active.'],
'employment-config'=>['Configuration','Employment reference lists will use the shared Validation Lists editor and its existing ownership rules. Module access uses Employment Outcomes and Employment Outcomes Admin roles. Academic data integration is reserved for a future centralized provider; no Ethos endpoints are assumed.']];
[$sectionTitle,$sectionDescription]=$employmentMessages[$page]; ?>
<section class="card employment-empty"><h2><?= e($sectionTitle) ?></h2><p class="muted"><?= e($sectionDescription) ?></p><?php if($page==='employment-surveys' && $canView('employment-forms')): ?><p><a class="btn" href="<?= e(page_url('employment-forms')) ?>">Manage Employment forms</a></p><?php else: ?><p class="muted small">Ready for the next implementation phase.</p><?php endif; ?></section>
<?php endif; ?>
