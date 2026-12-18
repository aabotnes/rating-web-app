<?php
/**
 * Compact colour choice: shows the current colour; click it to open the grid of colours, plus a
 * custom colour of your own. Works without JavaScript (the grid opens as a <details>).
 *
 * @var string $name
 * @var string $selected
 * @var array<string,string> $taken  colour => name of the member using it (optional)
 */
use App\Palette;

$taken = $taken ?? [];
if (!Palette::isValid($selected ?? '') || isset($taken[$selected])) {
    $selected = null;
    foreach (array_keys(Palette::COLORS) as $c) {
        if (!isset($taken[$c])) { $selected = $c; break; }
    }
}
$isCustom = Palette::isCustom((string) $selected);
?>
<details class="color-picker" data-color-picker>
  <summary class="color-current c-<?= e((string) $selected) ?>" title="<?= e(t('color.change')) ?>">
    <span class="color-dot" aria-hidden="true"></span>
    <span class="color-current-name"><?= e(Palette::label((string) $selected)) ?></span>
    <span class="muted small color-change">✎ <?= e(t('color.change')) ?></span>
  </summary>
  <div class="color-grid" role="radiogroup">
    <?php foreach (array_keys(Palette::COLORS) as $key): $isTaken = isset($taken[$key]); ?>
      <label class="color-option c-<?= e($key) ?><?= $isTaken ? ' is-taken' : '' ?>"
             title="<?= e($isTaken ? t('color.taken_by', ['color' => t('color.' . $key), 'name' => $taken[$key]]) : t('color.' . $key)) ?>">
        <input type="radio" name="<?= e($name) ?>" value="<?= e($key) ?>" <?= $key === $selected ? 'checked' : '' ?> <?= $isTaken ? 'disabled' : '' ?>>
        <span class="color-dot" aria-hidden="true"></span>
        <span class="visually-hidden"><?= e($isTaken ? t('color.taken_by', ['color' => t('color.' . $key), 'name' => $taken[$key]]) : t('color.' . $key)) ?></span>
      </label>
    <?php endforeach ?>
    <label class="color-option color-option-custom<?= $isCustom ? ' has-color c-' . e((string) $selected) : '' ?>" title="<?= e(t('color.custom')) ?>">
      <input type="radio" name="<?= e($name) ?>" value="custom" <?= $isCustom ? 'checked' : '' ?> data-custom-radio>
      <span class="color-dot color-dot-custom" aria-hidden="true"></span>
      <span class="visually-hidden"><?= e(t('color.custom')) ?></span>
    </label>
  </div>
  <label class="color-custom-row">
    <span class="small"><?= e(t('color.custom')) ?>:</span>
    <input type="color" name="<?= e($name) ?>_custom" value="<?= e($isCustom ? Palette::hex((string) $selected) : '#7a5cff') ?>" data-custom-input>
  </label>
</details>
