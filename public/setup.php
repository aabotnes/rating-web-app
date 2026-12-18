<?php
declare(strict_types=1);

/*
 * One-time setup: creates the admin account for the email in config.php, then deletes
 * this file. If the file cannot delete itself it still refuses to run once an admin exists.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use App\App;
use App\Auth;
use App\Csrf;
use App\I18n;
use App\Palette;
use App\Request;
use App\Security;
use App\Session;
use App\Validator;
use App\View;

Security::enforceHttps();
Security::redirectOldAddress();
Session::start();
I18n::init(null);
Security::sendHeaders();

/** Deletes this file on the server. Kept during local development so the source isn't lost. */
function removeSelf(): bool
{
    return App::isLocal() || @unlink(__FILE__);
}

$db = App::db();
$adminEmail = mb_strtolower((string) App::config('admin_email'));
$adminName = (string) App::config('admin_name', 'Admin');

if ($db->value("SELECT 1 FROM users WHERE email = ? AND status = 'active'", [$adminEmail])) {
    removeSelf();
    header('Location: ' . url('/login'), true, 303);
    exit;
}

$errors = [];
if (Request::method() === 'POST') {
    if (!Csrf::verify()) {
        $errors[] = t('error.419');
    } else {
        $username = Request::input('username');
        $password = Request::raw('password');
        $errors = array_values(array_filter([Validator::username($username), Validator::password($password)]));

        if ($errors === []) {
            $db->transaction(function ($db) use ($adminEmail, $adminName, $username, $password) {
                // A leftover row with the admin email (should never happen, registration refuses it) is replaced.
                $db->run('DELETE FROM users WHERE email = ?', [$adminEmail]);
                $db->insert('users', [
                    'username'        => $username,
                    'email'           => $adminEmail,
                    'password_hash'   => Auth::hashPassword($password),
                    'display_name'    => $adminName,
                    'preferred_color' => array_key_first(Palette::COLORS),
                    'language'        => I18n::lang(),
                    'theme'           => \App\Prefs::defaultTheme(),
                    'status'          => 'active',
                    'approved_at'     => gmdate('Y-m-d H:i:s'),
                ]);
            });
            $deleted = removeSelf();
            Session::flash('success', t($deleted ? 'setup.done' : 'setup.done_delete_manually'));
            header('Location: ' . url('/login'), true, 303);
            exit;
        }
    }
}

View::render('setup', [
    'title'      => t('setup.title'),
    'errors'     => $errors,
    'adminEmail' => $adminEmail,
    'adminName'  => $adminName,
]);
