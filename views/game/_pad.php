<?php
use App\Scale;

/**
 * The rating pad: one row of choices per criterion.
 * One criterion with buttons: a tap saves. Several criteria or a slider: pick, then Save.
 *
 * @var array $game @var array $person @var array $item @var array $criteria @var array $given
 * @var string $backTo  'play' | 'results'
 */
$scale = $game['scale_def'];
$options = Scale::options($scale);
$slider = Scale::usesSlider($scale);
$oneTap = count($criteria) === 1 && !$slider;
$action = url('/g/' . $game['id'] . '/rate/' . $person['id']);
$tiers = $scale['type'] === 'tiers';
if ($tiers && count($criteria) === 1) {
    echo App\View::partial('game/_tierboard', ['game' => $game, 'person' => $person, 'item' => $item,
        'criterion' => $criteria[0], 'backTo' => $backTo ?? 'play']);
    return;
}
?>
<form method="post" action="<?= e($action) ?>" class="pad<?= $oneTap ? ' pad-onetap' : '' ?>" data-pad>
  <?= csrf_field() ?>
  <input type="hidden" name="item" value="<?= (int) $item['id'] ?>">
  <input type="hidden" name="back" value="<?= e($backTo ?? 'play') ?>">
  <?php foreach ($criteria as $c): $cid = (int) $c['id']; $cur = $given[$cid] ?? null; ?>
    <fieldset class="pad-row">
      <?php if (count($criteria) > 1): ?><legend><?= e($c['name']) ?><?php if ((float) $c['weight'] != 1): ?> <span class="muted small">×<?= e(Scale::number((float) $c['weight'], 2)) ?></span><?php endif ?></legend><?php endif ?>
      <?php if ($slider): ?>
        <div class="pad-slider">
          <input type="range" name="v[<?= $cid ?>]" min="<?= e($scale['min']) ?>" max="<?= e($scale['max']) ?>" step="<?= e($scale['step']) ?>"
                 value="<?= e($cur ?? round(($scale['min'] + $scale['max']) / 2)) ?>" data-slider aria-label="<?= e($c['name']) ?>">
          <output class="pad-value" data-slider-out><?= e($cur !== null ? Scale::label($scale, $cur) : '?') ?></output>
        </div>
      <?php elseif ($oneTap): ?>
        <div class="pad-buttons<?= $tiers ? ' is-tiers' : '' ?> n-<?= count($options) ?>">
          <?php foreach ($options as $k => [$v, $label]): ?>
            <button name="v[<?= $cid ?>]" value="<?= e($v) ?>" class="pad-btn<?= $cur !== null && abs($cur - $v) < 0.001 ? ' is-picked' : '' ?><?= $tiers ? ' tier-' . $k : '' ?>"><?= e($label) ?></button>
          <?php endforeach ?>
        </div>
      <?php else: ?>
        <div class="pad-buttons<?= $tiers ? ' is-tiers' : '' ?> n-<?= count($options) ?>">
          <?php foreach ($options as $k => [$v, $label]): ?>
            <label class="pad-btn<?= $tiers ? ' tier-' . $k : '' ?>"><input type="radio" name="v[<?= $cid ?>]" value="<?= e($v) ?>"<?= $cur !== null && abs($cur - $v) < 0.001 ? ' checked' : '' ?> required><span><?= e($label) ?></span></label>
          <?php endforeach ?>
        </div>
      <?php endif ?>
    </fieldset>
  <?php endforeach ?>
  <?php if (!$oneTap): ?>
    <button class="btn btn-primary btn-big pad-save">✓ <?= e(t('rate.save')) ?></button>
  <?php endif ?>
</form>
