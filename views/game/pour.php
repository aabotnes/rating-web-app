<?php
use App\Games;

/** @var array $game @var array $items */
?>
<h1>🫗 <?= e(t('pour.title')) ?></h1>
<div class="alert alert-info"><?= e(t('pour.warning')) ?></div>
<section class="card">
  <ol class="pour-list">
    <?php foreach ($items as $i): ?>
      <li class="<?= (int) $i['done'] === 1 ? 'is-done' : '' ?><?= (int) $game['current_item_id'] === (int) $i['id'] ? ' is-current' : '' ?>">
        <span class="code-badge big"><?= e($i['code'] ?? '?') ?></span>
        <?php if ($pic = App\ItemPictures::url($game, $i)): ?><img class="item-thumb" src="<?= e($pic) ?>" alt="" loading="lazy"><?php endif ?>
        <span><strong><?= e($i['name']) ?></strong><?php if ($i['details']): ?> <span class="muted small"><?= e($i['details']) ?></span><?php endif ?></span>
        <span class="muted small"><?= (int) $game['current_item_id'] === (int) $i['id'] ? '◀ ' . e(t('pour.now')) : ((int) $i['done'] === 1 ? '✓' : '') ?></span>
      </li>
    <?php endforeach ?>
  </ol>
</section>
<p><a class="btn" href="<?= e(url('/g/' . $game['id'])) ?>">← <?= e(t('pour.back')) ?></a></p>
