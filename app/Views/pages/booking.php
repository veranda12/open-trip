<?php
/** @var array $state @var array|null $b  public booking shape from Trips::publicBooking */
$this->extend('layout');
$this->section('main');
if (! $b): ?><div class="wrap empty"><h1><?= t('bookingNF') ?></h1><p><?= t('bookingNFHint') ?></p><a class="btn btn-line" href="<?= u('cek-pesanan') ?>"><?= t('checkOther') ?></a></div><?php
else:
    $q      = $b['quote'];
    $byId   = array_column($state['destinations'], null, 'id');
    $mode   = $b['ticketMode'] === 'self' ? t('boughtSelf') : t('boughtUs');
    $active = ! in_array($b['status'], ['dibatalkan', 'kedaluwarsa'], true);
    if ($b['kind'] === 'open') {
        $lines = '<div><span>' . t('bPackage') . '</span><span>' . e($b['title']) . '</span></div><div><span>' . t('bDepart') . '</span><span>' . tanggal($b['date']) . '</span></div><div><span>' . t('bQty') . '</span><span>' . $b['qty'] . '</span></div><div><span>' . t('ticketLabel') . "</span><span>{$mode}</span></div>";
    } elseif (! empty($q['private'])) {
        // private trip of a package: same itinerary as the open trip, own date and own group
        $lines = '<div><span>' . t('bPackage') . '</span><span>' . e(preg_replace('/^Private · /u', '', $b['title'])) . '</span></div><div><span>' . t('bType') . '</span><span>' . t('bPrivPkg') . '</span></div><div><span>' . t('date') . '</span><span>' . ($b['date'] ? date_range($b['date'], (int) $q['days']) : '-') . '</span></div><div><span>' . t('bPax') . '</span><span>' . $b['pax'] . '</span></div><div><span>' . t('ticketLabel') . "</span><span>{$mode}</span></div>";
    } else {
        // custom trip: the country and the day plan are kept in the quote; older private trips list their destinations
        $names = ! empty($q['custom']) ? (string) ($q['country'] ?? '') : implode(', ', array_map(static fn ($x) => $byId[$x]['name'] ?? '', $b['destIds']));
        $lines = '<div><span>' . t('bPrivate') . '</span><span>' . e($names) . '</span></div><div><span>' . t('bStart') . '</span><span>' . ($b['date'] ? tanggal($b['date']) : '-') . '</span></div>' . (! empty($q['days']) ? '<div><span>' . t('lengthLabel') . '</span><span>' . t('daysN', [$q['days']]) . '</span></div>' : '') . '<div><span>' . t('bPax') . '</span><span>' . $b['pax'] . '</span></div><div><span>' . t('ticketLabel') . "</span><span>{$mode}</span></div>";
    }
    $people  = (int) ($b['kind'] === 'open' ? $b['qty'] : $b['pax']);
    $payNow  = $b['status'] === 'menunggu_pembayaran' ? $b['total'] : 0;
    // private trip: the quote is an estimate until the owner sends the final price (status leaves "permintaan")
    $estimate = $b['kind'] === 'private' && $b['status'] === 'permintaan';
    $final    = $b['kind'] === 'private' && ! $estimate;
?><div class="wrap" style="max-width:640px"><div class="page-head"><span class="badge badge-sea"><?= e(t('status')[$b['status']] ?? $b['status']) ?></span><h1 style="margin-top:10px"><?= t('bookingH1', [e($b['id'])]) ?></h1><p class="muted"><?= t('keepCode') ?></p></div>
    <div class="block"><div class="breakdown" style="border-top:0;margin-top:0"><?= $lines ?><?php if (! $final): ?><div><span><?= t('bLand') ?></span><span><?= rupiah($q['land'] ?? 0) ?></span></div><div><span><?= t('bTickets') ?></span><span><?= rupiah($q['tickets'] ?? 0) ?></span></div><?php if (! empty($q['surcharge'])): ?><div><span><?= t('pvSurchargeLine') ?></span><span><?= rupiah($q['surcharge']) ?></span></div><?php endif ?><?php endif ?>
      <?php if ($b['discount']): ?><div><span><?= t('discount', [e($b['promoCode'])]) ?></span><span>− <?= rupiah($b['discount']) ?></span></div><?php endif ?>
      <?php if ($b['pointsUsed']): ?><div><span><?= t('pointsOffLine') ?></span><span>− <?= rupiah($b['pointsUsed']) ?></span></div><?php endif ?>
      <div class="total"><span><?= $estimate ? t('estTotal') : ($final ? t('finalTotal') : t('total')) ?></span><span><?= rupiah($b['total']) ?></span></div>
      <?php if ($b['paidAt']): ?><div class="muted"><span><?= t('paidOn') ?></span><span><?= tanggal_jam($b['paidAt']) ?><?= $b['payMethod'] ? ' · ' . e(pay_method($b['payMethod'])) : '' ?></span></div><?php endif ?>
      <?php if ($payNow && $b['expiresAt']): ?><div class="muted"><span><?= t('payDeadline') ?></span><span><?= tanggal_jam($b['expiresAt']) ?></span></div><?php endif ?></div>
    <?php if ($b['kind'] === 'private' && $b['status'] === 'dibatalkan' && $b['ownerNote'] !== ''): ?><p class="note"><?= t('ctRejected', [e($b['ownerNote'])]) ?></p><?php endif ?>
    <?php if ($estimate): ?><p class="note"><?= t('privNote') ?></p>
    <?php elseif ($b['status'] === 'kedaluwarsa'): ?><p class="note"><?= t('expiredNote') ?></p>
    <?php elseif ($payNow > 0 && ! $b['mine']): ?><p class="note"><?= $me ? t('otherAccount') : t('loginToPay') ?></p><?php if (! $me): ?><a class="btn btn-sun btn-block" href="<?= login_url() ?>"><?= t('loginBtn') ?></a><?php else: ?><a class="btn btn-line btn-block" href="<?= u('bayar/' . rawurlencode($b['id'])) ?>"><?= t('switchAccount') ?></a><?php endif ?>
    <?php elseif ($payNow > 0): ?><button class="btn btn-sun btn-block" id="pay" data-id="<?= e($b['id']) ?>" data-total="<?= $payNow ?>"<?php if (\App\Libraries\Midtrans::ready()): ?> data-snap="<?= e(\App\Libraries\Midtrans::snapJs()) ?>" data-client-key="<?= e(\App\Libraries\Midtrans::clientKey()) ?>"<?php endif ?>><?= t('payAll', [rupiah($payNow)]) ?></button><?php endif ?>
    <?php if ($b['mine'] && in_array($b['status'], \App\Libraries\Trips::CANCELLABLE, true)): ?><button type="button" class="btn btn-line btn-block" id="cancelb" data-id="<?= e($b['id']) ?>" style="margin-top:10px"><?= t('cancelBooking') ?></button><p class="note" style="margin-top:8px"><?= t('cancelNote') ?></p><?php endif ?></div>

