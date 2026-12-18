<?php /** @var int $balance  @var array $history */ ?>
<div class="block ac-balance"><span class="muted"><?= t('pointsBalance') ?></span><strong><?= number_format($balance, 0, ',', '.') ?></strong>
  <p class="muted" style="margin:6px 0 0"><?= t('pointsRules', [\App\Libraries\Points::EARN_PERCENT, \App\Libraries\Points::MAX_REDEEM_PERCENT]) ?></p></div>
<section class="block"><h2><?= t('pointsHistory') ?></h2>
<?php if (! $history): ?>
  <p class="muted" style="margin:0"><?= t('pointsNone') ?></p>
<?php else: ?>
  <ul class="orders-list">
<?php foreach ($history as $h): ?>
    <li class="order-row"><div><a class="order-title" href="<?= u('pesanan/' . rawurlencode($h['bookingId'])) ?>"><?= e($h['title'] ?: t('bPrivate')) ?></a><div class="muted order-meta"><?= e($h['bookingId']) ?> · <?= tanggal($h['date']) ?> · <?= t($h['points'] > 0 ? 'pointsEarned' : 'pointsUsed') ?></div></div><strong class="order-total <?= $h['points'] > 0 ? 'pts-plus' : 'pts-minus' ?>"><?= $h['points'] > 0 ? '+' : '−' ?><?= number_format(abs($h['points']), 0, ',', '.') ?></strong></li>
<?php endforeach ?>
  </ul>
<?php endif ?>
</section>
