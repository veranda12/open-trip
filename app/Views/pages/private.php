<?php
/**
 * First render of the private-trip page: photo banner with search, filters, destination list and the summary of the trip being put
 * together. public/js/app.js (initPrivate) redraws it on every change with the same markup.
 * @var array $state @var string $dir @var string $hero banner photo (the owner's setting, else the bundled one)
 */
$this->extend('layout');
$this->section('main');
$minPax = max(1, (int) $state['settings']['privateMinPax']);
$pax    = max($minPax, 2);
$perDay = (int) $state['settings']['privateDestPerDay'];
$days   = 3; // first view; app.js keeps the chosen length
$list   = array_values(array_filter($state['destinations'], static fn ($d) => $d['direction'] === $dir));
$countries = array_values(array_unique(array_column($list, 'country')));
sort($countries);
$prices = array_column($list, 'privatePrice');
$maxP   = $prices ? max($prices) : 0;
$minP   = $prices ? min($prices) : 0;
?><div class="wrap">
    <section class="ph"><img src="<?= e($hero) ?>" alt="" fetchpriority="high"><div><h1><?= t('privH1') ?></h1><p><?= t('privLead') ?></p>
      <label class="ph-search"><span><?= t('privSearchLabel') ?></span><input id="pq" type="search" placeholder="<?= e(t('privSearchPh')) ?>" autocomplete="off" value=""></label></div></section>
    <div class="pv">
      <aside class="pf block">
        <h3><?= t('fDir') ?></h3><div class="seg" role="group"><button type="button" data-dir="out" aria-pressed="<?= $dir === 'out' ? 'true' : 'false' ?>"><?= dir_long('out') ?></button><button type="button" data-dir="in" aria-pressed="<?= $dir === 'in' ? 'true' : 'false' ?>"><?= dir_long('in') ?></button></div>
<?php if ($countries): ?>
        <h3><?= t('privFilterCountry') ?></h3><div class="pf-list"><?php foreach ($countries as $c): ?><label class="check-row"><input type="checkbox" data-country="<?= e($c) ?>"><span><?= e($c) ?></span></label><?php endforeach ?></div>
<?php endif ?>
<?php if ($maxP > $minP): ?>
        <h3><?= t('privFilterPrice') ?></h3><input type="range" id="pmax" min="<?= $minP ?>" max="<?= $maxP ?>" step="50000" value="<?= $maxP ?>" aria-label="<?= e(t('privFilterPrice')) ?>"><output id="pmaxv"><?= rupiah($maxP) ?></output>
<?php endif ?>
        <h3><?= t('privFilterRating') ?></h3><div class="pf-list"><?php foreach ([0, 4, 4.5] as $r): ?><label class="check-row"><input type="radio" name="prating" value="<?= $r ?>"<?= $r == 0 ? ' checked' : '' ?>><span><?= $r == 0 ? t('privRatingAll') : '★ ' . number_format($r, $r == 4 ? 0 : 1, site_lang() === 'en' ? '.' : ',', '') . '+' ?></span></label><?php endforeach ?></div>
      </aside>
      <div class="pl">
        <div class="pl-head"><p class="muted pl-count" id="pcount"><?= t('privCount', [count($list)]) ?></p>
          <label class="pl-sort"><span><?= t('privSort') ?></span><select class="input" id="psort"><?php foreach (['default' => 'privSortDefault', 'rating' => 'privSortRating', 'low' => 'privSortLow', 'high' => 'privSortHigh'] as $k => $key): ?><option value="<?= $k ?>"><?= t($key) ?></option><?php endforeach ?></select></label></div>
        <div class="pd-list" id="plist"><?= private_cards($list, [], false, $state['destinations']) ?></div>
      </div>
      <aside class="book">
        <h2><?= t('summary') ?></h2>
        <p class="muted" style="font-size:14px"><?= t('privDestHint') ?><?= $perDay ? ' ' . t('privDestMax', [$days * $perDay, $days, $perDay]) : '' ?></p>
        <div class="field"><span><?= t('daysLabel') ?></span><div class="stepper"><button type="button" data-d="-1" aria-label="<?= e(t('minus')) ?>">−</button><output><?= t('daysN', [$days]) ?></output><button type="button" data-d="1" aria-label="<?= e(t('plus')) ?>">+</button></div></div>
        <div class="field"><span><?= t('paxLabel', [$minPax]) ?></span><div class="stepper"><button type="button" data-q="-1" aria-label="<?= e(t('minus')) ?>">−</button><output><?= $pax ?></output><button type="button" data-q="1" aria-label="<?= e(t('plus')) ?>">+</button></div></div>
        <label class="field"><span><?= t('startDate') ?></span><input class="input" type="date" id="pdate" value=""></label>
        <div class="field"><span><?= t('ticketLabel') ?></span><div class="radio-cards">
          <label class="radio-card"><input type="radio" name="pmode" value="owner" checked><div><strong><?= t('byUs') ?></strong><small><?= t('estTicketHint') ?></small></div></label>
          <label class="radio-card"><input type="radio" name="pmode" value="self" ><div><strong><?= t('self') ?></strong></div></label></div></div>
        <div class="breakdown">
          <div><span><?= t('destLabel') ?></span><span>-</span></div>
          <div><span><?= t('lengthLabel') ?></span><span><?= t('daysN', [$days]) ?></span></div>
          <div><span><?= t('landX', ['Rp 0', $pax]) ?></span><span>Rp 0</span></div>
          <div><span><?= t('estTicketX', ['Rp 0', $pax]) ?></span><span>Rp 0</span></div>
          <div class="total"><span><?= t('estTotal') ?></span><span>Rp 0</span></div>
        </div>
<?php if ($me): ?>
        <form id="pf" novalidate>
          <label class="field"><span><?= t('name') ?></span><input class="input" name="name" autocomplete="name" value="<?= e($me['name']) ?>"></label>
          <label class="field"><span><?= t('wa') ?></span><input class="input" name="wa" type="tel" inputmode="tel" autocomplete="tel" value="<?= e($me['wa']) ?>"></label>
          <label class="field"><span><?= t('note') ?></span><textarea class="input" name="note" placeholder="<?= e(t('notePh')) ?>"></textarea></label>
          <button class="btn btn-sun btn-block" disabled><?= t('sendRequest') ?></button>
        </form>
<?php else: ?>
        <a class="btn btn-sun btn-block" href="<?= login_url() ?>" id="pf-login"><?= t('loginToRequest') ?></a>
        <p class="note" style="margin-top:10px"><?= t('noAccount') ?> <a href="<?= login_url('', 'daftar') ?>"><?= t('toRegister') ?></a></p>
<?php endif ?>
      </aside>
    </div></div>
<?php $this->endSection() ?>