<?php if (! empty($q['itinerary'])): ?>
    <div class="block"><h2><?= t('ctItinerary') ?></h2><ol class="ct-itin"><?php foreach ($q['itinerary'] as $i => $d): ?>
      <li><strong><?= t('ctDayN', [$i + 1]) ?> · <?= e($d['city']) ?><?= $d['travelDay'] ? ' · ' . t('ctTravelDay') : '' ?></strong><?php if ($d['leg']): ?><small><?= t('ctLegLine', [e($d['leg']['from']), e($d['leg']['mode']), \App\Libraries\Trips::hours((float) $d['leg']['hours'])]) ?></small><br><?php endif ?>
        <?= $d['spots'] ? e(implode(', ', array_column($d['spots'], 'name'))) : '<span class="muted">' . t('ctFreeDay') . '</span>' ?></li>
    <?php endforeach ?></ol></div>
<?php endif ?>

<?php if ($active && $b['flights']): ?>
    <div class="block"><h2><?= t('flightsTitle') ?></h2><?php if ($b['ticketMode'] === 'self'): ?><p class="muted"><?= t('flightSelf') ?></p><?php endif ?>
      <div class="flights"><?= flight_cards($b['flights']) ?></div><p class="note"><?= t('flightLocal') ?></p></div>
<?php endif ?>

<?php if ($active && $b['mine']): ?>
    <form class="block" id="parts" data-code="<?= e($b['id']) ?>"<?= $saved ? ' data-saved="' . e(json_encode($saved, JSON_UNESCAPED_UNICODE)) . '"' : '' ?> novalidate><h2><?= t('partTitle') ?></h2><p class="muted"><?= t('partLead') ?></p>
      <?php for ($i = 0; $i < $people; $i++): $pp = $b['participants'][$i] ?? null; ?>
      <fieldset class="part"><legend><?= t('partN', [$i + 1]) ?></legend><div class="form-grid">
<?php if ($saved): ?>
        <label class="field full"><span><?= t('partFromSaved') ?></span><select class="input trv-pick"><option value="">—</option><?php foreach ($saved as $k => $x): ?><option value="<?= $k ?>"><?= e($x['name']) ?></option><?php endforeach ?></select></label>
<?php endif ?>
        <label class="field full"><span><?= t('partName') ?></span><input class="input" name="name" autocomplete="off" value="<?= e($pp['name'] ?? '') ?>"></label>
        <label class="field"><span><?= t('partPassport') ?></span><input class="input" name="passport" autocomplete="off" autocapitalize="characters" <?= $pp ? 'placeholder="' . e(t('partPassportKeep', [$pp['passport']])) . '"' : '' ?>></label>
        <label class="field"><span><?= t('partExpiry') ?></span><input class="input" type="date" name="passportExpiry" value="<?= e($pp['passportExpiry'] ?? '') ?>"></label>
        <label class="field"><span><?= t('partBirth') ?></span><input class="input" type="date" name="birthDate" value="<?= e($pp['birthDate'] ?? '') ?>"></label>
        <label class="check-row full"><input type="checkbox" name="save"><span><?= t('partSaveToList') ?></span></label>
      </div></fieldset>
      <?php endfor ?>
      <button class="btn btn-sun btn-block"><?= t('partSave') ?></button>
    </form>
<?php endif ?>

<?php if ($b['canReview'] && $b['mine']): ?>
    <form class="block" id="rv" data-code="<?= e($b['id']) ?>" novalidate><h2><?= t('reviewTitle') ?></h2><p class="muted"><?= t('reviewLead') ?></p>
      <div class="form-grid">
        <label class="field"><span><?= t('reviewName') ?></span><input class="input" name="name" maxlength="80"></label>
        <label class="field"><span><?= t('reviewRating') ?></span><select class="input" name="rating"><?php for ($s = 5; $s >= 1; $s--): ?><option value="<?= $s ?>"><?= str_repeat('★', $s) ?> · <?= t('stars', [$s]) ?></option><?php endfor ?></select></label>
        <label class="field full"><span><?= t('reviewBody') ?></span><textarea class="input" name="body" rows="4"></textarea></label>
      </div>
      <button class="btn btn-sun btn-block"><?= t('reviewSend') ?></button>
    </form>
<?php endif ?>
    <div style="height:60px"></div></div>
<?php endif;
$this->endSection() ?>
