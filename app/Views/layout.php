<?php

/**
 * @var string $page      home|trips|dests|country|trip|privates|custom|check|booking|auth|account|owner|notfound
 * @var string $lang      id|en
 * @var string $title
 * @var string $desc
 * @var array  $settings
 * @var string $data      JSON for #trip-data
 * @var string $i18n      JSON for #i18n (texts for public/js)
 * @var array  $seo       canonical, alternates[id,en], optional image, type, jsonld, noindex
 * @var array|null $me    logged-in customer (Customers::current())
 */
$brand  = $settings['brand'] ?: 'Jelajah Awan';
$wa     = preg_replace('/\D/', '', (string) $settings['whatsapp']);
$waHref = $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode(t('waHello')) : '#';
$waAttr = $wa ? ' target="_blank" rel="noopener"' : '';
$self   = e((string) current_url(true));
$tab    = ['home' => 'home', 'trips' => 'trip', 'trip' => 'trip', 'country' => 'trip', 'dests' => 'destinasi', 'privates' => 'private-trip', 'custom' => 'custom-trip', 'check' => 'cek-pesanan', 'faq' => 'faq', 'booking' => 'pesanan', 'owner' => 'owner'][$page] ?? '';
$bottom = ['home' => 'home', 'trip' => 'trip', 'destinasi' => 'trip', 'private-trip' => 'private', 'custom-trip' => 'custom', 'cek-pesanan' => 'pesanan', 'pesanan' => 'pesanan'][$tab] ?? '';
$nav    = static fn($t) => $tab === $t ? ' aria-current="page"' : '';
$bnav   = static fn($t) => $bottom === $t ? ' aria-current="page"' : '';
$body   = trim(($page === 'home' ? 'is-home' : '') . (! empty($hasBar) ? ' has-bar' : '') . ($page === 'owner' ? ' is-owner' : '') . ($page !== 'home' ? ' is-revealed' : ''));
$other  = $lang === 'en' ? 'id' : 'en';
$json   = static fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<!doctype html>
<html lang="<?= $lang ?>">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <base href="<?= e(rtrim(base_url(), '/') . '/') ?>">
  <title><?= e($title) ?></title>
  <link rel="icon" href="favicon.ico" sizes="48x48">
  <link rel="icon" type="image/png" sizes="32x32" href="favicon-32.png">
  <link rel="apple-touch-icon" href="apple-touch-icon.png">
  <meta name="description" content="<?= e($desc) ?>">
  <?php if (! empty($seo['noindex'])): ?>
    <meta name="robots" content="noindex">
  <?php else: ?>
    <link rel="canonical" href="<?= e($seo['canonical']) ?>">
    <link rel="alternate" hreflang="id" href="<?= e($seo['alternates']['id']) ?>">
    <link rel="alternate" hreflang="en" href="<?= e($seo['alternates']['en']) ?>">
    <link rel="alternate" hreflang="x-default" href="<?= e($seo['alternates']['id']) ?>">
  <?php endif ?>
  <meta property="og:site_name" content="<?= e($brand) ?>">
  <meta property="og:title" content="<?= e($title) ?>">
  <meta property="og:description" content="<?= e($desc) ?>">
  <meta property="og:type" content="<?= e($seo['type'] ?? 'website') ?>">
  <meta property="og:url" content="<?= e($seo['canonical']) ?>">
  <meta property="og:image" content="<?= e(base_url($seo['image'] ?? 'img/hero-1600.jpg')) ?>">
  <meta property="og:locale" content="<?= $lang === 'en' ? 'en_US' : 'id_ID' ?>">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="theme-color" content="#0b2233">
  <link rel="preload" href="fonts/instrument-serif-400.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="fonts/hanken-400.woff2" as="font" type="font/woff2" crossorigin>
  <?php if ($page === 'home'): ?>
    <link rel="preload" as="image" href="img/hero-m-720.webp" media="(max-aspect-ratio: 1/1)">
    <link rel="preload" as="image" href="img/hero-1600.webp" media="(min-aspect-ratio: 1/1)">
    <link rel="preload" as="image" href="img/sky-plate.jpg">
    <link rel="preload" as="image" href="img/plane-front-1024.webp" media="(pointer: coarse), (max-width: 599px), (max-height: 599px)">
    <link rel="preload" as="image" href="img/plane-front-2048.webp" media="(pointer: fine) and (min-width: 600px) and (min-height: 600px)">
  <?php endif ?>
  <link rel="stylesheet" href="css/site.css">
  <script>
    document.documentElement.classList.add('js');
  </script>
  <?php if (! empty($seo['jsonld'])): ?>
    <script type="application/ld+json">
      <?= $json($seo['jsonld']) ?>
    </script>
  <?php endif ?>
