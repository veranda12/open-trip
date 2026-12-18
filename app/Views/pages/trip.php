<?php
/** @var array $state @var array|null $p @var array $reviews @var array $settings */
use App\Libraries\Trips;

$this->extend('layout');
$this->section('main');
if (! $p): ?><div class="wrap empty"><h1><?= t('pkgNotFound') ?></h1><a class="btn btn-line" href="<?= u('trip') ?>"><?= t('seeTrips') ?></a></div><?php
else:
    $dests     = $state['destinations'];
    $byId      = array_column($dests, null, 'id');
    $deps      = upcoming($p);
    $firstOpen = null;
    foreach ($deps as $d) {
        if (seats_left($d) > 0) {
            $firstOpen = $d;
            break;
        }
    }
    $anyFull = (bool) array_filter($deps, static fn ($d) => seats_left($d) === 0);
    $ds      = array_values(array_filter(array_map(static fn ($id) => $byId[$id] ?? null, $p['destIds'])));
    $q       = $firstOpen ? Trips::quoteOpen($p, $firstOpen, 1, 'owner') : null;
    $self    = e((string) current_url(true));
    $pv      = $p['private']['enabled'] ? $p['private'] : null;
    $pvMode  = ! empty($pvMode);
    // one requirements text per country (first destination of that country that has one)
    $reqs = [];
    foreach ($ds as $d) {
        if (! isset($reqs[$d['country']]) || ($reqs[$d['country']] === '' && $d['requirements'] !== '')) {
            $reqs[$d['country']] = $d['requirements'];
        }
    }
?>
  <div class="detail-cover"><?= cover($p, $dests, null, true) ?><div class="wrap"><span class="badge"><?= t('openTrip') ?></span> <span class="badge badge-sky"><?= dir_long($p['direction']) ?></span><?php if ($pv): ?> <span class="badge badge-sea"><?= t('pvAvailable') ?></span><?php endif ?><h1><?= e($p['title']) ?></h1><div><?= e($p['origin']) ?> → <?= e(implode(' · ', dest_names($p, $byId))) ?></div>
<?php if ($me): ?><button type="button" class="fav-btn" id="fav" data-id="<?= e($p['id']) ?>" aria-pressed="<?= $fav ? 'true' : 'false' ?>"><svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-7.5-4.6-9.2-9.3C1.6 7.2 3.6 4 7 4c2 0 3.5 1.1 5 3 1.5-1.9 3-3 5-3 3.4 0 5.4 3.2 4.2 6.7C19.5 15.4 12 20 12 20z"/></svg><span><?= t($fav ? 'favAdded' : 'favAdd') ?></span></button>
<?php else: ?><a class="fav-btn" href="<?= login_url() ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-7.5-4.6-9.2-9.3C1.6 7.2 3.6 4 7 4c2 0 3.5 1.1 5 3 1.5-1.9 3-3 5-3 3.4 0 5.4 3.2 4.2 6.7C19.5 15.4 12 20 12 20z"/></svg><span><?= t('favAdd') ?></span></a>
<?php endif ?></div></div>
  <div class="wrap detail">
    <div>
      <div class="facts">
        <div><small><?= t('factDays') ?></small><strong><?= nights($p['days']) ?></strong></div>
        <div><small><?= t('factFrom') ?></small><strong><?= e($p['origin']) ?></strong></div>
        <div><small><?= t('factLodging') ?></small><strong><?= e($p['lodging']) ?></strong></div>
        <div><small><?= t('factMeals') ?></small><strong><?= meals($p['mealsPerDay']) ?></strong></div>
      </div>
      <div class="block"><h2><?= t('stopsTitle') ?></h2><div class="stops"><?php foreach ($ds as $d): ?><div class="stop"><div class="cover"><?= cover($d, $dests, $d['name']) ?></div><div><strong><?= e($d['name']) ?>, <?= e($d['country']) ?></strong><div class="muted"><?= e($d['desc']) ?></div></div></div><?php endforeach ?></div></div>
