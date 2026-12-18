<?php
/**
 * Cek pesanan: signed-in customers see all their bookings right away, grouped by payment state;
 * looking up a booking by its code stays available (for everyone).
 * @var array|null $me @var array $orders Customers::bookings (empty when signed out)
 */
$this->extend('layout');
$this->section('main');
$codeForm = '<form class="block" id="ck" action="' . u('cek-pesanan') . '" method="get"><label class="field"><span>' . t('code') . '</span><input class="input" name="code" placeholder="' . e(t('codePh')) . '" autocapitalize="characters" required></label><button class="btn btn-sun btn-block">' . t('check') . '</button></form>';
?><div class="wrap" style="max-width:760px">
<?php if ($me): ?>
    <div class="page-head"><h1><?= t('myOrders') ?></h1><p class="muted"><?= t('ordersLead', [e($me['email'])]) ?></p></div>
<?php if ($orders): ?>
    <?= order_groups($orders) ?>
<?php else: ?>
    <div class="block"><p style="margin-top:0"><?= t('noOrders') ?></p><a class="btn btn-sun" href="<?= u('trip') ?>"><?= t('seeTrips') ?></a></div>
<?php endif ?>
    <details class="code-lookup"><summary><?= t('otherCode') ?></summary><?= $codeForm ?></details>
<?php else: ?>
    <div class="page-head"><h1><?= t('checkH1') ?></h1><p class="muted"><?= t('checkLoginLead') ?></p></div>
    <div class="block"><a class="btn btn-sun btn-block" href="<?= login_url() ?>"><?= t('loginBtn') ?></a><p class="note" style="margin:10px 0 0"><?= t('noAccount') ?> <a href="<?= login_url('', 'daftar') ?>"><?= t('toRegister') ?></a></p></div>
    <h2 class="code-h"><?= t('otherCode') ?></h2>
    <?= $codeForm ?>
<?php endif ?>
    <div style="height:60px"></div></div>
<?php $this->endSection() ?>
