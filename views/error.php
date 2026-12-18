<section class="auth-card card center">
  <div class="big-icon" aria-hidden="true"><?= (int) $code ?></div>
  <h1><?= e(t('error.' . $code)) ?></h1>
  <?php if ($message !== ''): ?><p class="muted"><?= e($message) ?></p><?php endif ?>
  <a class="btn" href="<?= e(url('/')) ?>"><?= e(t('error.back_home')) ?></a>
</section>
