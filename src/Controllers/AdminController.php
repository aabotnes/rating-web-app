<?php
declare(strict_types=1);

namespace App\Controllers;

use App\App;
use App\Auth;
use App\Mailer;
use App\Request;
use App\Session;

final class AdminController extends Controller
{
    private const TABS = ['pending', 'rejected', 'users', 'system'];

    public function index(): void
    {
        $this->requireAdmin();
        $tab = Request::query('tab', 'pending');
        $tab = in_array($tab, self::TABS, true) ? $tab : 'pending';
        $db = App::db();

        $counts = [];
        foreach ($db->all('SELECT status, COUNT(*) AS n FROM users GROUP BY status') as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }

        $checks = \App\SystemCheck::run();
        $counts['system_fail'] = count(array_filter($checks, static fn (array $c): bool => $c['status'] === 'fail'));

        $q = Request::query('q');
        $users = match ($tab) {
            'system' => [],
            'pending'  => $db->all("SELECT * FROM users WHERE status = 'pending' ORDER BY created_at"),
            'rejected' => $db->all(
                "SELECT u.*, r.display_name AS rejected_by_name FROM users u
                 LEFT JOIN users r ON r.id = u.rejected_by
                 WHERE u.status = 'rejected' ORDER BY u.rejected_at DESC"
            ),
            'users'    => $db->all(
                "SELECT * FROM users WHERE status IN ('active', 'disabled')
                 AND (:q = '' OR username LIKE :like OR email LIKE :like OR display_name LIKE :like)
                 ORDER BY status, username COLLATE NOCASE",
                ['q' => $q, 'like' => '%' . $q . '%']
            ),
        };

        $this->view('admin/index', [
            'title'     => t('admin.title'),
            'tab'       => $tab,
            'users'     => $users,
            'counts'    => $counts,
            'q'         => $q,
            'resetLink' => Session::get('reset_link'),
            'checks'    => $checks,
            'joinRequests' => $tab === 'pending' ? \App\JoinLinks::requestsByUser() : [],
        ]);
    }

