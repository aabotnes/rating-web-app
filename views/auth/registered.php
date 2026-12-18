<section class="auth-card card center">
  <div class="big-icon" aria-hidden="true">✉</div>
  <h1><?= e(t('register.done_title')) ?></h1>
  <p><?= e(t('register.done_body')) ?></p>
  <?php if (!empty($joinGame)): ?><p><?= e(t('join.done', ['game' => $joinGame])) ?></p><?php endif ?>
  <a class="btn" href="<?= e(url('/login')) ?>"><?= e(t('register.done_back')) ?></a>
</section>