<?php if ($p['itinerary']): ?>
      <div class="block"><h2><?= t('itinTitle') ?></h2><ol class="days"><?php foreach ($p['itinerary'] as $i => $day): ?><li><span class="day-n"><?= t('day', [$i + 1]) ?></span><div><strong><?= e($day['title']) ?></strong><?php if ($day['desc'] !== ''): ?><p class="muted"><?= e($day['desc']) ?></p><?php endif ?></div></li><?php endforeach ?></ol></div>
<?php endif ?>
      <div class="two">
        <div class="block"><h3><?= t('incl') ?></h3><ul class="ticks"><?php foreach ($p['includes'] as $x): ?><li><?= e($x) ?></li><?php endforeach ?></ul></div>
        <div class="block"><h3><?= t('excl') ?></h3><ul class="ticks no"><?php if ($p['excludes']): foreach ($p['excludes'] as $x): ?><li><?= e($x) ?></li><?php endforeach; else: ?><li><?= t('none') ?></li><?php endif ?></ul></div>
      </div>
      <div class="block"><h2><?= t('meetTitle') ?></h2>
        <?php if ($p['meetingPoint'] !== ''): ?><h3><?= t('meetPoint') ?></h3><p><?= e($p['meetingPoint']) ?></p><?php endif ?>
        <?php foreach ($reqs as $country => $req): ?><h3><?= t('reqTitle', [e($country)]) ?></h3><p><?= e($req !== '' ? $req : t('reqGeneric')) ?></p><?php endforeach ?>
      </div>
      <div class="block"><h2><?= t('pickDate') ?></h2>
        <?php if ($deps): ?><div class="deps" id="deps"><?php foreach ($deps as $d): $left = seats_left($d); ?><label class="dep" <?= $left ? '' : 'aria-disabled="true"' ?>><input type="radio" name="dep" value="<?= e($d['id']) ?>" <?= $firstOpen && $d['id'] === $firstOpen['id'] ? 'checked' : '' ?> <?= $left ? '' : 'disabled' ?>><div><strong><?= tanggal($d['date'], 'full') ?></strong><div class="small"><?= t('retDate', [tanggal(add_days($d['date'], $p['days'] - 1))]) ?><?= ($go = $d['flights']['go'] ?? null) && $go['dep'] ? ' · ' . t('flightShort', [e($go['no']), jam($go['dep'])]) : '' ?> · <?= $left ? t('seatsLeftLc', [$left]) : t('full') ?></div></div><div style="text-align:right"><div class="small"><?= t('ticketPP') ?></div><strong><?= rupiah(Trips::depTicket($p, $d)) ?></strong></div></label><?php endforeach ?></div><?php else: ?><p class="muted"><?= t('noDeps') ?></p><?php endif ?>
        <?php if ($anyFull): ?><div class="wait-cta"><span class="muted"><?= t('waitPrompt') ?></span><button type="button" class="btn btn-line btn-sm" id="wait"><?= t('waitBtn') ?></button></div><?php endif ?>
      </div>
<?php if ($p['gallery']): ?>
      <div class="block"><h2><?= t('galleryTitle') ?></h2><div class="gallery"><?php foreach ($p['gallery'] as $i => $g): ?><?= cover(['image' => $g], $dests, t('galleryAlt', [e($p['title']), $i + 1])) ?><?php endforeach ?></div></div>
<?php endif ?>
<?php if ($reviews): $avg = array_sum(array_column($reviews, 'rating')) / count($reviews); ?>
      <div class="block" id="ulasan"><h2><?= t('reviewsTitle') ?></h2><p class="muted"><?= stars((int) round($avg)) ?> <?= t('reviewsAvg', [number_format($avg, 1, $lang === 'en' ? '.' : ',', ''), count($reviews)]) ?></p>
        <div class="reviews"><?php foreach ($reviews as $r): ?><div class="review"><div class="review-top"><strong><?= e($r['name']) ?></strong><?= stars($r['rating']) ?></div><p><?= nl2br(e($r['body'])) ?></p><small class="muted"><?= tanggal($r['createdAt']) ?></small></div><?php endforeach ?></div></div>
