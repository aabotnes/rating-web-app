<?php
use App\Games;
use App\Scale;

$pending = is_admin() ? (int) App\App::db()->value("SELECT COUNT(*) FROM users WHERE status = 'pending'") : 0;
$games = Games::forUser((int) $user['id']);
?>
<section class="hero">
  <h1><?= e(t('home.welcome', ['name' => $user['display_name']])) ?></h1>
  <p class="muted"><?= e(t('home.tagline')) ?></p>
</section>

<?php if ($pending > 0): ?>
  <div class="alert alert-info alert-action">
    <span><?= e(t('home.admin_pending', ['n' => $pending])) ?></span>
    <a class="btn btn-small" href="<?= e(url('/admin')) ?>"><?= e(t('home.admin_review')) ?></a>
  </div>
<?php endif ?>

<?php if ($games): ?>
<section>
  <h2><?= e(t('home.games_title')) ?></h2>
  <div class="game-grid">
    <?php foreach ($games as $g): $tpl = Games::templates()[$g['template']] ?? Games::templates()['blank']; ?>
      <a class="card game-card status-<?= e($g['status']) ?>" href="<?= e(url('/g/' . $g['id'])) ?>">
        <span class="game-icon" aria-hidden="true"><?= e($tpl['icon']) ?></span>
        <span class="game-card-body">
          <strong><?= e($g['name']) ?></strong>
          <span class="muted small">
            <?= e(t('game.n_items', ['n' => $g['item_count'], 'noun' => Games::noun($g)])) ?> ·
            <?= e(t('game.n_people', ['n' => $g['people_count']])) ?> ·
            <?= e(Scale::describe(Scale::decode((string) $g['scale']))) ?>
          </span>
          <span class="pill pill-<?= $g['status'] === 'playing' ? 'hot' : ($g['status'] === 'finished' ? 'good' : 'muted') ?>"><?= e(t('status.' . $g['status'])) ?></span>
          <?php if ((int) $g['owner_id'] !== (int) $user['id']): ?><span class="muted small"><?= e(t('game.hosted_by', ['name' => $g['owner_name']])) ?></span><?php endif ?>
        </span>
      </a>
    <?php endforeach ?>
  </div>
</section>
<?php endif ?>

<section>
  <h2><?= e(t('home.new_title')) ?></h2>
  <form method="post" action="<?= e(url('/games')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="template" value="blank">
    <button class="card new-game-card">
      <span class="new-game-plus" aria-hidden="true">+</span>
      <span class="new-game-body">
        <strong><?= e(t('home.new_blank')) ?></strong>
        <span class="muted small"><?= e(t('home.new_blank_about')) ?></span>
      </span>
    </button>
  </form>

  <h3 class="template-head"><?= e(t('home.templates_title')) ?></h3>
  <p class="muted small"><?= e(t('home.new_intro')) ?></p>
  <div class="template-grid">
    <?php foreach (Games::templates() as $key => $tpl): if ($key === 'blank') continue; ?>
      <form method="post" action="<?= e(url('/games')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="template" value="<?= e($key) ?>">
        <button class="card template-card">
          <span class="game-icon" aria-hidden="true"><?= e($tpl['icon']) ?></span>
          <strong><?= e(t('tpl.' . $key . '.name')) ?></strong>
          <span class="muted small"><?= e(t('tpl.' . $key . '.about')) ?></span>
        </button>
      </form>
    <?php endforeach ?>
  </div>
</section>
