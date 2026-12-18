<?php
/** @var array $state @var array $published */
$this->extend('layout');
$this->section('main');
$dests     = $state['destinations'];
$countries = array_values(array_unique(array_column($dests, 'country')));
$pk        = sort_by_next($published);
$count     = static fn ($dir) => count(array_filter($published, static fn ($p) => $p['direction'] === $dir));
?>
  <section class="hero" id="hero">
    <div class="hero-photo"><picture>
      <source media="(max-aspect-ratio: 1/1)" srcset="img/hero-m-720.webp 720w, img/hero-m-1080.webp 1080w" sizes="100vw">
      <img id="hero-img" src="img/hero-1600.webp" srcset="img/hero-1600.webp 1600w, img/hero-2400.webp 2400w" sizes="100vw" width="1600" height="1093" alt="<?= e(t('heroAlt')) ?>" fetchpriority="high" decoding="async">
    </picture></div>
    <button class="hero-replay reveal d4" type="button" id="replay"><?= t('replay') ?></button>
    <div class="hero-in">
      <div class="hero-copy">
        <h1 class="reveal"><?= t('heroTitle') ?></h1>
        <p class="hero-lead reveal d2"><?= t('heroLead') ?></p>
        <div class="hero-pills reveal d3"><span><?= t('pillPkgs', [count($published)]) ?></span><span><?= t('pillDests', [count($dests)]) ?></span><span><?= t('pillPrivate') ?></span></div>
      </div>
      <form class="finder reveal d3" id="finder" action="<?= u('trip') ?>" method="get">
        <input type="hidden" name="dir" value="out">
        <div class="field seg-field"><span><?= t('fDir') ?></span><div class="seg" role="group" aria-label="<?= e(t('fDir')) ?>"><button type="button" data-dir="out" aria-pressed="true"><?= dir_short('out') ?></button><button type="button" data-dir="in" aria-pressed="false"><?= dir_short('in') ?></button></div></div>
        <label class="field"><span><?= t('fCountry') ?></span><select class="input" name="country"><option value=""><?= t('fAllCountries') ?></option><?php foreach ($countries as $c): ?><option><?= e($c) ?></option><?php endforeach ?></select></label>
        <label class="field"><span><?= t('fMonth') ?></span><select class="input" name="month"><option value=""><?= t('fAnytime') ?></option><?= month_options($published) ?></select></label>
        <button class="btn btn-sun" type="submit"><?= t('ctaFind') ?></button>
      </form>
    </div>
  </section>

  <section class="section">
    <div class="wrap">
      <div class="section-head"><div><h2><?= t('nextTitle') ?></h2><p class="muted"><?= t('nextLead') ?></p></div><a class="link-more" href="<?= u('trip') ?>"><?= t('seeAll') ?></a></div>
      <div class="rail"><?php foreach (array_slice($pk, 0, 8) as $p) echo trip_card($p, $dests) ?></div>
    </div>
  </section>

  <section class="section" id="routes" hidden>
    <div class="wrap">
      <div class="section-head"><div><h2><?= t('rmTitle') ?></h2><p class="muted"><?= t('rmLead') ?></p></div></div>
      <div class="routemap" id="routemap"></div>
    </div>
  </section>

  <section class="section section-alt">
    <div class="wrap">
      <div class="section-head"><h2><?= t('twoDirs') ?></h2></div>
      <div class="dir-tiles">
        <a class="dir-tile" href="<?= u('trip?dir=out') ?>"><img src="img/trip/tokyo.webp" srcset="img/trip/tokyo.webp 800w, img/trip/tokyo-w.webp 1600w" sizes="(max-width: 760px) 92vw, 600px" alt="" loading="lazy"><h3><?= dir_long('out') ?></h3><span><?= t('dirOutTile', [$count('out')]) ?></span></a>
        <a class="dir-tile" href="<?= u('trip?dir=in') ?>"><img src="img/raja-ampat-card.webp" alt="" loading="lazy"><h3><?= dir_long('in') ?></h3><span><?= t('dirInTile', [$count('in')]) ?></span></a>
      </div>
    </div>
  </section>

  <section class="section">
    <div class="wrap">
      <div class="section-head"><h2><?= t('destsTitle') ?></h2><a class="link-more" href="<?= u('destinasi') ?>"><?= t('allDests') ?></a></div>
<?php
// six destinations, the ones with the most trips first (stable for equal counts)
$tripsOf = static fn ($d) => count(array_filter($published, static fn ($p) => in_array($d['id'], $p['destIds'], true)));
$stack   = $dests;
usort($stack, static fn ($a, $b) => $tripsOf($b) <=> $tripsOf($a) ?: array_search($a, $dests, true) <=> array_search($b, $dests, true));
?>
      <div class="stk" id="stk"><?php foreach (array_slice($stack, 0, 6) as $i => $d): $n = $tripsOf($d); ?>
        <a class="stk-card" style="--i:<?= $i ?>" href="<?= u('trip?dest=' . rawurlencode($d['id'])) ?>">
          <img src="<?= e($d['bg']) ?>" alt="" loading="lazy" decoding="async">
          <span class="stk-txt"><span class="stk-eye"><?= sprintf('%02d', $i + 1) ?> · <?= e($d['country']) ?></span><strong><?= e($d['name']) ?></strong><span class="stk-desc"><?= e($d['desc']) ?></span><span class="stk-more"><?= t('nTrips', [$n]) ?><?= $d['privatePrice'] ? ' · ' . t('dxFrom', [rupiah($d['privatePrice'])]) : '' ?> <b aria-hidden="true">→</b></span></span>
        </a><?php endforeach ?></div>
    </div>
  </section>

  <section class="section section-alt">
    <div class="wrap">
      <div class="section-head"><div><h2><?= t('howTitle') ?></h2><p class="muted"><?= t('howLead') ?></p></div></div>
      <div class="how">
        <div><div class="ico" aria-hidden="true">🏨</div><h3><?= t('how1t') ?></h3><p class="muted"><?= t('how1') ?></p></div>
        <div><div class="ico" aria-hidden="true">✈️</div><h3><?= t('how2t') ?></h3><p class="muted"><?= t('how2') ?></p></div>
        <div><div class="ico" aria-hidden="true">🎟️</div><h3><?= t('how3t') ?></h3><p class="muted"><?= t('how3') ?></p></div>
      </div>
    </div>
  </section>

  <section class="section">
    <div class="wrap">
      <div class="private-band">
        <div class="txt"><span class="badge"><?= t('privateTrip') ?></span><h2 style="margin-top:12px"><?= t('privBandT') ?></h2><p style="color:#c9d9e2"><?= t('privBand') ?></p><a class="btn btn-sun" href="<?= u('private') ?>"><?= t('privBandBtn') ?></a></div>
        <div class="art"><img src="img/trip/cappadocia.webp" srcset="img/trip/cappadocia.webp 800w, img/trip/cappadocia-w.webp 1600w" sizes="(max-width: 760px) 92vw, 520px" alt="<?= e(t('privBandAlt')) ?>" loading="lazy"></div>
      </div>
    </div>
  </section>

  <section class="section section-alt faq" id="faq">
    <div class="wrap">
      <div class="section-head"><h2><?= t('faqTitle') ?></h2><a class="btn btn-line btn-sm" href="<?= u('faq') ?>"><?= t('faqAll') ?></a></div>
      <?php foreach ($faqs as $f): ?><details><summary><?= e($f['question']) ?></summary><p><?= e($f['answer']) ?></p></details>
      <?php endforeach ?>
    </div>
  </section>
<?php $this->endSection() ?>
