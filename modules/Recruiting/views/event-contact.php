<?php
$contactEmail = $event['contactEmail'] ?? '';
$contactPhone = $event['contactPhone'] ?? '';
$flyer = \App\Modules\Recruiting\EventPlans::flyerSource($event);
?>
<?php if ($contactEmail !== '' || $contactPhone !== ''): ?>
    <div class="event-contact">
        <h2>Contact for questions</h2>
        <?php if ($contactEmail !== ''): ?>
            <a href="mailto:<?= e(str_replace('%40', '@', rawurlencode($contactEmail))) ?>"><?= e($contactEmail) ?></a>
        <?php endif; ?>
        <?php if ($contactPhone !== ''): ?>
            <?php $phoneUri = str_ireplace('x', ';ext=', preg_replace('/[ ().-]/', '', $contactPhone)); ?>
            <a href="tel:<?= e($phoneUri) ?>"><?= e($contactPhone) ?></a>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($flyer !== ''): ?>
    <img class="event-flyer" src="<?= e($flyer) ?>" alt="Flyer for <?= e($event['name']) ?>">
<?php endif; ?>
