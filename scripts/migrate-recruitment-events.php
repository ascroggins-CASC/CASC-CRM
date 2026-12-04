<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require dirname(__DIR__) . '/modules/Recruiting/EventPlans.php';

try {
    $count = \App\Modules\Recruiting\EventPlans::importFileRecords();
    echo "Imported $count event plan(s). The original file was kept.\n";
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
