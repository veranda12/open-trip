<?php /** @var array $paid paid bookings (canReview)  @var array $reviews rows of reviews with the booking title */
$todo = array_values(array_filter($paid, static fn ($b) => $b['canReview'])); ?>
<?php if ($todo): ?>
<section class="block"><h2><?= t('reviewTodo') ?></h2><ul class="orders-list">
<?php foreach ($todo as $b): ?>
  <li class="order-row"><div><strong><?= e($b['title']) ?></strong><div class="muted order-meta"><?= e($b['id']) ?> · <?= tanggal($b['date']) ?></div></div><a class="btn btn-sun btn-sm" href="<?= u('pesanan/' . rawurlencode($b['id'])) ?>#rv"><?= t('reviewWrite') ?></a></li>
<?php endforeach ?></ul></section>
<?php endif ?>
<section class="block"><h2><?= t('reviewMine') ?></h2>
<?php if (! $reviews): ?>
  <p class="muted" style="margin:0"><?= t('reviewNone') ?></p>
<?php else: ?>
  <div class="reviews"><?php foreach ($reviews as $r): ?><div class="review"><div class="review-top"><strong><?= e($r['title']) ?></strong><?= stars((int) $r['rating']) ?></div><p><?= nl2br(e($r['body'])) ?></p><small class="muted"><?= tanggal($r['created_at']) ?> · <span class="badge<?= $r['approved'] ? ' badge-sea' : '' ?>"><?= t($r['approved'] ? 'reviewLive' : 'reviewPending') ?></span></small></div><?php endforeach ?></div>
<?php endif ?>
</section>
