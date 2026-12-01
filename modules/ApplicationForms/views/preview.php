<?php
$schema = \App\Modules\Applications\DemoApplications::schema($id ?: 'general');
$schema = \App\Modules\Applications\DemoApplicantProfile::withoutOptionalNameFields($schema);
$previewBack = 'application-forms';
$previewCore = \App\Modules\Applications\DemoApplicantProfile::visibleCoreFields($schema);
require dirname(__DIR__, 3) . '/templates/form-preview.php';
