<?php
/** @var string $name  @var string $id  @var string $autocomplete */
?>
<div class="password-field">
  <input type="password" id="<?= e($id) ?>" name="<?= e($name) ?>" autocomplete="<?= e($autocomplete) ?>" required
         <?= isset($minlength) ? 'minlength="' . (int) $minlength . '"' : '' ?>>
  <button type="button" class="password-toggle" aria-controls="<?= e($id) ?>" aria-pressed="false" title="<?= e(t('common.show_password')) ?>" aria-label="<?= e(t('common.show_password')) ?>">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
  </button>
</div>
