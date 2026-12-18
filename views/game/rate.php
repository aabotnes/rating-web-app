<?php
use App\Games;

/** @var array $game @var array $person @var array $item @var array $criteria @var array $given */
$backTo = $back === 'results' ? 'results' : 'play';
?>
<div class="rate-page">
  <p class="rate-who"><span class="dot dot-big c-<?= e($person['color']) ?>" aria-hidden="true"></span> <?= e(t('rate.turn', ['name' => $person['name']])) ?></p>
  <div class="item-hero">
    <span class="muted small"><?= e(mb_convert_case(Games::noun($game), MB_CASE_TITLE)) ?></span>
    <strong class="item-title"><?= e(Games::itemTitle($game, $item)) ?></strong>
    <?php if ((int) $game['blind'] !== 1 && $item['details']): ?><span class="muted"><?= e($item['details']) ?></span><?php endif ?>
    <?php if ((int) $game['blind'] !== 1 && ($pic = App\ItemPictures::url($game, $item))): ?><img class="item-picture is-small" src="<?= e($pic) ?>" alt=""><?php endif ?>
  </div>
  <?php if ($given): ?><p class="muted small center"><?= e(t('rate.already')) ?></p><?php endif ?>
  <?= App\View::partial('game/_pad', compact('game', 'person', 'item', 'criteria', 'given', 'backTo')) ?>
  <div class="rate-foot">
    <a class="btn" href="<?= e(url('/g/' . $game['id'] . ($backTo === 'results' ? '/results' : ''))) ?>"><?= e(t('common.cancel')) ?></a>
    <form method="post" action="<?= e(url('/g/' . $game['id'] . '/pass/' . $person['id'])) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="item" value="<?= (int) $item['id'] ?>">
      <input type="hidden" name="back" value="<?= e($backTo) ?>">
      <button class="btn"><?= e(t('rate.pass')) ?></button>
    </form>
  </div>
</div>
