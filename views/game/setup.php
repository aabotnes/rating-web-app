<?php
use App\Games;
use App\ItemPictures;
use App\Scale;

/** @var array $game @var array $items @var array $people @var array $criteria */
$gid = (int) $game['id'];
$scale = $game['scale_def'];
$presetKey = Scale::presetKey($scale) ?? ($scale['type'] === 'tiers' ? 'custom-tiers' : 'custom');
$noun = Games::noun($game);
$choice = static function (string $name, string $value, string $current, string $label, string $hint = ''): string {
    return '<label class="check check-card"><input type="radio" name="' . e($name) . '" value="' . e($value) . '"'
        . ($value === $current ? ' checked' : '') . '><span><strong>' . e($label) . '</strong>'
        . ($hint !== '' ? '<small class="muted block">' . e($hint) . '</small>' : '') . '</span></label>';
};
$tpl = Games::templates()[$game['template']] ?? Games::templates()['blank'];
$suggest = trim(t('tpl.' . $game['template'] . '.suggest'));
$suggestions = $suggest !== '' && $suggest !== 'tpl.' . $game['template'] . '.suggest' ? array_map('trim', explode('|', $suggest)) : [];
?>
<div class="game-head">
  <h1><span aria-hidden="true"><?= e($tpl['icon']) ?></span> <?= e($game['name']) ?></h1>
  <span class="pill pill-<?= $game['status'] === 'playing' ? 'hot' : ($game['status'] === 'finished' ? 'good' : 'muted') ?>"><?= e(t('status.' . $game['status'])) ?></span>
</div>

<div class="setup-start card">
  <?php if ($game['status'] === 'setup'): ?>
    <p class="muted small"><?= e(t('setup.ready_hint', ['items' => count($items), 'people' => count($people), 'noun' => $noun])) ?></p>
    <form method="post" action="<?= e(url('/g/' . $gid . '/start')) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-primary btn-big"<?= !$items || !$people ? ' disabled' : '' ?>>▶ <?= e(t('setup.start')) ?></button>
    </form>
  <?php elseif ($game['status'] === 'playing'): ?>
    <a class="btn btn-primary btn-big" href="<?= e(url('/g/' . $gid)) ?>">▶ <?= e(t('setup.continue')) ?></a>
    <form method="post" action="<?= e(url('/g/' . $gid . '/to-setup')) ?>" data-confirm="<?= e(t('setup.confirm_to_setup')) ?>">
      <?= csrf_field() ?><button class="btn btn-small"><?= e(t('setup.to_setup')) ?></button>
    </form>
  <?php else: ?>
    <a class="btn btn-primary btn-big" href="<?= e(url('/g/' . $gid . '/results')) ?>">🏆 <?= e(t('setup.see_results')) ?></a>
  <?php endif ?>
</div>

