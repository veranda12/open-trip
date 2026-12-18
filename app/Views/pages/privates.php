<?php
/**
 * Private trip list: packages the owner offers as a private trip (one group, own date, same itinerary).
 * Layout: photo banner with a search box, filters on the left, one long card per package on the right.
 * Filters are one GET form (public/js/app.js initPrivates sends it as soon as something changes).
 * @var array $state @var array $list packages with 'pv' (price, strike, country, names, rating) @var int $total
 * @var array $f q, dir, country[], len[], price, rating, sort @var array $countries @var array $suggest @var string $hero
 */
$this->extend('layout');
$this->section('main');
$byId = array_column($state['destinations'], null, 'id');
$chk  = static fn ($list, $v) => in_array($v, (array) $list, true) ? ' checked' : '';
?><div class="wrap">
    <section class="ph"><img src="<?= e($hero) ?>" alt="" fetchpriority="high"><div>
      <h1><?= t('pvH1') ?></h1><p><?= t('pvLead') ?></p>
      <label class="ph-search"><span><?= t('pvSearchLabel') ?></span><input type="search" name="q" form="pvf" value="<?= e($f['q']) ?>" placeholder="<?= e($suggest ? implode(' · ', $suggest) : t('pvSearchPh')) ?>" enterkeyhint="search"></label>
    </div></section>

    <div class="pv pv-list">
      <form class="pf block" id="pvf" action="<?= u('private-trip') ?>" method="get">
        <details class="pf-wrap" open><summary><?= t('pvFilters') ?></summary>
        <h3><?= t('fDir') ?></h3>
        <div class="pf-list">
          <label class="check-row"><input type="radio" name="dir" value=""<?= $f['dir'] === '' ? ' checked' : '' ?>><span><?= t('fltAllDirs') ?></span></label>
          <label class="check-row"><input type="radio" name="dir" value="out"<?= $f['dir'] === 'out' ? ' checked' : '' ?>><span><?= dir_long('out') ?></span></label>
          <label class="check-row"><input type="radio" name="dir" value="in"<?= $f['dir'] === 'in' ? ' checked' : '' ?>><span><?= dir_long('in') ?></span></label>
        </div>
<?php if ($countries): ?>
        <h3><?= t('fltCountry') ?></h3>
        <div class="pf-list"><?php foreach ($countries as $c): ?><label class="check-row"><input type="checkbox" name="country[]" value="<?= e($c) ?>"<?= $chk($f['country'], $c) ?>><span><?= e($c) ?></span></label><?php endforeach ?></div>
<?php endif ?>
        <h3><?= t('pvLength') ?></h3>
        <div class="pf-list">
          <label class="check-row"><input type="checkbox" name="len[]" value="s"<?= $chk($f['len'], 's') ?>><span><?= t('pvLenS') ?></span></label>
          <label class="check-row"><input type="checkbox" name="len[]" value="m"<?= $chk($f['len'], 'm') ?>><span><?= t('pvLenM') ?></span></label>
          <label class="check-row"><input type="checkbox" name="len[]" value="l"<?= $chk($f['len'], 'l') ?>><span><?= t('pvLenL') ?></span></label>
        </div>
        <h3><?= t('pvPrice') ?></h3>
        <div class="pf-list">
          <label class="check-row"><input type="radio" name="price" value=""<?= $f['price'] === '' ? ' checked' : '' ?>><span><?= t('pvPriceAll') ?></span></label>
<?php foreach (['1' => 'pvPrice1', '2' => 'pvPrice2', '3' => 'pvPrice3', '4' => 'pvPrice4'] as $v => $k): ?>
          <label class="check-row"><input type="radio" name="price" value="<?= $v ?>"<?= $f['price'] === $v ? ' checked' : '' ?>><span><?= t($k) ?></span></label>
<?php endforeach ?>
        </div>
        <h3><?= t('pvRating') ?></h3>
        <div class="pf-list">
          <label class="check-row"><input type="radio" name="rating" value=""<?= ! $f['rating'] ? ' checked' : '' ?>><span><?= t('pvRatingAll') ?></span></label>
<?php foreach ([5, 4, 3] as $r): ?>
          <label class="check-row"><input type="radio" name="rating" value="<?= $r ?>"<?= $f['rating'] === $r ? ' checked' : '' ?>><span><?= stars($r) ?> <?= $r < 5 ? t('pvRatingUp') : '' ?></span></label>
<?php endforeach ?>
        </div>
        <input type="hidden" name="sort" value="<?= e($f['sort']) ?>">
        <div class="pf-actions"><button class="btn btn-sun btn-sm"><?= t('pvApply') ?></button><a class="btn btn-line btn-sm" href="<?= u('private-trip') ?>"><?= t('pvReset') ?></a></div>
        </details>
      </form>

      <section aria-labelledby="pv-count">
        <div class="pl-head">
          <p class="pl-count" id="pv-count"><?= t('pvCount', [count($list)]) ?></p>
          <label class="pl-sort"><span><?= t('privSort') ?></span><select class="input" id="pvsort">
            <option value=""><?= t('pvSortFeatured') ?></option>
            <option value="low"<?= $f['sort'] === 'low' ? ' selected' : '' ?>><?= t('privSortLow') ?></option>
            <option value="high"<?= $f['sort'] === 'high' ? ' selected' : '' ?>><?= t('privSortHigh') ?></option>
            <option value="days"<?= $f['sort'] === 'days' ? ' selected' : '' ?>><?= t('pvSortDays') ?></option>
            <option value="rating"<?= $f['sort'] === 'rating' ? ' selected' : '' ?>><?= t('privSortRating') ?></option>
          </select></label>
        </div>
<?php if ($list): ?>
        <div class="pd-list"><?php foreach ($list as $p): echo private_card($p, $state['destinations']); endforeach ?></div>
<?php elseif ($total): ?>
        <div class="empty block"><p><?= t('pvNoMatch') ?></p><a class="btn btn-line" href="<?= u('private-trip') ?>"><?= t('pvReset') ?></a></div>
<?php else: ?>
        <div class="empty block"><p><?= t('pvNone') ?></p><a class="btn btn-line" href="<?= u('custom-trip') ?>"><?= t('pvTryCustom') ?></a></div>
<?php endif ?>
        <p class="note pv-how"><?= t('pvHow') ?></p>
      </section>
    </div>
</div>
<?php $this->endSection() ?>
