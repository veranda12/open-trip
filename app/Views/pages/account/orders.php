<?php /** @var array $orders  Customers::bookings */ ?>
<?php if ($orders): ?>
<?= order_groups($orders) ?>
<?php else: ?>
<div class="block"><h2><?= t('myOrders') ?></h2><p class="muted"><?= t('noOrders') ?> <a href="<?= u('trip') ?>"><?= t('seeTrips') ?></a></p></div>
<?php endif ?>
