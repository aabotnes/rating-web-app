<section class="auth-card card">
  <h1><?= e(t('forgot.title')) ?></h1>

  <?php if ($mailEnabled): ?>
    <p class="muted"><?= e(t('forgot.intro')) ?></p>
    <form method="post" action="<?= e(url('/forgot')) ?>" class="stack">
      <?= csrf_field() ?>
      <label class="field">
        <span><?= e(t('forgot.email')) ?></span>
        <input type="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required autofocus>
      </label>
      <button class="btn btn-primary btn-block"><?= e(t('forgot.submit')) ?></button>
    </form>
  <?php else: ?>
    <p><?= e(t('forgot.no_mail', ['admin' => App\App::config('admin_name', 'Admin')])) ?></p>
  <?php endif ?>

  <div class="auth-links">
    <a href="<?= e(url('/login')) ?>"><?= e(t('forgot.back')) ?></a>
  </div>
</section>
