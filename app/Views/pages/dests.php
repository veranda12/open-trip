<?php
/**
 * @var array $state @var array $published @var array $countries
 * Destination picker: a full-width stage whose photo follows the chosen destination, and a swipeable card rail.
 * Every card is a real link (trip?dest=...), so the page works and is crawlable without JS; app.js (initDests) turns a
 * click/swipe into "select" and cross-fades the background.
 */
$this->extend('layout');
$this->section('main');
$dests = $state['destinations'];
$dir   = service('request')->getGet('dir') === 'in' ? 'in' : 'out';
$trips = static fn ($d) => count(array_filter($published, static fn ($p) => in_array($d['id'], $p['destIds'], true)));
$first = current(array_filter($dests, static fn ($d) => $d['direction'] === $dir)) ?: ($dests[0] ?? null);
$meta  = static fn ($d) => t('nTrips', [$trips($d)]) . ($d['privatePrice'] ? ' · ' . t('dxFrom', [rupiah($d['privatePrice'])]) : '');
?>
<section class="dx" id="dx" data-dir="<?= $dir ?>">
  <div class="dx-bg" aria-hidden="true">
    <?php if ($first): ?><img class="dx-img is-on" src="<?= e($first['bg']) ?>" alt="" fetchpriority="high" decoding="async"><?php endif ?><img class="dx-img" alt="" decoding="async">
  </div>
  <div class="wrap dx-in">
    <div class="dx-top">
      <h1 class="dx-title"><?= t('destsTitle') ?></h1>
      <div class="seg" role="group" aria-label="<?= e(t('fDir')) ?>"><button type="button" data-dxdir="out" aria-pressed="<?= $dir === 'out' ? 'true' : 'false' ?>"><?= dir_short('out') ?></button><button type="button" data-dxdir="in" aria-pressed="<?= $dir === 'in' ? 'true' : 'false' ?>"><?= dir_short('in') ?></button></div>
    </div>
    <?php if ($first): ?>
    <div class="dx-copy" id="dx-copy" aria-live="polite">
      <span class="dx-country" id="dx-country"><?= e($first['country']) ?></span>
      <h2 class="dx-name" id="dx-name"><?= e($first['name']) ?></h2>
      <p class="dx-desc" id="dx-desc"><?= e($first['desc']) ?></p>
      <p class="dx-meta" id="dx-meta"><?= $meta($first) ?></p>
      <div class="dx-cta"><a class="btn btn-sun" id="dx-go" href="<?= u('trip?dest=' . rawurlencode($first['id'])) ?>"><?= t('dxSeeTrips') ?></a><a class="btn dx-ghost" id="dx-priv" href="<?= u('private?dir=' . $first['direction']) ?>"><?= t('dxPrivate') ?></a></div>
    </div>
    <?php endif ?>
    <div class="dx-railbox">
      <button type="button" class="dx-arrow dx-prev" data-step="-1" aria-label="<?= e(t('dxPrev')) ?>">‹</button>
      <div class="dx-rail" id="dx-rail" aria-label="<?= e(t('dxPick')) ?>">
        <?php foreach ($dests as $d): ?><a class="dx-card<?= $first && $d['id'] === $first['id'] ? ' is-on' : '' ?>" href="<?= u('trip?dest=' . rawurlencode($d['id'])) ?>" data-id="<?= e($d['id']) ?>" data-dir="<?= $d['direction'] ?>" data-bg="<?= e($d['bg']) ?>" data-name="<?= e($d['name']) ?>" data-country="<?= e($d['country']) ?>" data-desc="<?= e($d['desc']) ?>" data-meta="<?= e($meta($d)) ?>"<?= $d['direction'] === $dir ? '' : ' hidden' ?><?= $first && $d['id'] === $first['id'] ? ' aria-current="true"' : '' ?>>
          <span class="dx-thumb"><?= cover($d, $dests, $d['name']) ?></span><span class="dx-lbl"><strong><?= e($d['name']) ?></strong><small><?= e($d['country']) ?></small></span></a><?php endforeach ?>
      </div>
      <button type="button" class="dx-arrow dx-next" data-step="1" aria-label="<?= e(t('dxNext')) ?>">›</button>
    </div>
  </div>
</section>
<div class="wrap"><p class="country-links dx-countries"><?= t('byCountry') ?> <?php foreach ($countries as $i => $c): ?><?= $i ? ' · ' : '' ?><a href="<?= u('open-trip/' . e($c['slug'])) ?>"><?= e($c['name']) ?></a><?php endforeach ?></p>
  <p class="muted dx-lead"><?= t('destsLead') ?></p></div>
<?php $this->endSection() ?>
