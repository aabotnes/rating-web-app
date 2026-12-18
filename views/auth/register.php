<?php use App\Validator; use App\View; ?>
<section class="auth-card card">
  <h1><?= e(t('register.title')) ?></h1>
  <p class="muted"><?= e(t('register.intro')) ?></p>
  <?php if (!empty($joinLink)): ?>
    <div class="alert alert-info join-banner">🏆 <?= e(t('join.banner_register', ['game' => $joinLink['game_name'], 'name' => $joinLink['inviter_name']])) ?></div>
  <?php endif ?>

  <form method="post" action="<?= e(url('/register')) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="honeypot" aria-hidden="true">
      <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    </div>

    <label class="field">
      <span><?= e(t('register.username')) ?></span>
      <input type="text" name="username" value="<?= e(old('username')) ?>" autocomplete="username" autocapitalize="none"
             minlength="3" maxlength="30" required autofocus>
      <small><?= e(t('register.username_hint')) ?></small>
    </label>

    <label class="field">
      <span><?= e(t('register.email')) ?></span>
      <input type="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" maxlength="190" required>
    </label>

    <div class="field">
      <label for="password"><?= e(t('register.password')) ?></label>
      <?= View::partial('partials/password', ['name' => 'password', 'id' => 'password', 'autocomplete' => 'new-password', 'minlength' => Validator::PASSWORD_MIN]) ?>
      <small><?= e(t('register.password_hint', ['min' => Validator::PASSWORD_MIN])) ?></small>
    </div>

    <fieldset class="field">
      <legend><?= e(t('register.color')) ?></legend>
      <?= View::partial('partials/color_picker', ['name' => 'color', 'selected' => old('color', array_rand(App\Palette::COLORS))]) ?>
      <small><?= e(t('register.color_hint')) ?></small>
    </fieldset>

    <button class="btn btn-primary btn-block"><?= e(t('register.submit')) ?></button>
  </form>

  <div class="auth-links">
    <span><?= e(t('register.have_account')) ?> <a href="<?= e(url('/login')) ?>"><?= e(t('login.submit')) ?></a></span>
  </div>
</section>
