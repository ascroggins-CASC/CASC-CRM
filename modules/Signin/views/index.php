<?php
if ($applicantSigninSettings) {
    require_once dirname(__DIR__) . '/ApplicantRegistrationForm.php';
    require __DIR__ . ($registrationEditorRequested ? '/applicant-registration-editor.php' : '/applicant-editor.php');
} else {
    require __DIR__ . '/google-settings.php';
}