<!-- What is rated -->
<section class="card stack" id="items">
  <h2><?= e(t('setup.items_title', ['noun' => mb_convert_case($noun, MB_CASE_TITLE)])) ?> <span class="muted small">(<?= count($items) ?>)</span></h2>
  <?php if ($items): ?>
    <ol class="edit-list">
      <?php foreach ($items as $i => $item): ?>
        <li>
          <details class="edit-row">
            <summary>
              <?php if ($pic = ItemPictures::url($game, $item)): ?><img class="item-thumb" src="<?= e($pic) ?>" alt="" loading="lazy"><?php endif ?>
              <span class="edit-name"><?= e($item['name']) ?></span>
              <?php if ($item['details']): ?><span class="muted small"><?= e($item['details']) ?></span><?php endif ?>
            </summary>
            <form method="post" action="<?= e(url('/g/' . $gid . '/items/' . $item['id'])) ?>" class="edit-form" enctype="multipart/form-data">
              <?= csrf_field() ?>
              <input type="text" name="name" value="<?= e($item['name']) ?>" maxlength="<?= Games::ITEM_MAX ?>" required aria-label="<?= e(t('setup.item_name')) ?>">
              <input type="text" name="details" value="<?= e($item['details'] ?? '') ?>" maxlength="200" placeholder="<?= e(t('setup.item_details')) ?>" aria-label="<?= e(t('setup.item_details')) ?>">
              <label class="pic-pick"><span>📷 <?= e(t($item['picture'] ? 'picture.replace' : 'picture.add')) ?></span>
                <input type="file" name="picture" accept="image/*" data-image-input></label>
              <?php if ($item['picture']): ?>
                <label class="check small"><input type="checkbox" name="remove_picture" value="1"><span><?= e(t('picture.remove')) ?></span></label>
              <?php endif ?>
              <button class="btn btn-small btn-primary"><?= e(t('common.save')) ?></button>
            </form>
          </details>
          <span class="row-tools">
            <?php if ($game['status'] === 'setup'): ?>
              <form method="post" action="<?= e(url('/g/' . $gid . '/items/' . $item['id'] . '/move')) ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="up">
                <button class="icon-btn" title="<?= e(t('setup.up')) ?>" aria-label="<?= e(t('setup.up')) ?>"<?= $i === 0 ? ' disabled' : '' ?>>↑</button></form>
              <form method="post" action="<?= e(url('/g/' . $gid . '/items/' . $item['id'] . '/move')) ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="down">
                <button class="icon-btn" title="<?= e(t('setup.down')) ?>" aria-label="<?= e(t('setup.down')) ?>"<?= $i === count($items) - 1 ? ' disabled' : '' ?>>↓</button></form>
            <?php endif ?>
            <form method="post" action="<?= e(url('/g/' . $gid . '/items/' . $item['id'] . '/delete')) ?>" data-confirm="<?= e(t('setup.confirm_delete_item', ['name' => $item['name']])) ?>"><?= csrf_field() ?>
              <button class="icon-btn icon-danger" title="<?= e(t('common.delete')) ?>" aria-label="<?= e(t('common.delete')) ?>">✕</button></form>
          </span>
        </li>
      <?php endforeach ?>
    </ol>
  <?php else: ?>
    <p class="muted"><?= e(t('setup.no_items', ['noun' => $noun])) ?></p>
  <?php endif ?>
  <form method="post" action="<?= e(url('/g/' . $gid . '/items')) ?>" class="add-form" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <textarea name="name" rows="1" maxlength="4000" required placeholder="<?= e(t('setup.item_placeholder', ['noun' => $noun])) ?>" aria-label="<?= e(t('setup.item_name')) ?>" data-grow></textarea>
    <input type="text" name="details" maxlength="200" placeholder="<?= e(t('setup.item_details')) ?>" aria-label="<?= e(t('setup.item_details')) ?>">
    <label class="pic-pick btn"><span>📷 <?= e(t('picture.add')) ?></span>
      <input type="file" name="picture" accept="image/*" data-image-input></label>
    <button class="btn btn-primary">+ <?= e(t('setup.add')) ?></button>
  </form>
  <p class="muted small"><?= e(t('setup.items_hint')) ?> <?= e(t('picture.hint')) ?></p>
  <?php if ($suggestions): ?>
    <div class="suggestions">
      <span class="muted small"><?= e(t('setup.suggestions')) ?></span>
      <?php foreach ($suggestions as $sug): if (in_array(mb_strtolower($sug), array_map('mb_strtolower', array_column($items, 'name')), true)) continue; ?>
        <form method="post" action="<?= e(url('/g/' . $gid . '/items')) ?>"><?= csrf_field() ?>
          <input type="hidden" name="name" value="<?= e($sug) ?>"><button class="chip">+ <?= e($sug) ?></button></form>
      <?php endforeach ?>
    </div>
  <?php endif ?>
</section>

