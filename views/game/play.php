<?php
use App\Games;
use App\Scale;

/**
 * @var array $game @var array $user @var bool $isOwner @var array $items @var array $people @var array $mine
 * @var ?array $current @var array $done @var array $criteria @var ?array $itemResult @var string $version
 */
$gid = (int) $game['id'];
$scale = $game['scale_def'];
$noun = Games::noun($game);
$total = count($items);
$doneCount = count(array_filter($items, static fn ($i) => (int) $i['done'] === 1));
$position = $current ? $doneCount + ((int) $current['done'] === 1 ? 0 : 1) : $doneCount;
$allDone = $current && $people && count(array_filter($people, static fn ($p) => isset($done[(int) $p['id']]))) === count($people);
$mineIds = array_map(static fn ($p) => (int) $p['id'], $mine);
$tpl = Games::templates()[$game['template']] ?? Games::templates()['blank'];

// Whose turn: the first of my people (in turn order) who has not rated yet.
$turn = null;
if ($current && $mine) {
    foreach (Games::turnOrder($game, $mine, (int) $current['id']) as $p) {
        if (!isset($done[(int) $p['id']])) {
            $turn = $p;
            break;
        }
    }
}
$soloRater = count($mine) === 1;
$rateUrl = static fn (array $p): string => url('/g/' . $gid . '/rate/' . $p['id'], ['item' => $current['id'] ?? null]);
?>
<div class="play"<?= $game['mode'] === 'online' ? ' data-poll="' . e(url('/g/' . $gid . '/state')) . '" data-version="' . e($version) . '"' : '' ?>>

<div class="play-top">
  <span class="play-name"><span aria-hidden="true"><?= e($tpl['icon']) ?></span> <?= e($game['name']) ?></span>
  <span class="play-progress"><?= e(t('play.progress', ['n' => max(1, min($position, $total)), 'total' => $total, 'noun' => mb_convert_case($noun, MB_CASE_TITLE)])) ?></span>
</div>
<progress class="progress-bar" max="<?= max(1, $total) ?>" value="<?= $doneCount ?>" aria-hidden="true"></progress>

<?php if (!$current): ?>
  <?php $left = array_filter($items, static fn ($i) => (int) $i['done'] === 0); ?>
  <section class="card stack center">
    <?php if ($game['item_order'] === 'free' && $left): ?>
      <?php if ($isOwner): ?>
        <h2><?= e(t('play.pick_next', ['noun' => $noun])) ?></h2>
        <div class="pick-grid">
          <?php foreach ($items as $i): ?>
            <form method="post" action="<?= e(url('/g/' . $gid . '/pick/' . $i['id'])) ?>">
              <?= csrf_field() ?>
              <button class="pick-btn<?= (int) $i['done'] === 1 ? ' is-done' : '' ?>"><?= e(Games::itemTitle($game, $i)) ?><?= (int) $i['done'] === 1 ? ' ✓' : '' ?></button>
            </form>
          <?php endforeach ?>
        </div>
      <?php else: ?>
        <p class="muted"><?= e(t('play.waiting_host')) ?></p>
      <?php endif ?>
    <?php else: ?>
      <h2>🎉 <?= e(t('play.all_items_done', ['noun' => $noun])) ?></h2>
      <?php if ($isOwner): ?>
        <form method="post" action="<?= e(url('/g/' . $gid . '/finish')) ?>">
          <?= csrf_field() ?><button class="btn btn-primary btn-big">🏆 <?= e(t('play.finish')) ?></button>
        </form>
      <?php else: ?>
        <p class="muted"><?= e(t('play.waiting_finale')) ?></p>
      <?php endif ?>
    <?php endif ?>
  </section>

