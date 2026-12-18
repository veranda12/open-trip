<?php
/** @var array $state @var array $published @var array $list @var array $f filters: dir,country,month,dest,sort @var string $dname @var ?array $dest */
$this->extend('layout');
$this->section('main');
$countries = array_values(array_unique(array_column($state['destinations'], 'country')));
if ($dest) {
    // one destination: a boarding-pass header with the routes of its trips (CGK -> BKK) and its photo
    preg_match_all('/\(([A-Z]{3})\)/', implode(' ', array_column($list, 'origin')), $m);
    $from  = array_values(array_unique($m[1])) ?: ['CGK'];
    $to    = $dest['airport'] ?: strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $dest['name']), 0, 3));
    $price = $list ? min(array_map('from_price', $list)) : 0;
}
?><?php if ($dest): ?>
  <section class="tp" style="--tp-img:url('<?= e(base_url($dest['bg'])) ?>')"><?php /* absolute: a relative url() in a custom property resolves against site.css */ ?>
    <div class="wrap tp-in">
      <div class="tp-pass">
        <div class="tp-main">
          <span class="tp-eye"><?= e($dest['country']) ?> · <?= dir_long($dest['direction']) ?></span>
          <h1><?= t('tripsH1To', [e($dname)]) ?></h1>
          <p class="tp-desc"><?= e($dest['desc']) ?></p>
          <div class="tp-route" aria-label="<?= e(implode(', ', $from)) ?> → <?= e($to) ?>"><b><?= e(implode(' · ', $from)) ?></b><span class="tp-line" aria-hidden="true"><img src="img/plane-top.webp" alt="" width="34" height="34"></span><b><?= e($to) ?></b></div>
          <dl class="tp-facts">
            <div><dt><?= t('tpTrips') ?></dt><dd><?= count($list) ?></dd></div>
            <?php if ($price): ?><div><dt><?= t('tpFrom') ?></dt><dd><?= rupiah($price) ?></dd></div><?php endif ?>
            <div><dt><?= t('tpPrivate') ?></dt><dd><?= $dest['privatePrice'] ? rupiah($dest['privatePrice']) : '-' ?></dd></div>
          </dl>
        </div>
        <div class="tp-photo"><img src="<?= e($dest['bg']) ?>" alt="<?= e($dname) ?>" fetchpriority="high" decoding="async"></div>
      </div>
      <p class="muted tp-note"><?= t('tripsLead') ?></p>
    </div>
  </section>
  <div class="wrap">
<?php else: ?><div class="wrap"><div class="page-head"><h1><?= t('tripsH1') ?></h1><p class="muted"><?= t('tripsLead') ?></p></div>
<?php endif ?>
    <form class="filters" id="flt" action="<?= u('trip') ?>" method="get">
      <label class="field"><span><?= t('fltDir') ?></span><select class="input" name="dir"><option value=""><?= t('fltAllDirs') ?></option><option value="out" <?= $f['dir'] === 'out' ? 'selected' : '' ?>><?= dir_long('out') ?></option><option value="in" <?= $f['dir'] === 'in' ? 'selected' : '' ?>><?= dir_long('in') ?></option></select></label>
      <label class="field"><span><?= t('fltCountry') ?></span><select class="input" name="country"><option value=""><?= t('fAllCountries') ?></option><?php foreach ($countries as $c): ?><option <?= $c === $f['country'] ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach ?></select></label>
      <label class="field"><span><?= t('fltMonth') ?></span><select class="input" name="month"><option value=""><?= t('fAnytime') ?></option><?= month_options($published, $f['month']) ?></select></label>
      <label class="field"><span><?= t('fltSort') ?></span><select class="input" name="sort"><option value="date"><?= t('sortDate') ?></option><option value="price" <?= $f['sort'] === 'price' ? 'selected' : '' ?>><?= t('sortPrice') ?></option></select></label>
      <?= $f['dest'] ? '<input type="hidden" name="dest" value="' . e($f['dest']) . '">' : '' ?>
    </form>
    <?php if ($list): ?><div class="cards"><?php foreach ($list as $p) echo trip_card($p, $state['destinations']) ?></div><?php else: ?><div class="empty"><p><?= t('noMatch') ?></p><a class="btn btn-line" href="<?= u('private') ?>"><?= t('tryPrivate') ?></a></div><?php endif ?>
    <div style="height:60px"></div></div>
<?php $this->endSection() ?>
