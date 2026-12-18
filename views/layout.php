<?php
use App\App;
use App\I18n;
use App\Prefs;
use App\Request;
use App\Session;

$user = current_user();
$theme = Prefs::theme();
$lang = I18n::lang();
$path = Request::path();
$errors = $errors ?? (array) Session::get('errors', []);
$success = Session::get('success');
$pendingCount = is_admin() ? (int) App::db()->value("SELECT COUNT(*) FROM users WHERE status = 'pending'") : 0;
$systemFailures = is_admin() ? \App\SystemCheck::failures() : 0;
// One badge for everything waiting on the admin; go straight to System when only that needs attention.
$adminCount = $pendingCount + $systemFailures;
$adminUrl = $pendingCount === 0 && $systemFailures > 0 ? url('/admin', ['tab' => 'system']) : url('/admin');
// The main view we came from (a game, or Home). Other pages show ✕ to go back to it,
// and their top-bar button works as a toggle: pressed again, it takes you back there too.
$back = Session::get('back_to');
if (!is_array($back) || !is_string($back['path'] ?? null) || !preg_match('#^/(g/\d+)?$#', $back['path'])) {
    $back = ['path' => '/', 'label' => t('nav.home')];
}
$backUrl = url($back['path']);
$backTitle = t('nav.back_to', ['name' => (string) $back['label']]);
$isMainView = $path === '/' || preg_match('#^/g/\d+(/.*)?$#', $path) === 1;
$toggle = static fn (string $page, string $href): string => $path === $page ? $backUrl : $href;
if ($path === '/admin') {
    $adminUrl = $backUrl;
}
$adminBadge = $adminCount > 0
    ? ' <span class="badge" title="' . e(t('admin.badge_title', ['requests' => $pendingCount, 'system' => $systemFailures])) . '">' . $adminCount . '</span>'
    : '';
