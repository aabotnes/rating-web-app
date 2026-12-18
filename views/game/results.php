<?php
use App\Games;
use App\Scale;

/** @var array $game @var array $r @var bool $isOwner @var bool $reveal */
$gid = (int) $game['id'];
$scale = $game['scale_def'];
$items = $r['items'];
$people = $r['people'];
$facts = $r['facts'];
$noun = Games::noun($game);
$title = static fn (array $item): string => Games::itemTitle($game, $item, true);
$score = static fn (?float $v): string => Scale::score($scale, $v);
$ranked = array_values(array_filter($items, static fn ($i) => $i['rank'] !== null));
$podium = array_slice($ranked, 0, 3);
$medal = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
$tpl = Games::templates()[$game['template']] ?? Games::templates()['blank'];
$finished = $game['status'] === 'finished';
// Raw scores (by criterion) are shown in the table when there is more than one criterion.
$multi = count($r['criteria']) > 1;
$max = Scale::max($scale);
$maxTotal = $game['result_method'] === 'total' ? max(1.0, ...array_map(static fn ($i) => (float) ($i['score'] ?? 0), $items ?: [['score' => 1]])) : $max;
?>
<div class="results"<?= $reveal && count($ranked) > 1 ? ' data-reveal data-reveal-done="' . e(t('results.reveal_done')) . '"' : '' ?>
     data-game="<?= $gid ?>"<?= $finished ? ' data-finished' : '' ?> data-place-text="<?= e(t('results.place')) ?>"
     data-winner-text="<?= e(t('results.winner')) ?>" data-continue-text="<?= e(t('results.continue')) ?>">

<div class="game-head">
  <h1><span aria-hidden="true"><?= e($tpl['icon']) ?></span> <?= e($game['name']) ?></h1>
  <span class="pill pill-<?= $finished ? 'good' : 'hot' ?>"><?= e(t('status.' . $game['status'])) ?></span>
</div>
<?php if (!$finished): ?>
  <div class="alert alert-info"><?= e(t('results.peek_note')) ?></div>
<?php endif ?>

<div class="reveal-bar" data-reveal-bar hidden>
  <button type="button" class="btn btn-primary btn-big" data-reveal-next>🥁 <?= e(t('results.reveal_next')) ?></button>
  <button type="button" class="btn btn-small" data-reveal-all><?= e(t('results.reveal_all')) ?></button>
</div>

<?php if ($podium): ?>
  <section class="podium" data-reveal-podium data-celebrate title="🎉">
    <?php foreach ([1, 0, 2] as $slot): if (!isset($podium[$slot])) continue; $it = $podium[$slot]; ?>
      <div class="podium-step place-<?= (int) $it['rank'] ?>">
        <span class="podium-medal" aria-hidden="true"><?= $medal[(int) $it['rank']] ?? '' ?></span>
        <?php if ($pic = App\ItemPictures::url($game, $it)): ?><img class="podium-pic" src="<?= e($pic) ?>" alt=""><?php endif ?>
        <strong class="podium-name"><?= e($title($it)) ?></strong>
        <span class="podium-score"><?= e($score($it['score'])) ?></span>
        <span class="podium-block"><?= (int) $it['rank'] ?></span>
      </div>
    <?php endforeach ?>
  </section>
<?php endif ?>

