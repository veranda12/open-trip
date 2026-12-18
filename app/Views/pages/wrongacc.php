<?php
/**
 * Payment link (invoice email) opened while signed in with another account than the one that made the booking: a short "not yours,
 * sign in with the right account" gate. @var string $code @var string $ownerMask masked email of the booking's account @var string $next
 */
$this->extend('layout');
$this->section('main');
?><div class="wrap gate"><div class="gate-card">
    <div class="gate-ico" aria-hidden="true"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4.5" y="10.5" width="15" height="10" rx="2.5"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/><circle cx="12" cy="15.5" r="1.2" fill="currentColor"/></svg></div>
    <h1><?= t('wrongAccTitle') ?></h1>
    <p><?= t('wrongAccText', [e($code)]) ?></p>
    <button type="button" class="btn btn-sun btn-block" id="switchacc" data-next="<?= e($next) ?>"><?= t('wrongAccBtn') ?></button>
    <small class="muted"><?= t('wrongAccHint', [e($ownerMask)]) ?></small>
  </div></div>
<?php $this->endSection() ?>
