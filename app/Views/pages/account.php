<?php
/**
 * Customer account: a dark title band with breadcrumb, a side card (who, points, menu, sign out) and the section next to it.
 * Sections live in pages/account/<section>.php and get $sdata (see Pages::account) plus $me. public/js/app.js initAccount
 * handles the forms of every section and #logout.
 * @var array $me  @var string $section dashboard|orders|tickets|reviews|favorites|points|travelers|profile  @var array $sdata
 */
$this->extend('layout');
$this->section('main');
$title = t('acc_' . $section);
$icon  = static fn (string $d) => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$menu  = [
    'main' => ['dashboard' => ['', '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>'],
        'orders'    => ['pesanan', '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16M9 15l2 2 4-4"/>'],
        'tickets'   => ['tiket', '<path d="M3 9a2 2 0 0 0 0 6v3a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-3a2 2 0 0 1 0-6V6a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1z"/><path d="M14 5v14" stroke-dasharray="2 3"/>'],
        'reviews'   => ['ulasan', '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>'],
        'favorites' => ['favorit', '<path d="M12 20s-7.5-4.6-9.2-9.3C1.6 7.2 3.6 4 7 4c2 0 3.5 1.1 5 3 1.5-1.9 3-3 5-3 3.4 0 5.4 3.2 4.2 6.7C19.5 15.4 12 20 12 20z"/>']],
    'acct' => ['points'    => ['poin', '<circle cx="12" cy="12" r="9"/><path d="M12 7v10M9.5 9.5c0-1 1.1-1.7 2.5-1.7s2.5.7 2.5 1.7-1.1 1.5-2.5 1.8-2.5.8-2.5 1.8 1.1 1.7 2.5 1.7 2.5-.7 2.5-1.7"/>'],
        'travelers' => ['traveler', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14.5A6.5 6.5 0 0 1 21.5 20"/>'],
        'profile'   => ['profil', '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>']],
];
?><div class="ac-hero"><div class="wrap">
    <nav class="ac-crumb" aria-label="<?= e(t('crumbAria')) ?>"><a href="<?= u() ?>"><?= t('crumbHome') ?></a><span aria-hidden="true">›</span><a href="<?= u('akun') ?>"><?= t('accountH1') ?></a><?php if ($section !== 'dashboard'): ?><span aria-hidden="true">›</span><span aria-current="page"><?= e($title) ?></span><?php endif ?></nav>
    <h1><?= e($title) ?></h1>
  </div></div>
  <div class="wrap ac">
    <aside class="ac-side">
      <div class="ac-me"><?= account_avatar($me) ?>
        <div class="ac-who"><strong><?= e($me['name']) ?></strong><span><?= t('accSince', [tanggal($me['since'])]) ?></span>
          <a class="ac-pts" href="<?= u('akun/poin') ?>"><?= t('pointsN', [number_format($sdata['balance'], 0, ',', '.')]) ?></a></div></div>
      <nav class="ac-nav" aria-label="<?= e(t('accMenuAria')) ?>">
<?php foreach ($menu as $group => $items): ?>
        <p class="ac-group"><?= t('accGroup_' . $group) ?></p>
<?php foreach ($items as $k => [$path, $svg]): ?>
        <a href="<?= u('akun' . ($path === '' ? '' : '/' . $path)) ?>"<?= $section === $k ? ' aria-current="page"' : '' ?>><?= $icon($svg) ?><?= t('acc_' . $k) ?></a>
<?php endforeach ?>
<?php endforeach ?>
        <button type="button" id="logout"><?= $icon('<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>') ?><?= t('logoutBtn') ?></button>
      </nav>
    </aside>
    <div class="ac-main"><?= view('pages/account/' . $section, $sdata + ['me' => $me, 'state' => $state]) ?></div>
  </div>
<?php $this->endSection() ?>