<section class="card">
  <h2><?= e(t('results.leaderboard')) ?></h2>
  <ol class="leaderboard">
    <?php foreach ($items as $idx => $it): $iid = (int) $it['id']; ?>
      <li class="lb-row<?= $it['rank'] !== null && $it['rank'] <= 3 ? ' top-' . (int) $it['rank'] : '' ?>" data-reveal-step="<?= count($items) - $idx ?>"
          data-rank="<?= (int) ($it['rank'] ?? 0) ?>" data-name="<?= e($title($it)) ?>" data-score="<?= e($score($it['score'])) ?>"<?php if ($rowPic = App\ItemPictures::url($game, $it)): ?> data-pic="<?= e($rowPic) ?>"<?php endif ?>>
        <details>
          <summary>
            <span class="lb-rank"><?= $it['rank'] !== null ? ($medal[(int) $it['rank']] ?? (int) $it['rank'] . '.') : '–' ?></span>
            <?php if ($pic = App\ItemPictures::url($game, $it)): ?><img class="lb-pic" src="<?= e($pic) ?>" alt="" loading="lazy"><?php endif ?>
            <span class="lb-name"><?= e($title($it)) ?>
              <?php if ($it['details']): ?><small class="muted"><?= e($it['details']) ?></small><?php endif ?></span>
            <span class="lb-score"><?= e($score($it['score'])) ?></span>
            <progress class="lb-bar" max="<?= e($game['result_method'] === 'total' ? $maxTotal : $max - Scale::min($scale)) ?>"
                      value="<?= e($it['score'] === null ? 0 : ($game['result_method'] === 'total' ? $it['score'] : $it['score'] - Scale::min($scale))) ?>" aria-hidden="true"></progress>
          </summary>
          <div class="lb-detail">
            <?php if ($pic = App\ItemPictures::url($game, $it)): ?><img class="item-picture is-small" src="<?= e($pic) ?>" alt="" loading="lazy"><?php endif ?>
            <ul class="score-chips">
              <?php foreach ($people as $p): $v = $r['matrix'][$iid][(int) $p['id']] ?? null; ?>
                <li class="c-<?= e($p['color']) ?>"><span class="dot" aria-hidden="true"></span><?= e($p['name']) ?> <strong><?= e($v === null ? '–' : $score($v)) ?></strong>
                  <?php if ($isOwner && (!$p['user_id'] || (int) $p['user_id'] === (int) $user['id'])): ?>
                    <a class="small" href="<?= e(url('/g/' . $gid . '/rate/' . $p['id'], ['item' => $iid, 'back' => 'results'])) ?>" title="<?= e(t('results.edit_score')) ?>" aria-label="<?= e(t('results.edit_score')) ?>">✎</a>
                  <?php endif ?></li>
              <?php endforeach ?>
            </ul>
            <p class="muted small">
              <?= e(t('play.votes', ['n' => $it['votes']])) ?>
              <?php if ($it['votes'] > 1): ?> · <?= e(t('results.range', ['min' => $score($it['min']), 'max' => $score($it['max'])])) ?><?php endif ?>
              <?php if ($game['result_method'] !== 'average' && $it['average'] !== null): ?> · <?= e(t('method.average')) ?> <?= e($score($it['average'])) ?><?php endif ?>
            </p>
            <?php if ($multi): ?>
              <ul class="crit-avgs">
                <?php foreach ($r['criteria'] as $c): ?>
                  <li><?= e($c['name']) ?>: <strong><?= e($score($it['per_criterion'][(int) $c['id']] ?? null)) ?></strong></li>
                <?php endforeach ?>
              </ul>
            <?php endif ?>
          </div>
        </details>
      </li>
    <?php endforeach ?>
  </ol>
  <p class="muted small"><?= e(t('results.method_note', ['method' => mb_strtolower(t('method.' . $game['result_method']))])) ?><?= $multi ? ' ' . e(t('results.weighted_note')) : '' ?></p>
</section>

<?php if ($facts): ?>
<section class="fun-facts" data-reveal-after>
  <h2><?= e(t('results.facts')) ?></h2>
  <div class="fact-grid">
    <?php if (isset($facts['generous'])): ?>
      <div class="card fact"><span class="fact-icon">😇</span><strong><?= e($facts['generous']['name']) ?></strong>
        <span class="muted small"><?= e(t('fact.generous', ['avg' => $score($facts['generous']['given_avg'])])) ?></span></div>
      <div class="card fact"><span class="fact-icon">🧐</span><strong><?= e($facts['strict']['name']) ?></strong>
        <span class="muted small"><?= e(t('fact.strict', ['avg' => $score($facts['strict']['given_avg'])])) ?></span></div>
    <?php endif ?>
    <?php if (isset($facts['in_tune'])): ?>
      <div class="card fact"><span class="fact-icon">🎯</span><strong><?= e($facts['in_tune']['name']) ?></strong>
        <span class="muted small"><?= e(t('fact.in_tune')) ?></span></div>
      <div class="card fact"><span class="fact-icon">🤘</span><strong><?= e($facts['rebel']['name']) ?></strong>
        <span class="muted small"><?= e(t('fact.rebel')) ?></span></div>
    <?php endif ?>
    <?php if (isset($facts['divisive'])): ?>
      <div class="card fact"><span class="fact-icon">⚔️</span><strong><?= e($title($facts['divisive'])) ?></strong>
        <span class="muted small"><?= e(t('fact.divisive', ['min' => $score($facts['divisive']['min']), 'max' => $score($facts['divisive']['max'])])) ?></span></div>
      <div class="card fact"><span class="fact-icon">🤝</span><strong><?= e($title($facts['unanimous'])) ?></strong>
        <span class="muted small"><?= e(t('fact.unanimous')) ?></span></div>
    <?php endif ?>
    <?php if (isset($facts['twins'])): ?>
      <div class="card fact"><span class="fact-icon">👯</span><strong><?= e($facts['twins'][0]['name']) ?> &amp; <?= e($facts['twins'][1]['name']) ?></strong>
        <span class="muted small"><?= e(t('fact.twins')) ?></span></div>
    <?php endif ?>
  </div>
