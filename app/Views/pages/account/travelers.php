<?php /** @var array $travelers  CustomerData::travelers (passport masked) */ ?>
<section class="block"><h2><?= t('acc_travelers') ?></h2><p class="muted"><?= t('travelersLead') ?></p>
  <p class="muted" id="tvl-empty" style="margin:0"<?= $travelers ? ' hidden' : '' ?>><?= t('travelersNone') ?></p>
  <ul class="orders-list" id="tvl">
<?php foreach ($travelers as $x): ?>
    <li class="order-row" data-t="<?= e(json_encode($x, JSON_UNESCAPED_UNICODE)) ?>"><div><strong><?= e($x['name']) ?></strong><div class="muted order-meta"><?= t('partPassport') ?> <?= e($x['passport']) ?> · <?= t('travelerExp', [tanggal($x['passportExpiry'])]) ?> · <?= tanggal($x['birthDate']) ?></div></div>
      <div class="order-side"><button type="button" class="btn btn-line btn-sm" data-tedit><?= t('edit') ?></button><button type="button" class="btn btn-line btn-sm" data-tdel><?= t('delete') ?></button></div></li>
<?php endforeach ?>
  </ul>
</section>
<form class="block" id="tvf" data-id="" novalidate><h2 id="tvf-h"><?= t('travelerAdd') ?></h2><div class="form-grid">
  <label class="field full"><span><?= t('partName') ?></span><input class="input" name="name" autocomplete="off" maxlength="120"></label>
  <label class="field"><span><?= t('partPassport') ?></span><input class="input" name="passport" autocomplete="off" autocapitalize="characters" maxlength="20"></label>
  <label class="field"><span><?= t('partExpiry') ?></span><input class="input" type="date" name="passportExpiry"></label>
  <label class="field"><span><?= t('partBirth') ?></span><input class="input" type="date" name="birthDate"></label>
</div><p class="form-error" role="alert" hidden></p><button class="btn btn-sun"><?= t('travelerSave') ?></button> <button type="button" class="btn btn-line" id="tvf-cancel" hidden><?= t('cancel') ?></button></form>
