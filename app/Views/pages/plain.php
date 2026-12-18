<?php
/** Owner panel shell (owner.js fills #main) and the 404 page. @var string $page */
$this->extend('layout');
$this->section('main');
if ($page === 'notfound'): ?><div class="wrap empty"><h1><?= t('notFound') ?></h1><a class="btn btn-line" href="<?= u('trip') ?>"><?= t('seeTrips') ?></a></div><?php endif;
$this->endSection() ?>
