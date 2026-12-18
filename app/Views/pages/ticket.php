<?php
/** Page behind a ticket's QR code. @var array|null $t Tickets::check */
$this->extend('layout');
$this->section('main');
?><div class="wrap" style="max-width:480px"><div class="page-head"><h1><?= t('ticketCheckH1') ?></h1></div>
<?php if ($t): ?>
    <div class="block"><span class="badge badge-sea"><?= t('ticketValid') ?></span>
      <div class="breakdown" style="border-top:0;margin-bottom:0"><div><span><?= t('bPackage') ?></span><span><?= e($t['title'] ?: t('bPrivate')) ?></span></div><div><span><?= t('date') ?></span><span><?= $t['date'] ? date_range($t['date'], max(1, (int) $t['days'])) : '-' ?></span></div><div><span><?= t('ticketTraveler') ?></span><span><?= e($t['who']) ?> · <?= t('ticketN', [$t['n'], $t['of']]) ?></span></div><div><span><?= t('ticketBooking') ?></span><span><?= e($t['code']) ?></span></div></div></div>
<?php else: ?>
    <div class="block"><p style="margin:0"><?= t('ticketInvalid') ?></p></div>
<?php endif ?>
    <div style="height:60px"></div></div>
<?php $this->endSection() ?>
