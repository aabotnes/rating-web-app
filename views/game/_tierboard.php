<?php
use App\Games;
use App\ItemPictures;

/**
 * Tier list board: every item this person has placed so far, plus the one in play.
 * Tap (or drag) to place and rearrange; Save sends the whole board.
 * Without JavaScript the tier labels still work as plain buttons for the item in play.
 *
 * @var array $game @var array $person @var array $item @var array $criterion @var string $backTo
 */
$gid = (int) $game['id'];
$cid = (int) $criterion['id'];
$blind = (int) $game['blind'] === 1 && $game['status'] !== 'finished';
$placed = Games::placed($game, (int) $person['id'], $cid);
$byValue = [];
$currentPlaced = false;
foreach ($placed as $row) {
    $byValue[(string) (float) $row['value']][] = $row;
    if ((int) $row['id'] === (int) $item['id']) {
        $currentPlaced = true;
    }
}
$chip = static function (array $it, ?float $value) use ($game, $blind, $item): string {
    $isCur = (int) $it['id'] === (int) $item['id'];
    $title = Games::itemTitle($game, $it);
    $pic = $blind ? null : ItemPictures::url($game, $it);
    // No picture (or blind): show a letter. Blind games have their code; otherwise the letter of its place in play.
    $letter = $blind && ($it['code'] ?? '') !== '' ? (string) $it['code'] : Games::code((int) $it['play_pos']);
    $inner = $pic
        ? '<img src="' . e($pic) . '" alt="" draggable="false">'
        : '<span class="tb-text is-short">' . e($letter) . '</span>';
    return '<button type="button" class="tb-chip' . ($pic ? ' has-pic' : '') . ($isCur ? ' is-current is-selected' : '') . '" data-chip title="' . e($title) . '">'
        . $inner
        . '<input type="hidden" name="t[' . (int) $it['id'] . ']" value="' . ($value === null ? '' : e($value)) . '">'
        . '</button>';
};
$rateUrl = url('/g/' . $gid . '/rate/' . $person['id']);
?>
<form method="post" action="<?= e(url('/g/' . $gid . '/tiers/' . $person['id'])) ?>" class="tierboard" data-tierboard>
  <?= csrf_field() ?>
  <input type="hidden" name="item" value="<?= (int) $item['id'] ?>">
  <input type="hidden" name="back" value="<?= e($backTo) ?>">
  <div class="tb-rows is-tiers">
    <?php foreach ($game['scale_def']['tiers'] as $k => [$label, $value]): ?>
      <div class="tb-row tier-<?= (int) $k ?>" data-tier-value="<?= e($value) ?>">
        <button class="tb-label" formaction="<?= e($rateUrl) ?>" name="v[<?= $cid ?>]" value="<?= e($value) ?>" data-tier-label><?= e($label) ?></button>
        <div class="tb-zone" data-zone>
          <?php foreach ($byValue[(string) (float) $value] ?? [] as $row): ?><?= $chip($row, (float) $row['value']) ?><?php endforeach ?>
        </div>
      </div>
    <?php endforeach ?>
  </div>
  <div class="tb-tray<?= $currentPlaced ? ' is-empty' : '' ?>" data-tier-value="">
    <span class="tb-tray-label muted small"><?= e(t('tiers.unplaced')) ?></span>
    <div class="tb-zone" data-zone><?php if (!$currentPlaced): ?><?= $chip($item, null) ?><?php endif ?></div>
  </div>
  <p class="muted small center tb-hint"><?= e(t('tiers.hint')) ?></p>
  <button class="btn btn-primary btn-big tb-save" data-tb-save>✓ <?= e(t('tiers.save')) ?></button>
</form>
