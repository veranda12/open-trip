<?php
/**
 * Sign in, sign up, forgot password, new password and a failed email-verification link (public/js/app.js initAuth sends the
 * form to /api/account/*). Sign in and sign up also offer Google (GET /auth/google, Controllers/Auth.php).
 * @var string $mode login|register|forgot|reset|verify  @var string $next path to return to  @var string $token @var bool $valid (reset)
 * @var string $notice message from a failed Google sign-in  @var bool $google Google sign-in is configured
 */
$this->extend('layout');
$this->section('main');
$q    = '?next=' . rawurlencode($next);
$lead = ['login' => 'loginLead', 'register' => 'registerLead', 'forgot' => 'forgotLead', 'reset' => 'pwHint', 'verify' => 'authVerifyBad'][$mode];
$btn  = ['login' => 'loginBtn', 'register' => 'registerBtn', 'forgot' => 'forgotBtn', 'reset' => 'resetBtn', 'verify' => 'loginH1'][$mode];
?><div class="wrap" style="max-width:480px"><div class="page-head"><h1><?= t(['login' => 'loginH1', 'register' => 'registerH1', 'forgot' => 'forgotH1', 'reset' => 'resetH1', 'verify' => 'verifyH1'][$mode]) ?></h1><p class="muted"><?= t($lead) ?></p></div>
<?php if ($mode === 'verify'): ?>
    <div class="block"><a class="btn btn-sun btn-block" href="<?= u('masuk') . $q ?>"><?= t('loginH1') ?></a></div>
<?php elseif ($mode === 'reset' && ! $valid): ?>
    <div class="block"><p style="margin-top:0"><?= t('authResetBad') ?></p><a class="btn btn-line" href="<?= u('lupa-password') ?>"><?= t('forgotBtn') ?></a></div>
<?php else: ?>
<?php if ($notice !== ''): ?>    <p class="form-error" role="alert"><?= e($notice) ?></p>
<?php endif ?>
<?php if ($google && in_array($mode, ['login', 'register'], true)): ?>
    <a class="btn btn-line btn-block google-btn" href="auth/google?lang=<?= site_lang() ?>&amp;next=<?= rawurlencode($next) ?>"><svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.5 5.8c4.4-4.1 7.1-10.1 7.1-17.5z"/><path fill="#FBBC05" d="M10.5 28.7a14.5 14.5 0 0 1 0-9.4l-7.9-6.1a24 24 0 0 0 0 21.6l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.5-5.8c-2.1 1.4-4.8 2.3-8.4 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg><?= t('googleBtn') ?></a>
    <p class="muted auth-or"><span><?= t('orDivider') ?></span></p>
<?php endif ?>
    <form class="block" id="authf" data-mode="<?= $mode ?>" data-next="<?= e(base_url($next)) ?>" data-rel="<?= e($next) ?>"<?= $mode === 'reset' ? ' data-token="' . e($token) . '"' : '' ?> novalidate>
<?php if ($mode === 'register'): ?>
      <label class="field"><span><?= t('name') ?></span><input class="input" name="name" autocomplete="name" maxlength="120" required></label>
      <label class="field"><span><?= t('wa') ?></span><input class="input" name="wa" type="tel" inputmode="tel" autocomplete="tel" maxlength="30" required></label>
<?php endif ?>
<?php if ($mode !== 'reset'): ?>
      <label class="field"><span><?= t('emailLabel') ?></span><input class="input" name="email" type="email" autocomplete="<?= $mode === 'register' ? 'email' : 'username' ?>" maxlength="160" required></label>
<?php endif ?>
<?php if ($mode !== 'forgot'): ?>
      <label class="field"><span><?= t($mode === 'reset' ? 'newPwLabel' : 'pwLabel') ?></span><input class="input" name="password" type="password" autocomplete="<?= $mode === 'login' ? 'current-password' : 'new-password' ?>" minlength="<?= $mode === 'login' ? 1 : 8 ?>" maxlength="72" required><?php if ($mode === 'register'): ?><small class="muted"><?= t('pwHint') ?></small><?php endif ?></label>
<?php endif ?>
      <p class="form-error" role="alert" hidden></p>
      <button class="btn btn-sun btn-block"><?= t($btn) ?></button>
<?php if ($mode === 'login'): ?>
      <button type="button" class="btn btn-line btn-block" id="resend" hidden><?= t('resendBtn') ?></button>
<?php endif ?>
    </form>
    <p class="muted auth-links"><?php if ($mode === 'login'): ?><a href="<?= u('lupa-password') ?>"><?= t('forgotLink') ?></a> · <?= t('noAccount') ?> <a href="<?= u('daftar') . $q ?>"><?= t('toRegister') ?></a><?php elseif ($mode === 'register'): ?><?= t('haveAccount') ?> <a href="<?= u('masuk') . $q ?>"><?= t('toLogin') ?></a><?php else: ?><a href="<?= u('masuk') ?>"><?= t('toLogin') ?></a><?php endif ?></p>
<?php endif ?>
    <div style="height:60px"></div></div>
<?php $this->endSection() ?>
