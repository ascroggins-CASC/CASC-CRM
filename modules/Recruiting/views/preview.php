<?php
$schema = \App\Modules\Recruiting\DemoRecruitmentForms::schema($id ?: 'general');
$previewBack = 'recruitment-forms';
$previewCore = \App\Modules\Recruiting\DemoRecruitmentForms::coreFields();
require dirname(__DIR__, 3) . '/templates/form-preview.php';
