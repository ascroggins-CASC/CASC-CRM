<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recruitment events</title>
    <link rel="stylesheet" href="static/css/app.css">
    <link rel="stylesheet" href="static/css/crm.css">
    <style><?= \App\Modules\Theme\ThemeSettings::css() ?></style>
</head>
<body>
<main class="applicant-entry">
    <a href="./visit.php">Recruitment events</a>
    <section class="card applicant-event">
        <h1><?= e($event['name'] ?? 'Register for a recruitment event') ?></h1>
        <?php if ($event === null): ?>
            <p>Choose an upcoming event. You can register without an applicant account.</p>
            <ul><?php foreach ($events as $eventId => $listing): ?><li><a href="./visit.php?event=<?= e(rawurlencode($eventId)) ?>"><?= e($listing['name']) ?></a> · <?= e($listing['date']) ?></li><?php endforeach; ?></ul>
            <?php if ($events === []): ?><p>No upcoming events are available.</p><?php endif; ?>
        <?php else: ?>
            <p><?= e($event['date']) ?> · <?= e($event['time']) ?> · <?= e($event['location']) ?></p>
            <?php if (!empty($event['description'])): ?><p class="event-description"><?= e($event['description']) ?></p><?php endif; ?>
            <?php require __DIR__ . '/event-contact.php'; ?>
            <?php if ($confirmed): ?>
                <p class="application-success" role="status">Your preview registration was recorded.</p>
            <?php else: ?>
                <p>Use sample contact information for this local preview. No applicant account is needed.</p>
                <?php if ($errors !== []): ?><ul class="notice" role="alert"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
                <form method="post" action="./visit.php?event=<?= e(rawurlencode($id)) ?>" class="applicant-registration-grid">
                    <input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
                    <?php foreach (['first_name'=>['First name','text','given-name',100], 'last_name'=>['Last name','text','family-name',100], 'email'=>['Email address','email','email',254]] as $key => [$label,$type,$autocomplete,$limit]): ?>
                        <div class="field"><label for="visit-<?= e($key) ?>"><?= e($label) ?></label>
                        <input id="visit-<?= e($key) ?>" name="<?= e($key) ?>" type="<?= e($type) ?>" autocomplete="<?= e($autocomplete) ?>" maxlength="<?= $limit ?>" value="<?= e($value($key)) ?>" required></div>
                    <?php endforeach; ?>
                    <div class="applicant-registration-wide"><button type="submit" class="btn btn-primary">Register</button></div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <a href="./inquire.php">Send a recruitment inquiry</a>
</main>
</body>
</html>