</section>
<?php endif ?>

<section class="card" data-reveal-after>
  <h2><?= e(t('results.favourites')) ?></h2>
  <ul class="fav-list">
    <?php foreach ($people as $p): ?>
      <li><span class="dot c-<?= e($p['color']) ?>" aria-hidden="true"></span> <strong><?= e($p['name']) ?></strong>:
        <?php if ($p['favourite']): ?><?= e($title($p['favourite'])) ?> <span class="muted">(<?= e($score($p['favourite_score'])) ?>)</span>
          · <span class="muted small"><?= e(t('results.given_avg', ['avg' => $score($p['given_avg'])])) ?></span>
        <?php else: ?><span class="muted"><?= e(t('results.no_scores')) ?></span><?php endif ?></li>
    <?php endforeach ?>
  </ul>
</section>

<section class="card" data-reveal-after>
  <h2><?= e(t('results.table')) ?></h2>
  <div class="table-scroll">
    <table class="score-table">
      <thead><tr><th><?= e(mb_convert_case($noun, MB_CASE_TITLE)) ?></th>
        <?php foreach ($people as $p): ?><th><span class="dot c-<?= e($p['color']) ?>" aria-hidden="true"></span> <?= e($p['name']) ?></th><?php endforeach ?>
        <th><?= e(t('results.score')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr><th><?= e($title($it)) ?></th>
            <?php foreach ($people as $p): $v = $r['matrix'][(int) $it['id']][(int) $p['id']] ?? null; ?>
              <td><?= e($v === null ? '' : $score($v)) ?></td>
            <?php endforeach ?>
            <td><strong><?= e($score($it['score'])) ?></strong></td></tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>

<div class="tool-row" data-reveal-after>
  <a class="btn btn-small" href="<?= e(url('/g/' . $gid . '/results.csv')) ?>">⬇ <?= e(t('results.csv')) ?></a>
  <?php if ($isOwner): ?>
    <a class="btn btn-small" href="<?= e(url('/g/' . $gid . '/setup')) ?>">⚙ <?= e(t('play.setup')) ?></a>
    <?php if ($finished): ?>
      <a class="btn btn-small" href="<?= e(url('/g/' . $gid . '/results', ['reveal' => 1])) ?>">🥁 <?= e(t('results.replay_reveal')) ?></a>
      <form method="post" action="<?= e(url('/g/' . $gid . '/reopen')) ?>"><?= csrf_field() ?><button class="btn btn-small">↺ <?= e(t('results.reopen')) ?></button></form>
    <?php else: ?>
      <a class="btn btn-small" href="<?= e(url('/g/' . $gid)) ?>">▶ <?= e(t('setup.continue')) ?></a>
    <?php endif ?>
    <form method="post" action="<?= e(url('/g/' . $gid . '/copy')) ?>"><?= csrf_field() ?><button class="btn btn-small">⧉ <?= e(t('setup.copy')) ?></button></form>
  <?php else: ?>
    <form method="post" action="<?= e(url('/g/' . $gid . '/leave')) ?>" data-confirm="<?= e(t('results.confirm_leave')) ?>"><?= csrf_field() ?><button class="btn btn-small"><?= e(t('results.leave')) ?></button></form>
  <?php endif ?>
</div>
</div>