<?php endif ?>
    </div>
    <aside class="book" id="book">
<?php if ($pv): ?>
      <div class="seg book-tabs" role="group" aria-label="<?= e(t('pvTabsAria')) ?>"><button type="button" data-bmode="open" aria-pressed="<?= $pvMode ? 'false' : 'true' ?>"><?= t('pvTabOpen') ?></button><button type="button" data-bmode="private" aria-pressed="<?= $pvMode ? 'true' : 'false' ?>"><?= t('pvTabPrivate') ?></button></div>
<?php endif ?>
      <div id="openbox"<?= $pvMode ? ' hidden' : '' ?>>
      <h2><?= t('bookTitle') ?></h2>
      <div class="field"><span><?= t('qtyLabel') ?></span><div class="stepper"><button type="button" data-q="-1" aria-label="<?= e(t('minus')) ?>">−</button><output id="qty">1</output><button type="button" data-q="1" aria-label="<?= e(t('plus')) ?>">+</button></div><small class="muted"><?= t('qtyHint') ?></small></div>
      <div class="field"><span><?= t('ticketLabel') ?></span><div class="radio-cards">
        <label class="radio-card"><input type="radio" name="mode" value="owner" checked><div><strong><?= t('byUs') ?></strong><small><?= t('byUsHint') ?></small></div></label>
        <?php if ($p['allowSelfTicket']): ?><label class="radio-card"><input type="radio" name="mode" value="self"><div><strong><?= t('self') ?></strong><small><?= t('selfHint') ?></small></div></label><?php endif ?>
      </div></div>
      <div class="field"><span id="promo-l"><?= t('promoLabel') ?></span><div class="promo-row"><input class="input" id="promo" aria-labelledby="promo-l" autocapitalize="characters" autocomplete="off"><button type="button" class="btn btn-line btn-sm" id="promo-apply"><?= t('promoApply') ?></button></div></div>
      <div class="breakdown" id="bd"><?= $q ? open_breakdown($q, $firstOpen['date'], 0, null) : '<div>' . t('noBookableDep') . '</div>' ?></div>
<?php if ($me): ?>
      <form id="bookf" novalidate>
        <label class="field"><span><?= t('name') ?></span><input class="input" name="name" autocomplete="name" value="<?= e($me['name']) ?>" required></label>
        <label class="field"><span><?= t('wa') ?></span><input class="input" name="wa" type="tel" inputmode="tel" autocomplete="tel" value="<?= e($me['wa']) ?>" required></label>
        <label class="field"><span><?= t('emailOpt') ?></span><input class="input" name="email" type="email" autocomplete="email" value="<?= e($me['email']) ?>"></label>
<?php if ($points > 0): ?>
        <label class="check-row"><input type="checkbox" id="usepts" data-balance="<?= $points ?>" data-pct="<?= \App\Libraries\Points::MAX_REDEEM_PERCENT ?>"><span><?= t('pointsUseLabel', [number_format($points, 0, ',', '.')]) ?></span></label>
<?php endif ?>
        <button class="btn btn-sun btn-block" type="submit" <?= $firstOpen ? '' : 'disabled' ?>><?= t('toPay') ?></button>
        <p class="note" style="margin-top:10px"><?= t('bookingAs', [e($me['email'])]) ?> <?= t('payNote') ?></p>
      </form>
<?php else: ?>
      <a class="btn btn-sun btn-block" href="<?= login_url('#book') ?>"><?= t('loginToBook') ?></a>
      <p class="note" style="margin-top:10px"><?= t('noAccount') ?> <a href="<?= login_url('#book', 'daftar') ?>"><?= t('toRegister') ?></a></p>
<?php endif ?>
      </div>
<?php if ($pv):
    $pvFirst = \App\Libraries\PrivateTrip::addDays(Trips::today(), $pv['leadDays']);
    $pvQ     = \App\Libraries\PrivateTrip::quote($p, ['pax' => $pv['minPax'], 'ticketMode' => 'owner']);
