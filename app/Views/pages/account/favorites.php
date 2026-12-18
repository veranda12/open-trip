<?php /** @var array $favs published packages the customer saved, newest first */ ?>
<?php if (! $favs): ?>
<div class="block"><h2><?= t('acc_favorites') ?></h2><p class="muted"><?= t('favEmpty') ?></p><a class="btn btn-sun btn-sm" href="<?= u('trip') ?>"><?= t('seeTrips') ?></a></div>
<?php else: ?>
<div class="cards ac-cards"><?php foreach ($favs as $p): ?><div class="ac-fav"><?= trip_card($p, $state['destinations']) ?><button type="button" class="btn btn-line btn-sm btn-block" data-unfav="<?= e($p['id']) ?>"><?= t('favRemove') ?></button></div><?php endforeach ?></div>
<?php endif ?>
