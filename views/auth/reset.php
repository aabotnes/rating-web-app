<?php use App\Validator; use App\View; ?>
<section class="auth-card card">
  <h1><?= e(t('reset.title')) ?></h1>

  <?php if (!$valid): ?>
    <div class="alert alert-error"><?= e(t('reset.invalid')) ?></div>
  <?php else: ?>
    <form method="post" action="<?= e(url('/reset/' . $token)) ?>" class="stack">
      <?= csrf_field() ?>
      <div class="field">
        <label for="password"><?= e(t('reset.password')) ?></label>
        <?= View::partial('partials/password', ['name' => 'password', 'id' => 'password', 'autocomplete' => 'new-password', 'minlength' => Validator::PASSWORD_MIN]) ?>
        <small><?= e(t('register.password_hint', ['min' => Validator::PASSWORD_MIN])) ?></small>
      </div>
      <button class="btn btn-primary btn-block"><?= e(t('reset.submit')) ?></button>
    </form>
  <?php endif ?>

  <div class="auth-links">
    <a href="<?= e(url('/login')) ?>"><?= e(t('forgot.back')) ?></a>
  </div>
</section>