$appName = (string) App::config('app_name', 'Rating');
?><!doctype html>
<html lang="<?= e($lang === 'nb' ? 'nb' : 'en') ?>" data-theme="<?= e($theme) ?>" data-speech-lang="<?= e(\App\Prefs::speechLang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php
// Installable app (iPhone: Safari → Share → Add to Home Screen; Android: Install app).
$base = App::basePath();
$barColors = ['light' => '#ffffff', 'dark' => '#1e2229'];
?>
<link rel="manifest" href="<?= e($base . '/manifest.json') ?>">
<link rel="apple-touch-icon" href="<?= e(asset('icons/apple-touch-icon.png')) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e($appName) ?>">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="sw-url" content="<?= e($base . '/sw.js') ?>">
<?php if (isset($barColors[$theme])): ?>
<meta name="theme-color" content="<?= e($barColors[$theme]) ?>">
<?php else: ?>
<meta name="theme-color" content="<?= e($barColors['light']) ?>" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="<?= e($barColors['dark']) ?>" media="(prefers-color-scheme: dark)">
<?php endif ?>
<meta name="color-scheme" content="light dark">
<meta name="csrf-token" content="<?= e(\App\Csrf::token()) ?>">
<meta name="prefs-url" content="<?= e(url('/prefs')) ?>">
<title><?= e(($title ?? '') !== '' ? $title . ' · ' . $appName : $appName) ?></title>
<link rel="icon" href="<?= e(asset('icons/icon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<?php
try {
    $customColors = \App\Palette::customCss();
} catch (\Throwable) {
    $customColors = ''; // no database yet (first setup)
}
if ($customColors !== ''): ?><style nonce="<?= e(nonce()) ?>"><?= $customColors ?></style><?php endif ?>
<script type="application/json" id="i18n" nonce="<?= e(nonce()) ?>"><?= json_encode(I18n::forJs(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/games.js')) ?>" defer></script>
</head>
<body<?= !empty($full) ? ' class="layout-full"' : '' ?>>

<header class="topbar">
  <a class="brand" href="<?= e(url('/')) ?>">
    <img class="brand-icon" src="<?= e(asset('icons/icon.svg')) ?>" alt="" width="30" height="30">
    <span><?= e($appName) ?></span>
  </a>

  <nav class="topnav" aria-label="<?= e(t('nav.menu')) ?>">
    <?php if ($user): ?>
      <a href="<?= e(url('/')) ?>" class="<?= $path === '/' ? 'is-active' : '' ?>"><?= e(t('nav.home')) ?></a>
      <?php if (is_admin()): ?>
        <a href="<?= e($adminUrl) ?>" class="<?= $path === '/admin' ? 'is-active' : '' ?>"<?= $path === '/admin' ? ' title="' . e($backTitle) . '"' : '' ?>>
          <?= e(t('nav.admin')) ?><?= $adminBadge ?>
        </a>
      <?php endif ?>
      <a href="<?= e($toggle('/settings', url('/settings'))) ?>" class="<?= $path === '/settings' ? 'is-active' : '' ?>"<?= $path === '/settings' ? ' title="' . e($backTitle) . '"' : '' ?>><?= e(t('nav.settings')) ?></a>
    <?php endif ?>
  </nav>

  <div class="topbar-tools">
    <?php if (!$user): /* signed in, language is chosen in Settings */ ?>
    <form method="post" action="<?= e(url('/prefs')) ?>" class="lang-switch">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($path) ?>">
      <?php foreach (I18n::LANGUAGES as $code => $label): ?>
        <button name="language" value="<?= e($code) ?>" class="<?= $lang === $code ? 'is-active' : '' ?>" title="<?= e($label) ?>" aria-pressed="<?= $lang === $code ? 'true' : 'false' ?>"><?= $code === 'nb' ? 'NO' : 'EN' ?></button>
      <?php endforeach ?>
    </form>
    <?php endif ?>

    <?php if ($user): ?>
      <details class="dropdown">
        <?php $topPic = \App\Avatars::ownUrl($user['avatar'] ?? null); ?>
        <summary class="avatar c-<?= e($user['preferred_color']) ?><?= $topPic ? ' has-pic' : '' ?>" title="<?= e($user['display_name']) ?>" aria-label="<?= e(t('nav.menu')) ?>"><?php if ($topPic): ?><img src="<?= e($topPic) ?>" alt=""><?php else: ?><?= e(mb_strtoupper(mb_substr($user['display_name'], 0, 1))) ?><?php endif ?></summary>
        <div class="dropdown-panel dropdown-right">
          <div class="dropdown-head"><strong><?= e($user['display_name']) ?></strong><small><?= e($user['email']) ?></small></div>
          <a class="dropdown-item only-mobile" href="<?= e(url('/')) ?>"><?= e(t('nav.home')) ?></a>
          <?php if (is_admin()): ?>
            <a class="dropdown-item only-mobile" href="<?= e($adminUrl) ?>"><?= e(t('nav.admin')) ?><?= $adminBadge ?></a>
          <?php endif ?>
          <a class="dropdown-item" href="<?= e($toggle('/settings', url('/settings'))) ?>"><?= e(t('nav.settings')) ?></a>
          <form method="post" action="<?= e(url('/logout')) ?>">
            <?= csrf_field() ?>
            <button class="dropdown-item"><?= e(t('nav.logout')) ?></button>
          </form>
        </div>
      </details>
    <?php endif ?>
  </div>
</header>

<main class="page<?= !empty($wide) ? ' page-wide' : '' ?><?= !empty($full) ? ' page-full' : '' ?>">
  <?php if ($user && !$isMainView): ?>
    <a class="icon-btn page-close" href="<?= e($backUrl) ?>" title="<?= e($backTitle) ?>" aria-label="<?= e($backTitle) ?>">✕</a>
  <?php endif ?>

  <?php /* One message at a time (an error wins over a success), and it can be closed. */ ?>
  <?php if ($errors): ?>
    <div class="alert alert-error alert-flash" role="alert">
      <div class="alert-body">
        <?php if (count($errors) === 1): ?>
          <?= e(reset($errors)) ?>
        <?php else: ?>
          <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach ?></ul>
        <?php endif ?>
      </div>
      <button type="button" class="alert-close" aria-label="<?= e(t('common.close')) ?>" title="<?= e(t('common.close')) ?>">✕</button>
    </div>
  <?php elseif ($success): ?>
    <div class="alert alert-success alert-flash" role="status">
      <div class="alert-body"><?= e($success) ?></div>
      <button type="button" class="alert-close" aria-label="<?= e(t('common.close')) ?>" title="<?= e(t('common.close')) ?>">✕</button>
    </div>
  <?php endif ?>

  <?= $content ?>
</main>
</body>
</html>
