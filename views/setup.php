<?php use App\Validator; use App\View; ?>
<section class="auth-card card">
  <h1><?= e(t('setup.title')) ?></h1>
  <p class="muted"><?= e(t('setup.intro')) ?></p>

  <form method="post" action="" class="stack">
    <?= csrf_field() ?>
    <dl class="facts">
      <dt><?= e(t('setup.email')) ?></dt><dd><?= e($adminEmail) ?></dd>
      <dt><?= e(t('setup.name')) ?></dt><dd><?= e($adminName) ?></dd>
    </dl>
    <label class="field">
      <span><?= e(t('setup.username')) ?></span>
      <input type="text" name="username" value="<?= e($_POST['username'] ?? 'andre') ?>" autocomplete="username" minlength="3" maxlength="30" required>
    </label>
    <div class="field">
      <label for="password"><?= e(t('setup.password')) ?></label>
      <?= View::partial('partials/password', ['name' => 'password', 'id' => 'password', 'autocomplete' => 'new-password', 'minlength' => Validator::PASSWORD_MIN]) ?>
      <small><?= e(t('register.password_hint', ['min' => Validator::PASSWORD_MIN])) ?></small>
    </div>
    <button class="btn btn-primary btn-block"><?= e(t('setup.submit')) ?></button>
  </form>
</section>