<!-- Who rates -->
<section class="card stack" id="people">
  <h2><?= e(t('setup.people_title')) ?> <span class="muted small">(<?= count($people) ?>)</span></h2>
  <?php if ($game['mode'] === 'online'): ?>
    <p class="muted small"><?= e(t('setup.online_people_hint')) ?></p>
    <?php if ($linkUrl): ?>
      <div class="copy-row">
        <input type="text" readonly value="<?= e($linkUrl) ?>" id="join-url" aria-label="<?= e(t('setup.link')) ?>">
        <button type="button" class="btn btn-primary js-copy" data-copy-target="join-url"><?= e(t('admin.copy')) ?></button>
        <button type="button" class="btn" data-share-target="join-url" data-share-title="<?= e($game['name']) ?>" hidden><?= e(t('join.share')) ?></button>
      </div>
    <?php endif ?>
    <form method="post" action="<?= e(url('/g/' . $gid . '/link')) ?>"<?= $linkUrl ? ' data-confirm="' . e(t('join.confirm_new')) . '"' : '' ?>>
      <?= csrf_field() ?><button class="btn btn-small"><?= e(t($linkUrl ? 'join.new' : 'join.create')) ?></button>
    </form>
  <?php else: ?>
    <p class="muted small"><?= e(t('setup.physical_people_hint')) ?></p>
  <?php endif ?>
  <?php if ($people): ?>
    <ol class="edit-list">
      <?php foreach ($people as $i => $p): ?>
        <li>
          <details class="edit-row">
            <summary><span class="dot c-<?= e($p['color']) ?>" aria-hidden="true"></span> <span class="edit-name"><?= e($p['name']) ?></span>
              <?php if ($p['user_id']): ?><span class="muted small">👤 <?= e(t('setup.has_account')) ?></span><?php endif ?></summary>
            <form method="post" action="<?= e(url('/g/' . $gid . '/people/' . $p['id'])) ?>" class="edit-form">
              <?= csrf_field() ?>
              <input type="text" name="name" value="<?= e($p['name']) ?>" maxlength="<?= Games::PERSON_MAX ?>" required aria-label="<?= e(t('setup.person_name')) ?>">
              <button class="btn btn-small btn-primary"><?= e(t('common.save')) ?></button>
            </form>
          </details>
          <span class="row-tools">
            <form method="post" action="<?= e(url('/g/' . $gid . '/people/' . $p['id'] . '/move')) ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="up">
              <button class="icon-btn" title="<?= e(t('setup.up')) ?>" aria-label="<?= e(t('setup.up')) ?>"<?= $i === 0 ? ' disabled' : '' ?>>↑</button></form>
            <form method="post" action="<?= e(url('/g/' . $gid . '/people/' . $p['id'] . '/move')) ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="down">
              <button class="icon-btn" title="<?= e(t('setup.down')) ?>" aria-label="<?= e(t('setup.down')) ?>"<?= $i === count($people) - 1 ? ' disabled' : '' ?>>↓</button></form>
            <form method="post" action="<?= e(url('/g/' . $gid . '/people/' . $p['id'] . '/delete')) ?>" data-confirm="<?= e(t('setup.confirm_delete_person', ['name' => $p['name']])) ?>"><?= csrf_field() ?>
              <button class="icon-btn icon-danger" title="<?= e(t('common.delete')) ?>" aria-label="<?= e(t('common.delete')) ?>">✕</button></form>
          </span>
        </li>
      <?php endforeach ?>
    </ol>
  <?php endif ?>
  <form method="post" action="<?= e(url('/g/' . $gid . '/people')) ?>" class="add-form">
    <?= csrf_field() ?>
    <input type="text" name="name" maxlength="400" required placeholder="<?= e(t('setup.person_placeholder')) ?>" aria-label="<?= e(t('setup.person_name')) ?>">
    <button class="btn btn-primary">+ <?= e(t('setup.add')) ?></button>
  </form>
  <p class="muted small"><?= e(t('setup.people_hint')) ?></p>
</section>

