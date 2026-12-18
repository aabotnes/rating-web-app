<?php use App\View; ?>
<section class="auth-card card">
  <h1><?= e(t('login.title')) ?></h1>
  <p class="muted"><?= e(t('app.tagline')) ?></p>
  <?php if (!empty($joinLink)): ?>
    <div class="alert alert-info join-banner">🏆 <?= e(t('join.banner_login', ['game' => $joinLink['game_name'], 'name' => $joinLink['inviter_name']])) ?></div>
  <?php endif ?>

  <?php if ($needsSetup): ?>
    <div class="alert alert-info"><?= e(t('login.setup_hint')) ?></div>
  <?php endif ?>

  <form method="post" action="<?= e(url('/login')) ?>" class="stack">
    <?= csrf_field() ?>
    <label class="field">
      <span><?= e(t('login.identifier')) ?></span>
      <input type="text" name="identifier" value="<?= e(old('identifier')) ?>" autocomplete="username" autocapitalize="none" required autofocus>
    </label>
    <div class="field">
      <label for="password"><?= e(t('login.password')) ?></label>
      <?= View::partial('partials/password', ['name' => 'password', 'id' => 'password', 'autocomplete' => 'current-password']) ?>
    </div>
    <label class="check">
      <input type="checkbox" name="remember" value="1" checked>
      <span><?= e(t('login.remember')) ?></span>
    </label>
    <button class="btn btn-primary btn-block"><?= e(t('login.submit')) ?></button>
  </form>

  <div class="auth-links">
    <a href="<?= e(url('/forgot')) ?>"><?= e(t('login.forgot')) ?></a>
    <span><?= e(t('login.no_account')) ?> <a href="<?= e(url('/register')) ?>"><?= e(t('login.register_link')) ?></a></span>
  </div>
</section>
