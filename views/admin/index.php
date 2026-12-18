<?php
use App\App;

$viewerIsMain = \App\Auth::isMainAdmin();

$tabs = [
    'pending'  => ['label' => t('admin.tab_pending'), 'count' => $counts['pending'] ?? 0],
    'rejected' => ['label' => t('admin.tab_rejected'), 'count' => $counts['rejected'] ?? 0],
    'users'    => ['label' => t('admin.tab_users'), 'count' => ($counts['active'] ?? 0) + ($counts['disabled'] ?? 0)],
    'system'   => ['label' => t('admin.tab_system'), 'count' => ($counts['system_fail'] ?? 0) ?: null],
];

/** One POST button for a user action. */
$action = function (array $u, string $act, string $label, string $class = 'btn btn-small', ?string $confirm = null) use ($tab): string {
    return '<form method="post" action="' . e(url('/admin/users/' . $u['id'] . '/' . $act)) . '"'
        . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . csrf_field() . '<input type="hidden" name="tab" value="' . e($tab) . '">'
        . '<button class="' . e($class) . '">' . e($label) . '</button></form>';
};
?>
<h1><?= e(t('admin.title')) ?></h1>

<?php if ($resetLink): ?>
  <section class="card reset-link">
    <h2><?= e(t('admin.reset_link_title', ['name' => $resetLink['name']])) ?></h2>
    <div class="copy-row">
      <input type="text" readonly value="<?= e($resetLink['url']) ?>" id="reset-url">
      <button type="button" class="btn btn-primary js-copy" data-copy-target="reset-url"><?= e(t('admin.copy')) ?></button>
    </div>
    <p class="muted small"><?= e(t('admin.reset_link_hint')) ?></p>
  </section>
<?php endif ?>

<nav class="tabs" aria-label="<?= e(t('admin.title')) ?>">
  <?php foreach ($tabs as $key => $info): ?>
    <a href="<?= e(url('/admin', ['tab' => $key])) ?>" class="tab <?= $tab === $key ? 'is-active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?>>
      <?= e($info['label']) ?>
      <?php if ($info['count'] !== null): ?><span class="count <?= in_array($key, ['pending', 'system'], true) && $info['count'] > 0 ? 'count-hot' : '' ?>"><?= (int) $info['count'] ?></span><?php endif ?>
    </a>
  <?php endforeach ?>
</nav>

<?php if ($tab === 'users'): ?>
  <form method="get" action="<?= e(url('/admin')) ?>" class="search-row">
    <?php if (!App::config('pretty_urls', true)): ?><input type="hidden" name="r" value="/admin"><?php endif ?>
    <input type="hidden" name="tab" value="users">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('admin.search')) ?>" aria-label="<?= e(t('admin.search')) ?>">
  </form>
<?php endif ?>

<?php if ($tab === 'system'): ?>
  <section class="card">
    <p class="muted small"><?= e(t('sys.intro')) ?></p>
    <ul class="check-results">
      <?php foreach ($checks as $c): ?>
        <li class="check-<?= e($c['status']) ?>">
          <span class="check-icon" aria-hidden="true"><?= ['ok' => '✓', 'warn' => '!', 'fail' => '✕'][$c['status']] ?></span>
          <span><strong><?= e($c['label']) ?></strong><?php if ($c['detail'] !== ''): ?> <span class="muted small"><?= e($c['detail']) ?></span><?php endif ?></span>
        </li>
      <?php endforeach ?>
    </ul>
  </section>
<?php elseif (!$users): ?>
  <div class="card empty-state"><p><?= e(t('admin.empty_' . $tab)) ?></p></div>