<!-- How it is played -->
<form method="post" action="<?= e(url('/g/' . $gid . '/setup')) ?>" class="card stack" id="rules">
  <?= csrf_field() ?>
  <h2><?= e(t('setup.rules_title')) ?></h2>

  <label class="field">
    <span><?= e(t('setup.name')) ?></span>
    <input type="text" name="name" value="<?= e(old('name', $game['name'])) ?>" maxlength="<?= Games::NAME_MAX ?>" required>
  </label>
  <label class="field">
    <span><?= e(t('setup.noun')) ?></span>
    <input type="text" name="item_noun" value="<?= e(old('item_noun', (string) $game['item_noun'])) ?>" maxlength="30" placeholder="<?= e(t('game.item')) ?>">
    <small><?= e(t('setup.noun_hint')) ?></small>
  </label>

  <fieldset class="field">
    <legend><?= e(t('setup.mode')) ?></legend>
    <div class="choice-grid">
      <?= $choice('mode', 'physical', $game['mode'], t('mode.physical'), t('mode.physical_hint')) ?>
      <?= $choice('mode', 'online', $game['mode'], t('mode.online'), t('mode.online_hint')) ?>
    </div>
  </fieldset>

  <fieldset class="field" data-scale>
    <legend><?= e(t('setup.scale')) ?></legend>
    <?php if ($rated > 0): ?><small><?= e(t('game.scale_locked')) ?></small><?php endif ?>
    <select name="scale" data-scale-select<?= $rated > 0 ? ' disabled' : '' ?>>
      <?php foreach (array_keys(Scale::presets()) as $key): ?>
        <option value="<?= e($key) ?>"<?= $presetKey === $key ? ' selected' : '' ?>><?= e(t('scale.' . $key)) ?></option>
      <?php endforeach ?>
      <option value="custom"<?= $presetKey === 'custom' ? ' selected' : '' ?>><?= e(t('scale.custom')) ?></option>
      <option value="custom-tiers"<?= $presetKey === 'custom-tiers' ? ' selected' : '' ?>><?= e(t('scale.custom-tiers')) ?></option>
    </select>
    <?php if ($rated > 0): ?><input type="hidden" name="scale" value="<?= e($presetKey) ?>"><?php endif ?>
    <div class="scale-custom" data-scale-for="custom">
      <label><?= e(t('scale.min')) ?> <input type="text" inputmode="decimal" name="scale_min" value="<?= e($scale['type'] === 'number' ? Scale::number((float) $scale['min'], 2) : '1') ?>" size="4"></label>
      <label><?= e(t('scale.max')) ?> <input type="text" inputmode="decimal" name="scale_max" value="<?= e($scale['type'] === 'number' ? Scale::number((float) $scale['max'], 2) : '10') ?>" size="4"></label>
      <label><?= e(t('scale.step_label')) ?> <input type="text" inputmode="decimal" name="scale_step" value="<?= e($scale['type'] === 'number' ? Scale::number((float) $scale['step'], 2) : '1') ?>" size="4"></label>
    </div>
    <div class="scale-custom" data-scale-for="custom-tiers">
      <label class="field"><span class="small"><?= e(t('scale.tiers_label')) ?></span>
        <input type="text" name="scale_tiers" value="<?= e($scale['type'] === 'tiers' ? implode(', ', array_column($scale['tiers'], 0)) : 'S, A, B, C, D, F') ?>"></label>
    </div>
  </fieldset>

  <fieldset class="field">
    <legend><?= e(t('setup.criteria')) ?></legend>
    <small><?= e(t('setup.criteria_hint')) ?></small>
    <div class="criteria-list">
      <?php foreach ($criteria as $c): ?>
        <div class="criteria-row">
          <input type="text" name="crit_name[<?= (int) $c['id'] ?>]" value="<?= e($c['name']) ?>" maxlength="40" aria-label="<?= e(t('setup.criterion')) ?>">
          <label class="weight"><span class="muted small"><?= e(t('setup.weight')) ?></span>
            <input type="text" inputmode="decimal" name="crit_weight[<?= (int) $c['id'] ?>]" value="<?= e(Scale::number((float) $c['weight'], 2)) ?>" size="3"></label>
          <?php if (count($criteria) > 1): ?>
            <label class="check small"><input type="checkbox" name="crit_remove[]" value="<?= (int) $c['id'] ?>"><span><?= e(t('common.delete')) ?></span></label>
          <?php endif ?>
        </div>
      <?php endforeach ?>
      <?php if (count($criteria) < Games::MAX_CRITERIA): ?>
        <div class="criteria-row">
          <input type="text" name="crit_new" value="" maxlength="40" placeholder="<?= e(t('setup.criterion_new')) ?>" aria-label="<?= e(t('setup.criterion_new')) ?>">
          <label class="weight"><span class="muted small"><?= e(t('setup.weight')) ?></span>
            <input type="text" inputmode="decimal" name="crit_new_weight" value="1" size="3"></label>
        </div>
      <?php endif ?>
    </div>
  </fieldset>

  <fieldset class="field">
    <legend><?= e(t('setup.item_order')) ?></legend>
    <div class="choice-grid">
      <?= $choice('item_order', 'fixed', $game['item_order'], t('item_order.fixed'), t('item_order.fixed_hint')) ?>
      <?= $choice('item_order', 'random', $game['item_order'], t('item_order.random'), t('item_order.random_hint')) ?>
      <?= $choice('item_order', 'free', $game['item_order'], t('item_order.free'), t('item_order.free_hint')) ?>
    </div>
  </fieldset>

  <fieldset class="field">
    <legend><?= e(t('setup.turn_order')) ?></legend>
    <small><?= e(t('setup.turn_order_hint')) ?></small>
    <div class="choice-grid">
      <?= $choice('turn_order', 'free', $game['turn_order'], t('turn_order.free'), t('turn_order.free_hint')) ?>
      <?= $choice('turn_order', 'fixed', $game['turn_order'], t('turn_order.fixed'), t('turn_order.fixed_hint')) ?>
      <?= $choice('turn_order', 'random', $game['turn_order'], t('turn_order.random'), t('turn_order.random_hint')) ?>
    </div>
  </fieldset>

  <fieldset class="field">
    <legend><?= e(t('setup.reveal')) ?></legend>
    <div class="choice-grid">
      <?= $choice('reveal', 'end', $game['reveal'], t('reveal.end'), t('reveal.end_hint')) ?>
      <?= $choice('reveal', 'each', $game['reveal'], t('reveal.each'), t('reveal.each_hint')) ?>
    </div>
  </fieldset>

  <label class="check check-card">
    <input type="checkbox" name="blind" value="1"<?= (int) $game['blind'] === 1 ? ' checked' : '' ?>>
    <span><strong><?= e(t('setup.blind')) ?></strong><small class="muted block"><?= e(t('setup.blind_hint', ['noun' => $noun])) ?></small></span>
  </label>

  <fieldset class="field">
    <legend><?= e(t('setup.result_method')) ?></legend>
    <div class="choice-grid">
      <?= $choice('result_method', 'average', $game['result_method'], t('method.average'), t('method.average_hint')) ?>
      <?= $choice('result_method', 'median', $game['result_method'], t('method.median'), t('method.median_hint')) ?>
      <?= $choice('result_method', 'total', $game['result_method'], t('method.total'), t('method.total_hint')) ?>
    </div>
  </fieldset>

  <label class="field">
    <span><?= e(t('setup.description')) ?></span>
    <textarea name="description" rows="2" maxlength="500"><?= e(old('description', (string) $game['description'])) ?></textarea>
  </label>

  <div><button class="btn btn-primary"><?= e(t('setup.save_rules')) ?></button></div>
</form>

<section class="card stack danger-zone">
  <?php if ((int) $game['blind'] === 1 && $game['status'] !== 'setup'): ?>
    <a class="btn" href="<?= e(url('/g/' . $gid . '/pour')) ?>">🫗 <?= e(t('pour.open')) ?></a>
  <?php endif ?>
  <form method="post" action="<?= e(url('/g/' . $gid . '/copy')) ?>">
    <?= csrf_field() ?><button class="btn">⧉ <?= e(t('setup.copy')) ?></button>
  </form>
  <form method="post" action="<?= e(url('/g/' . $gid . '/delete')) ?>" data-confirm="<?= e(t('setup.confirm_delete', ['name' => $game['name']])) ?>">
    <?= csrf_field() ?><button class="btn btn-danger-outline">🗑 <?= e(t('setup.delete')) ?></button>
  </form>
</section>
