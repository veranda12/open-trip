<?php
/**
 * First render of the custom trip page: photo banner, direction, the list of countries and an empty plan. Once a country is
 * picked, public/js/app.js (initCustom) builds the days with the same markup and the rules of public/js/customtrip.js.
 * @var array $state @var string $dir @var string $want country id from ?country= (picked by app.js) @var string $hero banner photo
 */
$this->extend('layout');
$this->section('main');
$list = array_values(array_filter($state['custom'] ?? [], static fn($c) => $c['direction'] === $dir));
?>
<div class="wrap" data-want="<?= e($want) ?>">
    <section class="ph"><img src="<?= e($hero) ?>" alt="" fetchpriority="high">
        <div>
            <h1><?= t('ctH1') ?></h1>
            <p><?= t('ctLead') ?></p>
        </div>
    </section>
    <div class="pv ct">
        <aside class="pf block">
            <h3><?= t('fDir') ?></h3>
            <div class="seg" role="group"><button type="button" data-dir="out" aria-pressed="<?= $dir === 'out' ? 'true' : 'false' ?>"><?= dir_long('out') ?></button><button type="button" data-dir="in" aria-pressed="<?= $dir === 'in' ? 'true' : 'false' ?>"><?= dir_long('in') ?></button></div>
            <h3><?= t('ctPickCountry') ?></h3>
            <?php if ($list): ?>
                <div class="ct-countries"><?php foreach ($list as $c): ?><button type="button" class="ct-country" data-country="<?= e($c['id']) ?>" aria-pressed="false"><?php if ($c['image']): ?><img src="<?= e($c['image']) ?>" alt="" loading="lazy"><?php endif ?><span><strong><?= e($c['name']) ?></strong><small><?= t('daysN', [$c['minDays'] . '-' . $c['maxDays']]) ?></small></span></button><?php endforeach ?></div>
            <?php else: ?>
                <p class="muted"><?= t('ctNoCountries') ?></p>
            <?php endif ?>
        </aside>
        <div class="ct-plan">
            <div class="empty block">
                <p><?= t('ctChooseFirst') ?></p>
            </div>
        </div>
        <aside class="book">
            <h2><?= t('summary') ?></h2>
            <p class="muted" style="font-size:14px"><?= t('ctChooseFirst') ?></p>
        </aside>
    </div>
</div>

<?php $this->endSection() ?>