<?php
/**
 * FAQ page: questions grouped by category (the owner edits them in the panel, tab FAQ).
 * @var array $faqs {id, category, question, answer} in the owner's order
 */
$this->extend('layout');
$this->section('main');
$groups = [];
foreach ($faqs as $f) {
    $groups[$f['category']][] = $f;
}
$wa     = preg_replace('/\D/', '', (string) $settings['whatsapp']);
$cats = array_values(array_filter(\App\Libraries\Trips::FAQ_CATEGORIES, static fn ($c) => isset($groups[$c])));
?><div class="wrap" style="max-width:860px"><div class="page-head"><h1><?= t('faqTitle') ?></h1><p class="muted"><?= t('faqLead') ?></p>
<?php if (count($cats) > 1): ?>
    <nav class="faq-nav" aria-label="<?= e(t('faqTitle')) ?>"><?php foreach ($cats as $c): ?><a href="<?= u('faq') ?>#faq-<?= $c ?>"><?= t('faqCat_' . $c) ?></a><?php endforeach ?></nav>
<?php endif ?>
  </div>
<?php foreach ($cats as $c): ?>
  <section class="faq faq-group" id="faq-<?= $c ?>"><h2><?= t('faqCat_' . $c) ?></h2>
<?php foreach ($groups[$c] as $f): ?>
    <details><summary><?= e($f['question']) ?></summary><p><?= e($f['answer']) ?></p></details>
<?php endforeach ?>
  </section>
<?php endforeach ?>
<?php if (! $faqs): ?><div class="block"><p class="muted" style="margin:0"><?= t('faqEmpty') ?></p></div><?php endif ?>
  <div class="block faq-help"><div><strong><?= t('faqStillTitle') ?></strong><p class="muted" style="margin:2px 0 0"><?= t('faqStillText') ?></p></div><?php if ($wa): ?><a class="btn btn-sun" href="https://wa.me/<?= $wa ?>?text=<?= rawurlencode(t('waHello')) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif ?></div>
  <div style="height:40px"></div></div>
<?php $this->endSection() ?>
