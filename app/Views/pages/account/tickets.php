<?php /** @var array $paid paid bookings with participants (Trips::publicBooking) */ ?>
<?php if (! $paid): ?>
<div class="block"><h2><?= t('acc_tickets') ?></h2><p class="muted"><?= t('ticketsEmpty') ?></p><a class="btn btn-line btn-sm" href="<?= u('akun/pesanan') ?>"><?= t('acc_orders') ?></a></div>
<?php endif ?>
<?php foreach ($paid as $b): $people = (int) ($b['kind'] === 'open' ? $b['qty'] : $b['pax']); $url = u('pesanan/' . rawurlencode($b['id'])); ?>
<section class="block"><h2><?= e($b['title'] ?: t('bPrivate')) ?></h2>
  <p class="muted order-meta"><?= e($b['id']) ?> · <?= $b['date'] ? date_range($b['date'], max(1, (int) ($b['days'] ?? 1))) : t('dateTbd') ?></p>
  <ul class="orders-list">
<?php foreach ($b['participants'] as $i => $p): ?>
    <li class="order-row"><div><strong><?= e($p['name']) ?></strong><div class="muted order-meta"><?= t('ticketN', [$i + 1, $people]) ?></div></div><a class="btn btn-sun btn-sm" href="<?= u('tiket/' . rawurlencode($b['id']) . '/' . ($i + 1)) ?>" target="_blank" rel="noopener"><?= t('ticketPdf') ?></a></li>
<?php endforeach ?>
  </ul>
<?php if (count($b['participants']) < $people): ?>
  <p class="note"><?= t('ticketMissing', [$people - count($b['participants'])]) ?> <a href="<?= $url ?>#parts"><?= t('ticketFill') ?></a></p>
<?php endif ?>
</section>
<?php endforeach ?>