<?php else: ?>
  <div class="item-hero">
    <span class="muted small"><?= e(mb_convert_case($noun, MB_CASE_TITLE)) ?></span>
    <strong class="item-title"><?= e(Games::itemTitle($game, $current)) ?></strong>
    <?php if ((int) $game['blind'] !== 1 && $current['details']): ?><span class="muted"><?= e($current['details']) ?></span><?php endif ?>
    <?php if ((int) $game['blind'] !== 1 && ($pic = App\ItemPictures::url($game, $current))): ?><img class="item-picture<?= $scale['type'] === 'tiers' ? ' is-small' : '' ?>" src="<?= e($pic) ?>" alt=""><?php endif ?>
  </div>

  <?php if ($itemResult): $ir = $itemResult['items'][0] ?? null; ?>
    <!-- This item's result -->
    <section class="card stack item-result">
      <div class="big-score"><?= e(Scale::score($scale, $ir['score'] ?? null)) ?></div>
      <p class="muted small center"><?= e(t('method.' . $game['result_method'])) ?> · <?= e(t('play.votes', ['n' => $ir['votes'] ?? 0])) ?></p>
      <ul class="score-chips">
        <?php foreach ($people as $p): $v = $itemResult['matrix'][(int) $current['id']][(int) $p['id']] ?? null; ?>
          <li class="c-<?= e($p['color']) ?>"><span class="dot" aria-hidden="true"></span><?= e($p['name']) ?> <strong><?= e($v === null ? '–' : Scale::score($scale, $v)) ?></strong></li>
        <?php endforeach ?>
      </ul>
      <?php if (count($criteria) > 1 && $ir): ?>
        <ul class="crit-avgs">
          <?php foreach ($criteria as $c): $cv = $ir['per_criterion'][(int) $c['id']] ?? null; ?>
            <li><?= e($c['name']) ?>: <strong><?= e(Scale::score($scale, $cv)) ?></strong></li>
          <?php endforeach ?>
        </ul>
      <?php endif ?>
      <?php if ($isOwner): ?>
        <form method="post" action="<?= e(url('/g/' . $gid . '/next')) ?>" class="center">
          <?= csrf_field() ?><button class="btn btn-primary btn-big"><?= e(t('play.next', ['noun' => $noun])) ?> →</button>
        </form>
      <?php endif ?>
    </section>

  <?php else: ?>
    <?php if ($allDone): ?>
      <div class="alert alert-success center">🎉 <?= e(t('play.everyone_done')) ?></div>
    <?php endif ?>

    <?php if ($soloRater): $me = $mine[0]; ?>
      <!-- Rating on my own device (online), or the host alone. -->
      <?php if (!isset($done[(int) $me['id']])): ?>
        <section class="card stack">
          <p class="rate-who"><span class="dot dot-big c-<?= e($me['color']) ?>" aria-hidden="true"></span> <?= e(t('rate.turn', ['name' => $me['name']])) ?></p>
          <?= App\View::partial('game/_pad', ['game' => $game, 'person' => $me, 'item' => $current, 'criteria' => $criteria, 'given' => [], 'backTo' => 'play']) ?>
        </section>
      <?php else: ?>
        <p class="center"><?= $done[(int) $me['id']] === 'pass' ? e(t('play.you_passed')) : e(t('play.you_rated')) ?>
          <a href="<?= e($rateUrl($me)) ?>"><?= e(t('play.change')) ?></a></p>
      <?php endif ?>

    <?php elseif ($mine && $game['turn_order'] !== 'free' && $turn !== null): ?>
      <!-- Pass the phone: one person at a time, in order. -->
      <section class="card stack turn-card">
        <p class="rate-who"><span class="dot dot-big c-<?= e($turn['color']) ?>" aria-hidden="true"></span> <?= e(t('rate.turn', ['name' => $turn['name']])) ?></p>
        <?= App\View::partial('game/_pad', ['game' => $game, 'person' => $turn, 'item' => $current, 'criteria' => $criteria, 'given' => [], 'backTo' => 'play']) ?>
        <form method="post" action="<?= e(url('/g/' . $gid . '/pass/' . $turn['id'])) ?>" class="center">
          <?= csrf_field() ?><input type="hidden" name="item" value="<?= (int) $current['id'] ?>">
          <button class="btn btn-small"><?= e(t('rate.pass_name', ['name' => $turn['name']])) ?></button>
        </form>
      </section>
    <?php elseif ($mine && !$allDone): ?>
      <p class="center tap-hint"><?= e(t('play.tap_name')) ?></p>
    <?php endif ?>

    <?php if (count($mine) > 1 || ($game['mode'] === 'online')): ?>
      <!-- Everyone, with who is done. The host can tap any guest to rate for them. -->
      <div class="name-grid<?= count($mine) > 1 && $game['turn_order'] === 'free' ? ' is-main' : '' ?>">
        <?php foreach ($people as $p): $pid = (int) $p['id']; $state = $done[$pid] ?? null; $canRate = in_array($pid, $mineIds, true); ?>
          <?php $cls = 'name-btn c-' . e($p['color']) . ($state === true ? ' is-done' : '') . ($state === 'pass' ? ' is-passed' : ''); ?>
          <?php if ($canRate): ?>
            <a class="<?= $cls ?>" href="<?= e($rateUrl($p)) ?>"><span class="dot" aria-hidden="true"></span><span class="name"><?= e($p['name']) ?></span><span class="mark"><?= $state === true ? '✓' : ($state === 'pass' ? '–' : '') ?></span></a>
          <?php else: ?>
            <span class="<?= $cls ?> is-static"><span class="dot" aria-hidden="true"></span><span class="name"><?= e($p['name']) ?></span><span class="mark"><?= $state === true ? '✓' : ($state === 'pass' ? '–' : '…') ?></span></span>
          <?php endif ?>
        <?php endforeach ?>
      </div>
    <?php endif ?>

    <?php if ($isOwner): ?>
      <form method="post" action="<?= e(url('/g/' . $gid . '/next')) ?>" class="center"<?= $allDone ? '' : ' data-confirm="' . e(t('play.confirm_next')) . '"' ?>>
        <?= csrf_field() ?>
        <button class="btn <?= $allDone ? 'btn-primary btn-big' : '' ?>">
          <?= e($game['reveal'] === 'each' ? t('play.show_result') : t('play.next', ['noun' => $noun])) ?> →
        </button>
      </form>
    <?php endif ?>
  <?php endif ?>