    public function action(string $id, string $action): void
    {
        $admin = $this->requireAdmin();
        $db = App::db();
        $user = $db->one('SELECT * FROM users WHERE id = ?', [(int) $id]);
        $tab = $this->safeTab(Request::input('tab'));

        // Nobody can change the main admin; only the main admin can change other admins.
        if ($user === null || App::isAdminEmail($user['email'])
            || (!empty($user['is_admin']) && !Auth::isMainAdmin())) {
            Session::flash('errors', [t('admin.not_allowed')]);
            redirect('/admin', ['tab' => $tab]);
        }

        $status = $user['status'];
        $now = gmdate('Y-m-d H:i:s');
        $name = $user['username'];

        switch ($action) {
            case 'approve':
                $this->expect($status, ['pending', 'rejected'], $tab);
                $db->update('users', [
                    'status' => 'active', 'approved_at' => $now, 'approved_by' => $admin['id'],
                    'rejected_at' => null, 'rejected_by' => null, 'reject_reason' => null,
                ], 'id = :id', ['id' => $user['id']]);
                // Came through a game's invite link: straight into that game.
                $joined = \App\JoinLinks::approve($user);
                if ($joined > 0) {
                    Session::flash('success', t('admin.approved_joined', ['name' => $name, 'n' => $joined]));
                }
                if (Mailer::enabled()) {
                    Mailer::send($user['email'], t('mail.approved_subject'), t('mail.approved_body', [
                        'name' => $user['display_name'], 'url' => absolute_url('/login'),
                    ]));
                }
                if ($joined === 0) {
                        Session::flash('success', t('admin.approved', ['name' => $name]));
                }
                break;

            case 'reject':
                $this->expect($status, ['pending'], $tab);
                $reason = mb_substr(Request::input('reason'), 0, 200);
                $db->update('users', [
                    'status' => 'rejected', 'rejected_at' => $now, 'rejected_by' => $admin['id'],
                    'reject_reason' => $reason !== '' ? $reason : null,
                ], 'id = :id', ['id' => $user['id']]);
                Session::flash('success', t('admin.rejected', ['name' => $name]));
                break;

            case 'unblock':
                $this->expect($status, ['rejected'], $tab);
                $db->update('users', [
                    'status' => 'pending', 'rejected_at' => null, 'rejected_by' => null, 'reject_reason' => null,
                ], 'id = :id', ['id' => $user['id']]);
                Session::flash('success', t('admin.unblocked', ['name' => $name]));
                break;

            case 'disable':
                $this->expect($status, ['active'], $tab);
                $db->update('users', ['status' => 'disabled'], 'id = :id', ['id' => $user['id']]);
                Auth::forgetDevices((int) $user['id']);
                Session::flash('success', t('admin.disabled', ['name' => $name]));
                break;

            case 'enable':
                $this->expect($status, ['disabled'], $tab);
                $db->update('users', ['status' => 'active'], 'id = :id', ['id' => $user['id']]);
                Session::flash('success', t('admin.enabled', ['name' => $name]));
                break;

            case 'make-admin':
            case 'remove-admin':
                $makeAdmin = $action === 'make-admin';
                if (!Auth::isMainAdmin() || !empty($user['is_admin']) === $makeAdmin) {
                    Session::flash('errors', [t('admin.not_allowed')]);
                    break;
                }
                $this->expect($status, $makeAdmin ? ['active'] : ['active', 'disabled'], $tab);
                $db->update('users', ['is_admin' => $makeAdmin ? 1 : 0], 'id = :id', ['id' => $user['id']]);
                Session::flash('success', t($makeAdmin ? 'admin.made_admin' : 'admin.removed_admin', ['name' => $name]));
                break;

            case 'reset-link':
                $this->expect($status, ['active'], $tab);
                $token = AuthController::createResetToken((int) $user['id'], 86400, (int) $admin['id']);
                Session::flash('reset_link', [
                    'name' => $name,
                    'url'  => absolute_url('/reset/' . $token),
                ]);
                break;

            case 'delete':
                // Only rejected or disabled accounts; everything about them goes (see Accounts::delete).
                $this->expect($status, ['rejected', 'disabled'], $tab);
                \App\Accounts::delete((int) $user['id']);
                Session::flash('success', t('admin.deleted', ['name' => $name]));
                break;

            default:
                http_response_code(404);
                \App\View::error(404);
                return;
        }
        redirect('/admin', ['tab' => $tab]);
    }

    /** Delete every rejected, or every disabled, account at once. */
    public function purge(string $status): void
    {
        $this->requireAdmin();
        if (!in_array($status, ['rejected', 'disabled'], true)) {
            http_response_code(404);
            \App\View::error(404);
            return;
        }
        $tab = $status === 'rejected' ? 'rejected' : 'users';
        $n = 0;
        foreach (App::db()->all('SELECT * FROM users WHERE status = ?', [$status]) as $user) {
            // The same limits as one by one: never the main admin, and admins only by the main admin.
            if (App::isAdminEmail($user['email']) || (!empty($user['is_admin']) && !Auth::isMainAdmin())) {
                continue;
            }
            \App\Accounts::delete((int) $user['id']);
            $n++;
        }
        Session::flash('success', t('admin.purged', ['n' => $n]));
        redirect('/admin', ['tab' => $tab]);
    }

    private function expect(string $status, array $allowed, string $tab): void
    {
        if (!in_array($status, $allowed, true)) {
            Session::flash('errors', [t('admin.not_allowed')]);
            redirect('/admin', ['tab' => $tab]);
        }
    }

    private function safeTab(string $tab): string
    {
        return in_array($tab, self::TABS, true) ? $tab : 'pending';
    }
}
