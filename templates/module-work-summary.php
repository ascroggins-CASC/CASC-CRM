<?php
$moduleTasks=array_values(array_filter($demo['tasks'],static fn($item)=>$item['area']===$summaryArea));
$moduleActivity=array_values(array_filter($demo['activity'],static fn($item)=>$item['area']===$summaryArea));
?>
<div class="workspace-grid module-work-summary">
<section class="card"><div class="card-head"><h2>Follow-ups</h2><span class="muted small"><?= count($moduleTasks) ?> open</span></div>
<?php foreach($moduleTasks as $task): ?><div class="department-queue-row"><div><strong><?= e($task['title']) ?></strong><?php if(isset($demo['people'][$task['person']])): ?><p class="muted small"><?= person_link($demo['people'][$task['person']],$task['person']) ?></p><?php endif; ?></div><?= badge($task['status']) ?></div><?php endforeach; ?>
<?php if(!$moduleTasks): ?><p class="record-detail muted">No follow-ups in this workspace yet.</p><?php endif; ?></section>
<section class="card"><div class="card-head"><h2>Recent activity</h2></div>
<?php foreach(array_slice($moduleActivity,0,5) as $activity): ?><div class="activity-row"><span class="activity-dot" aria-hidden="true"></span><div><p><?= e($activity['title']) ?></p><?php if(isset($demo['people'][$activity['person']])): ?><p class="muted small"><?= person_link($demo['people'][$activity['person']],$activity['person']) ?></p><?php endif; ?></div><span class="muted small activity-time"><?= e($activity['time']) ?></span></div><?php endforeach; ?>
<?php if(!$moduleActivity): ?><p class="record-detail muted">No recent activity in this workspace yet.</p><?php endif; ?></section>
</div>