<?php else: ?>
  <?php
  // "Delete all" for rejected (Rejected tab) and disabled (Members tab) accounts.
  $purgeStatus = $tab === 'rejected' ? 'rejected' : ($tab === 'users' ? 'disabled' : null);
  $purgeCount = $purgeStatus ? (int) ($counts[$purgeStatus] ?? 0) : 0;
  ?>
  <?php if ($purgeCount > 0): ?>
    <form method="post" action="<?= e(url('/admin/purge/' . $purgeStatus)) ?>" class="purge-bar"
          data-confirm="<?= e(t('admin.confirm_purge_' . $purgeStatus, ['n' => $purgeCount])) ?>">
      <?= csrf_field() ?>
      <span class="muted small"><?= e(t('admin.purge_hint_' . $purgeStatus, ['n' => $purgeCount])) ?></span>
      <button class="btn btn-small btn-danger-outline">🗑 <?= e(t('admin.purge_' . $purgeStatus, ['n' => $purgeCount])) ?></button>
    </form>
  <?php endif ?>
  <ul class="user-list">
    <?php foreach ($users as $u):
        $isMain = App::isAdminEmail($u['email']);
        $isAdmin = App::isAdminUser($u);
        $isMe = (int) $u['id'] === (int) current_user()['id'];
        // Main admin: untouchable. Other admins: only the main admin manages them.
        $canManage = !$isMain && (!$isAdmin || $viewerIsMain); ?>
      <li class="user-row card">
        <span class="avatar c-<?= e($u['preferred_color']) ?>" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($u['display_name'], 0, 1))) ?></span>
        <div class="user-info">
          <strong><?= e($u['display_name']) ?></strong><?php if ($isMe): ?> <span class="muted small">(<?= e(t('common.you')) ?>)</span><?php endif ?>
          <?php if (mb_strtolower($u['display_name']) !== mb_strtolower($u['username'])): ?><span class="muted">@<?= e($u['username']) ?></span><?php endif ?>
          <div class="muted small"><?= e(mask_email($u['email'])) ?></div>
          <div class="muted small">
            <?php if ($tab === 'pending'): ?>
              <?= e(t('admin.registered', ['date' => local_datetime($u['created_at'])])) ?>
              <?php foreach ($joinRequests[(int) $u['id']] ?? [] as $jr): ?>
                <div class="join-request">🏆 <?= e(t('join.wants', ['game' => $jr['game_name'], 'name' => $jr['inviter_name'] ?? '—'])) ?></div>
              <?php endforeach ?>
            <?php elseif ($tab === 'rejected'): ?>
              <?= e(t('admin.rejected_on', ['date' => local_datetime($u['rejected_at'])])) ?>
              <?php if ($u['reject_reason']): ?> · <?= e(t('admin.reason', ['reason' => $u['reject_reason']])) ?><?php endif ?>
            <?php else: ?>
              <?php if ($isAdmin): ?><span class="pill pill-hot"><?= e(t($isMain ? 'admin.role_main' : 'admin.role_admin')) ?></span><?php endif ?>
              <span class="pill <?= $u['status'] === 'active' ? 'pill-good' : 'pill-muted' ?>"><?= e(t('admin.status_' . $u['status'])) ?></span>
              <?= e(t('admin.last_login', ['date' => $u['last_login_at'] ? local_datetime($u['last_login_at']) : t('admin.never')])) ?>
            <?php endif ?>
          </div>
        </div>

        <div class="user-actions">
          <?php if ($tab === 'pending'): ?>
            <form method="post" action="<?= e(url('/admin/users/' . $u['id'] . '/approve')) ?>" class="approve-form">
              <?= csrf_field() ?>
              <input type="hidden" name="tab" value="pending">
              <button class="btn btn-small btn-primary"><?= e(t('admin.approve')) ?></button>
            </form>
            <details class="reject-box">
              <summary class="btn btn-small btn-danger-outline"><?= e(t('admin.reject')) ?></summary>
              <form method="post" action="<?= e(url('/admin/users/' . $u['id'] . '/reject')) ?>" class="reject-form">
                <?= csrf_field() ?>
                <input type="hidden" name="tab" value="pending">
                <input type="text" name="reason" maxlength="200" placeholder="<?= e(t('admin.reject_reason')) ?>">
                <button class="btn btn-small btn-danger"><?= e(t('admin.reject')) ?></button>
              </form>
            </details>
          <?php elseif ($tab === 'rejected'): ?>
            <?= $action($u, 'unblock', t('admin.unblock'), 'btn btn-small', null) ?>
            <?= $action($u, 'approve', t('admin.approve'), 'btn btn-small btn-primary') ?>
            <?= $action($u, 'delete', t('admin.delete'), 'btn btn-small btn-danger-outline', t('admin.confirm_delete', ['name' => $u['username']])) ?>
          <?php elseif ($canManage): ?>
            <?php if ($viewerIsMain && $isAdmin): ?>
              <?= $action($u, 'remove-admin', t('admin.remove_admin'), 'btn btn-small', t('admin.confirm_remove_admin', ['name' => $u['username']])) ?>
            <?php elseif ($viewerIsMain && $u['status'] === 'active'): ?>
              <?= $action($u, 'make-admin', t('admin.make_admin'), 'btn btn-small', t('admin.confirm_make_admin', ['name' => $u['username']])) ?>
            <?php endif ?>
            <?php if ($u['status'] === 'active'): ?>
              <?= $action($u, 'reset-link', t('admin.reset_link')) ?>
              <?= $action($u, 'disable', t('admin.disable'), 'btn btn-small btn-danger-outline', t('admin.confirm_disable', ['name' => $u['username']])) ?>
            <?php else: ?>
              <?= $action($u, 'enable', t('admin.enable'), 'btn btn-small btn-primary') ?>
              <?= $action($u, 'delete', t('admin.delete'), 'btn btn-small btn-danger-outline', t('admin.confirm_delete', ['name' => $u['username']])) ?>
            <?php endif ?>
          <?php endif ?>
        </div>
      </li>
    <?php endforeach ?>
  </ul>
  <?php if ($tab === 'rejected'): ?><p class="muted small"><?= e(t('admin.unblock_hint')) ?></p><?php endif ?>
<?php endif ?>