?>
      <div id="pvbox" data-min="<?= $pv['minPax'] ?>" data-max="<?= $pv['maxPax'] ?>"<?= $pvMode ? '' : ' hidden' ?>>
        <h2><?= t('pvBoxTitle') ?></h2>
        <p class="muted pv-lead"><?= t('pvBoxLead') ?></p>
        <ul class="pv-rules">
          <li><?= t('pvRuleLead', [$pv['leadDays'], tanggal($pvFirst)]) ?></li>
          <li><?= t('pvRulePax', [$pv['minPax'], $pv['maxPax']]) ?></li>
          <?php if ($pv['surcharge']): ?><li><?= t('pvRuleExtra', [rupiah($pv['surcharge'])]) ?></li><?php endif ?>
          <?php foreach ($pv['blackout'] as $bo): ?><li><?= t('pvRuleBlock', [tanggal($bo['from']), tanggal($bo['to'])]) ?></li><?php endforeach ?>
        </ul>
        <label class="field"><span><?= t('startDate') ?></span><input class="input" type="date" id="pvdate" min="<?= $pvFirst ?>"></label>
        <div class="field"><span><?= t('pvPaxLabel', [$pv['minPax'], $pv['maxPax']]) ?></span><div class="stepper"><button type="button" data-pq="-1" aria-label="<?= e(t('minus')) ?>">−</button><output id="pvpax"><?= $pv['minPax'] ?></output><button type="button" data-pq="1" aria-label="<?= e(t('plus')) ?>">+</button></div></div>
        <div class="field"><span><?= t('ticketLabel') ?></span><div class="radio-cards">
          <label class="radio-card"><input type="radio" name="pvmode" value="owner" checked><div><strong><?= t('byUs') ?></strong><small><?= t('byUsHint') ?></small></div></label>
          <?php if ($p['allowSelfTicket']): ?><label class="radio-card"><input type="radio" name="pvmode" value="self"><div><strong><?= t('self') ?></strong><small><?= t('selfHint') ?></small></div></label><?php endif ?>
        </div></div>
        <button type="button" class="btn btn-line btn-block" id="pvcheck"><?= t('pvCheck') ?></button>
        <p class="pv-avail" id="pvavail" role="status" hidden></p>
        <div class="breakdown" id="pvbd"><?= private_breakdown($pvQ) ?></div>
<?php if ($me): ?>
        <form id="pvform" novalidate>
          <label class="field"><span><?= t('name') ?></span><input class="input" name="name" autocomplete="name" value="<?= e($me['name']) ?>" required></label>
          <label class="field"><span><?= t('wa') ?></span><input class="input" name="wa" type="tel" inputmode="tel" autocomplete="tel" value="<?= e($me['wa']) ?>" required></label>
          <label class="field"><span><?= t('emailOpt') ?></span><input class="input" name="email" type="email" autocomplete="email" value="<?= e($me['email']) ?>"></label>
          <label class="field"><span><?= t('note') ?></span><textarea class="input" name="note" rows="3" maxlength="2000" placeholder="<?= e(t('pvNotePh')) ?>"></textarea></label>
          <button class="btn btn-sun btn-block" type="submit" disabled><?= t('pvSend') ?></button>
          <p class="note" style="margin-top:10px"><?= t('pvApprovalNote') ?></p>
        </form>
<?php else: ?>
        <a class="btn btn-sun btn-block" href="<?= login_url('?mode=private#book') ?>"><?= t('loginToRequest') ?></a>
        <p class="note" style="margin-top:10px"><?= t('noAccount') ?> <a href="<?= login_url('?mode=private#book', 'daftar') ?>"><?= t('toRegister') ?></a></p>
<?php endif ?>
      </div>
<?php endif ?>
    </aside>
  </div>
  <div class="mobile-bar"><div><small><?= t('total') ?></small><strong id="mbt"><?= $q ? rupiah($q['total']) : '-' ?></strong></div><a class="btn btn-sun" href="<?= $self ?>#book" id="mbgo"><?= t('book') ?></a></div>
<?php endif;
$this->endSection() ?>
