<?php
use App\I18n;
use App\Prefs;
use App\Validator;
use App\View;

$theme = old('theme', Prefs::theme());
$lang = old('language', $user['language']);
$speech = old('speech_lang', Prefs::speechLang($user));
$perPage = (int) old('per_page', (string) Prefs::perPage($user));
?>
<h1><?= e(t('settings.title')) ?></h1>

<div class="settings-grid">
  <section class="card">
    <h2><?= e(t('settings.profile')) ?></h2>
    <form method="post" action="<?= e(url('/settings/profile')) ?>" class="stack" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <label class="field">
        <span><?= e(t('settings.display_name')) ?></span>
        <input type="text" name="display_name" value="<?= e(old('display_name', $user['display_name'])) ?>" maxlength="40" required>
      </label>

      <?php $ownPic = \App\Avatars::ownUrl($user['avatar'] ?? null); ?>
      <div class="field avatar-field">
        <span><?= e(t('avatar.label')) ?></span>
        <div class="avatar-edit c-<?= e($user['preferred_color']) ?>">
          <span class="avatar-preview<?= $ownPic ? '' : ' is-empty' ?>" data-avatar-preview>
            <img src="<?= e($ownPic ?? '') ?>" alt=""<?= $ownPic ? '' : ' hidden' ?>>
          </span>
          <div class="avatar-edit-controls">
            <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" data-avatar-input aria-label="<?= e(t('avatar.label')) ?>">
            <?php if ($ownPic): ?>
              <label class="check"><input type="checkbox" name="remove_avatar" value="1"><span><?= e(t('avatar.remove')) ?></span></label>
            <?php endif ?>
          </div>
        </div>
        <small><?= e(t('avatar.global_hint')) ?></small>
      </div>

      <fieldset class="field">
        <legend><?= e(t('settings.color')) ?></legend>
        <?= View::partial('partials/color_picker', ['name' => 'color', 'selected' => old('color', $user['preferred_color'])]) ?>
      </fieldset>

      <fieldset class="field">
        <legend><?= e(t('settings.theme')) ?></legend>
        <!-- The current theme; click it to see all themes as small previews. Saved with the form. -->
        <details class="theme-picker" data-theme-picker>
          <summary class="theme-current" title="<?= e(t('color.change')) ?>">
            <span class="theme-current-thumb"><?= View::partial('partials/theme_thumb', ['theme' => $theme]) ?></span>
            <span class="theme-current-name"><?= e(t('theme.' . $theme)) ?></span>
            <span class="muted small theme-change">✎ <?= e(t('color.change')) ?></span>
          </summary>
          <div class="theme-options" role="radiogroup">
            <?php foreach (Prefs::THEMES as $key): ?>
              <label class="theme-option">
                <input type="radio" name="theme" value="<?= e($key) ?>" <?= $theme === $key ? 'checked' : '' ?>>
                <?= View::partial('partials/theme_thumb', ['theme' => $key]) ?>
                <span class="theme-option-name"><?= e(t('theme.' . $key)) ?></span>
              </label>
            <?php endforeach ?>
          </div>
        </details>
      </fieldset>

      <div class="row-2">
        <label class="field">
          <span><?= e(t('settings.language')) ?></span>
          <select name="language">
            <?php foreach (I18n::LANGUAGES as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $lang === $code ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach ?>
          </select>
        </label>
        <label class="field">
          <span>🎤 <?= e(t('settings.speech_lang')) ?></span>
          <select name="speech_lang">
            <?php foreach (Prefs::SPEECH_LANGS as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $speech === $code ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach ?>
          </select>
        </label>
      </div>
      <small class="muted"><?= e(t('settings.speech_lang_hint')) ?></small>

      <div class="row-2">
      <label class="field">
        <span><?= e(t('settings.per_page')) ?></span>
        <select name="per_page">
          <?php foreach (Prefs::PER_PAGE as $n): ?>
            <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= $n ?></option>
          <?php endforeach ?>
        </select>
      </label>
      </div>
      <small class="muted"><?= e(t('settings.per_page_hint')) ?></small>

      <button class="btn btn-primary"><?= e(t('settings.save')) ?></button>
    </form>
  </section>

  <div class="stack">
    <section class="card">
      <h2><?= e(t('settings.account')) ?></h2>
      <dl class="facts">
        <dt><?= e(t('settings.username')) ?></dt><dd><?= e($user['username']) ?></dd>
        <dt><?= e(t('settings.email')) ?></dt><dd><?= e($user['email']) ?></dd>
      </dl>
    </section>

    <section class="card">
      <h2><?= e(t('settings.password_title')) ?></h2>
      <form method="post" action="<?= e(url('/settings/password')) ?>" class="stack">
        <?= csrf_field() ?>
        <input type="text" name="username" value="<?= e($user['username']) ?>" autocomplete="username" hidden>
        <div class="field">
          <label for="password_current"><?= e(t('settings.password_current')) ?></label>
          <?= View::partial('partials/password', ['name' => 'password_current', 'id' => 'password_current', 'autocomplete' => 'current-password']) ?>
        </div>
        <div class="field">
          <label for="password_new"><?= e(t('settings.password_new')) ?></label>
          <?= View::partial('partials/password', ['name' => 'password_new', 'id' => 'password_new', 'autocomplete' => 'new-password', 'minlength' => Validator::PASSWORD_MIN]) ?>
          <small><?= e(t('register.password_hint', ['min' => Validator::PASSWORD_MIN])) ?></small>
        </div>
        <button class="btn"><?= e(t('settings.password_submit')) ?></button>
      </form>
    </section>

    <section class="card install-card" data-install>
      <h2>📱 <?= e(t('app.title')) ?></h2>
      <p class="muted small"><?= e(t('app.intro')) ?></p>
      <p data-install-state="installed"><?= e(t('app.installed')) ?></p>
      <div data-install-state="ios">
        <p><strong>iPhone / iPad</strong></p>
        <ol class="small install-steps">
          <li><?= e(t('app.ios_1')) ?></li>
          <li><?= e(t('app.ios_2')) ?></li>
          <li><?= e(t('app.ios_3')) ?></li>
        </ol>
      </div>
      <div data-install-state="other">
        <button type="button" class="btn btn-primary" data-install-button hidden>⬇ <?= e(t('app.install')) ?></button>
        <p class="small"><strong>Android:</strong> <?= e(t('app.android')) ?></p>
        <p class="small"><strong>iPhone / iPad:</strong> <?= e(t('app.ios_short')) ?></p>
      </div>
    </section>

    <?php if (is_admin()): $pushDevices = \App\Push::supported() ? count(\App\Push::devices((int) $user['id'])) : 0; ?>
      <section class="card push-card" id="notifications" data-push
               <?php if (\App\Push::supported()): ?>data-key="<?= e(\App\Push::publicKey()) ?>"<?php endif ?>
               data-subscribe-url="<?= e(url('/push/subscribe')) ?>" data-unsubscribe-url="<?= e(url('/push/unsubscribe')) ?>"
               data-test-url="<?= e(url('/push/test')) ?>">
        <h2>🔔 <?= e(t('push.title')) ?></h2>
        <p class="muted small"><?= e(t('push.intro')) ?></p>
        <p data-push-state="server" hidden><?= e(t('push.server_unsupported')) ?></p>
        <p data-push-state="unsupported" hidden><?= e(t('push.unsupported')) ?></p>
        <p data-push-state="ios" hidden><?= e(t('push.ios')) ?></p>
        <p data-push-state="denied" hidden><?= e(t('push.denied')) ?></p>
        <p data-push-state="off" hidden><?= e(t('push.off')) ?></p>
        <p data-push-state="on" hidden><?= e(t('push.on')) ?></p>
        <p class="push-actions">
          <button type="button" class="btn btn-primary" data-push-on hidden>🔔 <?= e(t('push.turn_on')) ?></button>
          <button type="button" class="btn" data-push-test hidden><?= e(t('push.test')) ?></button>
          <button type="button" class="btn" data-push-off hidden><?= e(t('push.turn_off')) ?></button>
        </p>
        <?php if ($pushDevices > 0): ?>
          <p class="muted small"><?= e(t($pushDevices === 1 ? 'push.devices_one' : 'push.devices', ['n' => $pushDevices])) ?></p>
        <?php endif ?>
      </section>
    <?php endif ?>

    <?php if (!\App\App::isAdminEmail($user['email'])): ?>
      <section class="card danger-zone" id="delete-account">
        <h2><?= e(t('account.delete_title')) ?></h2>
        <p><?= e(t('account.delete_intro')) ?></p>
        <ul class="small delete-list">
          <?php foreach (range(1, 3) as $i): ?><li><?= e(t('account.delete_what_' . $i)) ?></li><?php endforeach ?>
        </ul>
        <form method="post" action="<?= e(url('/settings/delete-account')) ?>" class="stack" data-confirm="<?= e(t('account.delete_confirm')) ?>">
          <?= csrf_field() ?>
          <label class="field">
            <span><?= e(t('account.delete_type', ['name' => $user['username']])) ?></span>
            <input type="text" name="confirm" autocomplete="off" autocapitalize="none" spellcheck="false" required>
          </label>
          <button class="btn btn-danger"><?= e(t('account.delete_button')) ?></button>
        </form>
      </section>
    <?php endif ?>
  </div>
</div>
