<?php
$formNavigation=[
    ['Form Editor','form-editor','form-editor',['form-editor','application-forms','application-form','application-form-preview','recruitment-forms','recruitment-form','recruitment-form-preview','scholarship-forms','scholarship-form','scholarship-form-preview','employment-forms','employment-form','employment-form-preview']],
    ['Events','recruiting-events','recruiting-events',['recruiting-events','event-edit','event']],
    ['Workflows','admissions-workflows','admissions-workflows',['admissions-workflows','admissions-workflow']],
    ['Field groups','field-groups','field-groups',['field-groups','field-group','field-group-preview']],
    ['Validation lists','validation-lists','validation-lists',['validation-lists','validation-list-edit']],
];
$formNavigation=array_values(array_filter($formNavigation,static fn($item)=>$canView($item[2])));
if($formNavigation || $canView('recruiting-events')):
?>
<nav class="nav configuration-nav" aria-label="Configuration">
<span class="nav-caption">CONFIGURATION</span>
<?php foreach($formNavigation as [$label,$destination,$permission,$activePages]): $active=in_array($page,$activePages,true); ?>
<a class="nav-link<?= $active?' is-active':'' ?>" href="<?= e(page_url($destination)) ?>" <?= $active?'aria-current="page"':'' ?>><?= icon(in_array($destination,['field-groups','validation-lists'],true)?'list':($destination==='recruiting-events'?'recruiting':'edit')) ?><span><?= e($label) ?></span></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
