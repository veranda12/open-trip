<?php
/** What needs attention first: unpaid bookings, the next trip, then the latest orders. @var array $orders  @var array $paid paid bookings (Tickets::forCustomer)  @var int $balance */
$unpaid = array_values(array_filter($orders, static fn ($o) => $o['status'] === 'menunggu_pembayaran'));
$active = array_filter($orders, static fn ($o) => in_array($o['status'], ['menunggu_pembayaran', 'lunas', 'permintaan'], true));
$today  = date('Y-m-d');
$next   = null;
foreach ($paid as $b) {
    if ($b['date'] && $b['date'] >= $today && (! $next || $b['date'] < $next['date'])) {
        $next = $b;
    }
}
$tickets = array_sum(array_map(static fn ($b) => count($b['participants']), $paid));
?>
<div class="block ac-stats">
  <div><strong><?= count($active) ?></strong><span><?= t('dashActive') ?></span></div>
  <div><strong><?= count($unpaid) ?></strong><span><?= t('dashUnpaid') ?></span></div>
  <div><strong><?= $tickets ?></strong><span><?= t('dashTickets') ?></span></div>
  <div><strong><?= number_format($balance, 0, ',', '.') ?></strong><span><?= t('dashPoints') ?></span></div>
</div>
<?php if ($unpaid): ?>
<div class="block ac-alert"><h2><?= t('dashPayTitle') ?></h2>
  <ul class="orders-list"><?php foreach ($unpaid as $o): ?><li class="order-row"><div><a class="order-title" href="<?= u('pesanan/' . rawurlencode($o['id'])) ?>"><?= e($o['title'] ?: t('bPrivate')) ?></a><div class="order-due due"><?= t('dueFull', [rupiah($o['total'])]) ?><?= $o['expiresAt'] ? ' · ' . t('payBefore', [tanggal_jam($o['expiresAt'])]) : '' ?></div></div><a class="btn btn-sun btn-sm" href="<?= u('pesanan/' . rawurlencode($o['id'])) ?>"><?= t('btnPay') ?></a></li><?php endforeach ?></ul></div>
<?php endif ?>
<?php if ($next): $left = (int) ((strtotime($next['date']) - strtotime($today)) / 86400); ?>
<div class="block"><h2><?= t('dashNext') ?></h2>
  <div class="ac-next"><div><a class="order-title" href="<?= u('pesanan/' . rawurlencode($next['id'])) ?>"><?= e($next['title'] ?: t('bPrivate')) ?></a><div class="muted order-meta"><?= date_range($next['date'], max(1, (int) ($next['days'] ?? 1))) ?> · <?= e($next['id']) ?></div></div>
    <div class="ac-count"><strong><?= $left === 0 ? t('dashToday') : $left ?></strong><?php if ($left > 0): ?><span><?= t('dashDays') ?></span><?php endif ?></div></div>
  <a class="btn btn-line btn-sm" href="<?= u('akun/tiket') ?>"><?= t('dashSeeTickets') ?></a></div>
<?php endif ?>
<?php if ($orders): ?>
<div class="block"><h2><?= t('dashLatest') ?></h2><ul class="orders-list">
<?php foreach (array_slice($orders, 0, 3) as $o): ?>
  <li class="order-row"><div><a class="order-title" href="<?= u('pesanan/' . rawurlencode($o['id'])) ?>"><?= e($o['title'] ?: t('bPrivate')) ?></a><div class="muted order-meta"><?= e($o['id']) ?> · <?= $o['date'] ? tanggal($o['date']) : t('dateTbd') ?></div></div><div class="order-side"><span class="badge"><?= e(t('status')[$o['status']] ?? $o['status']) ?></span><strong class="order-total"><?= rupiah($o['total']) ?></strong></div></li>
<?php endforeach ?></ul>
  <a class="btn btn-line btn-sm" href="<?= u('akun/pesanan') ?>"><?= t('dashAllOrders') ?></a></div>
<?php else: ?>
<div class="block"><h2><?= t('dashEmptyTitle') ?></h2><p class="muted"><?= t('noOrders') ?></p><a class="btn btn-sun btn-sm" href="<?= u('trip') ?>"><?= t('seeTrips') ?></a></div>
<?php endif ?>