</head>

<body class="<?= $body ?>" data-page="<?= e($page) ?>">
  <?php if ($page === 'home'): ?>
    <div id="intro" class="intro" aria-hidden="true">
      <canvas></canvas>
      <div class="intro-white"></div>
      <div class="intro-black"></div>
      <button class="intro-skip" type="button" tabindex="-1"><?= t('introSkip') ?></button>
    </div>
    <script>
      /* intro plays once per visit; later visits to the home page show it straight away */
      try {
        if (sessionStorage.getItem('ja-intro')) {
          document.getElementById('intro').remove();
          document.body.classList.add('is-revealed');
        }
      } catch (e) {}
    </script>
  <?php endif ?>

  <a class="skip-link" href="<?= $self ?>#main"><?= t('skip') ?></a>
  <header class="topbar" id="topbar">
    <a class="brand" href="<?= u() ?>"><img class="brand-mark" src="img/logo.png" alt="" width="32" height="32"><span data-brand><?= e($brand) ?></span></a>
    <nav class="nav" aria-label="Menu">
      <a href="<?= u('trip') ?>" <?= $nav('trip') ?>><?= t('navTrips') ?></a>
      <a href="<?= u('private-trip') ?>" <?= $nav('private-trip') ?>><?= t('navPrivTrip') ?></a>
      <a href="<?= u('destinasi') ?>" <?= $nav('destinasi') ?>><?= t('navDests') ?></a>
      <a href="<?= u('custom-trip') ?>" <?= $nav('custom-trip') ?>><?= t('navPrivate') ?></a>
      <a href="<?= u('cek-pesanan') ?>" <?= $nav('cek-pesanan') ?>><?= t('navCheck') ?></a>
      <a href="<?= u('faq') ?>" <?= $nav('faq') ?>><?= t('navFaq') ?></a>
    </nav>
    <a class="btn btn-sun btn-sm nav-cta" href="<?= u('trip') ?>"><?= t('ctaFind') ?></a>
    <?php if ($page !== 'owner'): ?>
      <a class="acct-link" href="<?= u(empty($me) ? 'masuk' : 'akun') ?>" <?= in_array($page, ['account', 'auth'], true) ? ' aria-current="page"' : '' ?>><?= empty($me) ? t('navLogin') : t('navAccount') ?></a>
      <a class="lang-switch" href="<?= e($seo['alternates'][$other] ?? base_url($other === 'en' ? 'en' : '')) ?>" hreflang="<?= $other ?>" lang="<?= $other ?>" aria-label="<?= e(t('langSwitchAria')) ?>"><?= t('langSwitch') ?></a>
    <?php endif ?>
  </header>

  <main id="main" tabindex="-1"><?= $this->renderSection('main') ?></main>
  <?php // trips to suggest right above the footer, on pages where someone is still choosing
  $recs = in_array($page, ['trips', 'trip', 'country', 'dests', 'privates', 'custom', 'check', 'booking', 'faq', 'notfound'], true) ? recommend_trips($published, $p ?? null, 4) : [];
  if ($recs): ?>
    <section class="section recs" aria-labelledby="recs-h">
      <div class="wrap">
        <div class="section-head">
          <h2 id="recs-h"><?= t(! empty($p) ? 'recsSimilar' : 'recsTitle') ?></h2><a class="btn btn-line btn-sm" href="<?= u('trip') ?>"><?= t('recsAll') ?></a>
        </div>
        <div class="cards"><?php foreach ($recs as $r) echo trip_card($r, $state['destinations']) ?></div>
      </div>
    </section>
  <?php endif ?>

  <footer class="footer">
    <div class="footer-in">
      <div>
        <div class="brand brand-footer"><img class="brand-mark" src="img/logo.png" alt="" width="32" height="32"><span data-brand><?= e($brand) ?></span></div>
        <p class="muted"><?= t('footerAbout') ?></p>
        <?php if (! empty($settings['sample'])): ?> <p class="sample-note"><?= t('footerSample') ?></p>
        <?php endif ?>
      </div>
      <div>
        <h3><?= t('footerExplore') ?></h3>
        <a href="<?= u('trip') ?>"><?= t('navTrips') ?></a><a href="<?= u('private-trip') ?>"><?= t('navPrivTrip') ?></a><a href="<?= u('destinasi') ?>"><?= t('navDests') ?></a><a href="<?= u('custom-trip') ?>"><?= t('navPrivate') ?></a><a href="<?= u('cek-pesanan') ?>"><?= t('navCheck') ?></a>
      </div>
      <?php $social = array_filter(['Instagram' => $settings['instagram'], 'TikTok' => $settings['tiktok'], 'Facebook' => $settings['facebook'], 'YouTube' => $settings['youtube']]); ?>
      <?php if ($settings['phone'] !== '' || $settings['email'] !== '' || $social): ?>
        <div>
          <h3><?= t('footerContact') ?></h3>
          <?php if ($settings['phone'] !== ''): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $settings['phone'])) ?>"><?= e($settings['phone']) ?></a><?php endif ?>
          <?php if ($settings['email'] !== ''): ?><a href="mailto:<?= e($settings['email']) ?>"><?= e($settings['email']) ?></a><?php endif ?>
          <?php foreach ($social as $name => $url): ?><a href="<?= e($url) ?>" target="_blank" rel="noopener me"><?= $name ?></a><?php endforeach ?>
        </div>
      <?php endif ?>
      <div>
        <h3><?= t('footerHelp') ?></h3>
        <a href="<?= e($waHref) ?>" <?= $waAttr ?> data-wa>WhatsApp</a><a href="<?= u('faq') ?>"><?= t('faqLink') ?></a><a href="owner" class="owner-link" rel="nofollow"><?= t('ownerLink') ?></a>
      </div>
    </div>
  </footer>

  <nav class="bottomnav" aria-label="Menu">
    <a href="<?= u() ?>" data-tab="home" <?= $bnav('home') ?>><svg viewBox="0 0 24 24">
        <path d="M3 11 12 4l9 7v9h-6v-6H9v6H3z" />
      </svg><?= t('bnHome') ?></a>
    <a href="<?= u('trip') ?>" data-tab="trip" <?= $bnav('trip') ?>><svg viewBox="0 0 24 24">
        <path d="M2 16l20-6-2-3-7 2-6-5H5l3 6-4 1-2-2H1z" />
      </svg><?= t('bnTrip') ?></a>
    <a href="<?= u('private-trip') ?>" data-tab="private" <?= $bnav('private') ?>><svg viewBox="0 0 24 24">
        <path d="M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm7 0a3 3 0 1 0 0-6M3 20a6 6 0 0 1 12 0zm13-7a5 5 0 0 1 5 7h-4" />
      </svg><?= t('bnPrivTrip') ?></a>
    <a href="<?= u('custom-trip') ?>" data-tab="custom" <?= $bnav('custom') ?>><svg viewBox="0 0 24 24">
        <path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-8 9a8 8 0 0 1 16 0z" />
      </svg><?= t('bnPrivate') ?></a>
    <a href="<?= u('cek-pesanan') ?>" data-tab="pesanan" <?= $bnav('pesanan') ?>><svg viewBox="0 0 24 24">
        <path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM8 8h8M8 12h8" />
      </svg><?= t('bnOrders') ?></a>
  </nav>

  <a class="wa-float" href="<?= e($waHref) ?>" <?= $waAttr ?> data-wa aria-label="<?= e(t('chatWa')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true">
      <path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.5-3.9-4.7-4.1-.1-.2-1.1-1.5-1.1-2.8s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.4.6-.3.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1.1c.2-.3.4-.2.7-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.3z" />
    </svg></a>

  <div class="toast" id="toast" role="status" aria-live="polite"></div>
  <div class="modal" id="modal" hidden>
    <div class="modal-back" data-close></div>
    <div class="modal-card" role="dialog" aria-modal="true"></div>
  </div>

  <script id="trip-data" type="application/json">
    <?= $data ?>
  </script>
  <script id="i18n" type="application/json">
    <?= $i18n ?>
  </script>
  <script type="module" src="js/app.js"></script>
</body>

</html>
