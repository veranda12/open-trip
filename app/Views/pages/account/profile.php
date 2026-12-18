<?php /** @var array $me */ ?>
<?php if ($me['wa'] === ''): ?>
<div class="block ac-alert"><h2><?= t('waNeedTitle') ?></h2><p class="muted" style="margin:0"><?= t('waNeedText') ?></p></div>
<?php endif ?>
<section class="block"><h2><?= t('photoTitle') ?></h2>
  <div class="ac-photo"><?= account_avatar($me, 'ac-av ac-av-lg') ?>
    <div><label class="btn btn-line btn-sm" for="photo-in"><?= t('photoChange') ?></label><input type="file" id="photo-in" accept="image/jpeg,image/png,image/webp" hidden>
      <?php if ($me['photo'] !== ''): ?><button type="button" class="btn btn-line btn-sm" id="photo-rm"><?= t('photoRemove') ?></button><?php endif ?>
      <p class="muted" style="margin:8px 0 0;font-size:13px"><?= t('photoHint') ?></p><p class="form-error" id="photo-err" role="alert" hidden></p></div></div></section>
<form class="block" id="profile" novalidate><h2><?= t('personalInfo') ?></h2><div class="form-grid">
  <label class="field"><span><?= t('name') ?></span><input class="input" name="name" autocomplete="name" maxlength="120" value="<?= e($me['name']) ?>"></label>
  <label class="field"><span><?= t('wa') ?></span><input class="input" name="wa" type="tel" inputmode="tel" autocomplete="tel" maxlength="30" value="<?= e($me['wa']) ?>"></label>
  <label class="field full"><span><?= t('emailLabel') ?> <span class="badge badge-sea"><?= t('emailVerified') ?></span></span><input class="input" type="email" value="<?= e($me['email']) ?>" disabled><small class="muted"><?= t('emailFixedHint') ?></small></label>
  <label class="field full"><span><?= t('addressLabel') ?></span><input class="input" name="address" autocomplete="street-address" maxlength="255" value="<?= e($me['address']) ?>"></label>
</div><p class="form-error" role="alert" hidden></p><button class="btn btn-sun"><?= t('saveProfile') ?></button></form>
<?php if ($me['hasPw']): // accounts made with Google have no password to change ?>
<form class="block" id="chpw" novalidate><h2><?= t('changePwTitle') ?></h2>
  <input type="text" name="username" autocomplete="username" value="<?= e($me['email']) ?>" hidden>
  <div class="form-grid">
    <label class="field"><span><?= t('curPwLabel') ?></span><input class="input" name="current" type="password" autocomplete="current-password" maxlength="72"></label>
    <label class="field"><span><?= t('newPwLabel') ?></span><input class="input" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72"><small class="muted"><?= t('pwHint') ?></small></label>
  </div><p class="form-error" role="alert" hidden></p><button class="btn btn-line"><?= t('changePwBtn') ?></button></form>
<?php else: ?>
<div class="block"><h2><?= t('changePwTitle') ?></h2><p class="muted" style="margin:0"><?= t('accGoogleNote') ?></p></div>
<?php endif ?>