<?php endif ?>

<?php if ($isOwner): ?>
  <details class="card host-tools">
    <summary><?= e(t('play.host_tools')) ?></summary>
    <div class="stack">
      <?php if ($game['mode'] === 'physical'): ?>
        <form method="post" action="<?= e(url('/g/' . $gid . '/people')) ?>" class="add-form">
          <?= csrf_field() ?><input type="hidden" name="back" value="play">
          <input type="text" name="name" maxlength="<?= Games::PERSON_MAX ?>" required placeholder="<?= e(t('play.add_person')) ?>" aria-label="<?= e(t('play.add_person')) ?>">
          <button class="btn btn-small">+ <?= e(t('setup.add')) ?></button>
        </form>
      <?php endif ?>
      <ol class="play-items">
        <?php foreach ($items as $i): $isCur = $current && (int) $i['id'] === (int) $current['id']; ?>
          <li class="<?= $isCur ? 'is-current' : ((int) $i['done'] === 1 ? 'is-done' : '') ?>">
            <?php if ($game['item_order'] === 'free' && !$isCur): ?>
              <form method="post" action="<?= e(url('/g/' . $gid . '/pick/' . $i['id'])) ?>" class="inline-form"><?= csrf_field() ?>
                <button class="link-btn"><?= e(Games::itemTitle($game, $i)) ?></button></form>
            <?php else: ?>
              <?= e(Games::itemTitle($game, $i)) ?>
            <?php endif ?>
            <?= $isCur ? ' ◀' : ((int) $i['done'] === 1 ? ' ✓' : '') ?>
          </li>
        <?php endforeach ?>
      </ol>
      <div class="tool-row">
        <a class="btn btn-small" href="<?= e(url('/g/' . $gid . '/setup')) ?>">⚙ <?= e(t('play.setup')) ?></a>
        <?php if ((int) $game['blind'] === 1): ?><a class="btn btn-small" href="<?= e(url('/g/' . $gid . '/pour')) ?>">🫗 <?= e(t('pour.open')) ?></a><?php endif ?>
        <a class="btn btn-small" href="<?= e(url('/g/' . $gid . '/results')) ?>">👀 <?= e(t('play.peek')) ?></a>
        <form method="post" action="<?= e(url('/g/' . $gid . '/finish')) ?>" data-confirm="<?= e(t('play.confirm_finish')) ?>">
          <?= csrf_field() ?><button class="btn btn-small">🏁 <?= e(t('play.finish_now')) ?></button>
        </form>
      </div>
    </div>
  </details>
<?php endif ?>
</div>
