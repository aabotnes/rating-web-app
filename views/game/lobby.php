<?php
use App\Games;

/** @var array $game @var array $people */
$tpl = Games::templates()[$game['template']] ?? Games::templates()['blank'];
?>
<div class="play" data-poll="<?= e(url('/g/' . $game['id'] . '/state')) ?>" data-version="<?= e(Games::version((int) $game['id'])) ?>">
  <div class="game-head"><h1><span aria-hidden="true"><?= e($tpl['icon']) ?></span> <?= e($game['name']) ?></h1></div>
  <?php if ($game['description']): ?><p><?= linkify((string) $game['description']) ?></p><?php endif ?>
  <section class="card stack center">
    <p>⏳ <?= e(t('lobby.waiting')) ?></p>
    <div class="name-grid">
      <?php foreach ($people as $p): ?>
        <span class="name-btn is-static c-<?= e($p['color']) ?>"><span class="dot" aria-hidden="true"></span><span class="name"><?= e($p['name']) ?></span></span>
      <?php endforeach ?>
    </div>
  </section>
</div>
