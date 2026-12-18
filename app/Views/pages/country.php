<?php
/** @var array $state @var array $published @var array $c country @var array $dests @var array $pkgs @var int $min */
$this->extend('layout');
$this->section('main');
?><div class="wrap"><div class="page-head"><h1><?= t('countryH1', [e($c['name'])]) ?></h1>
    <p class="muted"><?= $pkgs ? t('countryLead', [count($pkgs), rupiah($min), e(implode(', ', array_column($dests, 'name')))]) : t('countryNoPkg', [e($c['name'])]) ?></p></div>
    <?php if ($pkgs): ?><h2 style="font-size:30px"><?= t('countryPkgs') ?></h2><div class="cards"><?php foreach ($pkgs as $p) echo trip_card($p, $state['destinations']) ?></div>
    <?php else: ?><a class="btn btn-line" href="<?= u('custom-trip') ?>"><?= t('tryPrivate') ?></a><?php endif ?>
    <h2 style="font-size:30px;margin-top:36px"><?= t('countryDests', [e($c['name'])]) ?></h2>
    <div class="dests"><?php foreach ($dests as $d) echo dest_tile($d, $published, $state['destinations']) ?></div>
    <div style="height:60px"></div></div>
<?php $this->endSection() ?>
