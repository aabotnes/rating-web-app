<?php
declare(strict_types=1);

namespace App\Controllers;

use App\App;
use App\Auth;
use App\I18n;
use App\Mailer;
use App\Palette;
use App\RateLimiter;
use App\Request;
use App\Security;
use App\Session;
use App\Validator;

final class AuthController extends Controller
{
    public function loginForm(): void
    {
        $this->requireGuest();
        $hasAdmin = (bool) App::db()->value('SELECT 1 FROM users WHERE email = ? AND status = ?', [App::config('admin_email'), 'active']);
        $this->view('auth/login', ['title' => t('login.title'), 'needsSetup' => !$hasAdmin, 'joinLink' => \App\JoinLinks::pending()]);
    }

    public function login(): void
    {
        $this->requireGuest();
        $identifier = Request::input('identifier');
        $password = Request::raw('password');
        $input = ['identifier' => $identifier];

        if (RateLimiter::tooMany('login', $identifier)) {
            back_with([t('login.too_many')], $input);
        }

        [$user, $reason] = Auth::attempt($identifier, $password);
        // Still waiting for approval, but came through an invite link (right password): join on approval.
        if ($reason === 'pending' && ($link = \App\JoinLinks::pending()) !== null) {
            $pending = App::db()->one('SELECT id FROM users WHERE username = :id OR email = :id LIMIT 1', ['id' => $identifier]);
            \App\JoinLinks::request((int) $pending['id'], $link);
            \App\JoinLinks::forget();
            back_with([t('login.pending'), t('join.done', ['game' => $link['game_name']])], $input);
        }
        if ($user === null) {
            if ($reason === 'invalid') {
                RateLimiter::hit('login', $identifier, false);
            }
            back_with([t('login.' . $reason)], $input);
        }

        RateLimiter::hit('login', $identifier, true);
        Auth::login($user, Request::input('remember') === '1');
        // Came through a game's invite link: continue to it.
        if (($link = \App\JoinLinks::pending()) !== null) {
            redirect('/join/' . $link['token']);
        }
        redirect('/');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }

    public function registerForm(): void
    {
        $this->requireGuest();
        $this->view('auth/register', ['title' => t('register.title'), 'joinLink' => \App\JoinLinks::pending()]);
    }

    public function register(): void
    {
        $this->requireGuest();
        $db = App::db();
        $username = Request::input('username');
        $email = mb_strtolower(Request::input('email'));
        $password = Request::raw('password');
        $color = \App\Palette::fromInput(Request::input('color'), Request::input('color_custom'));
        $input = ['username' => $username, 'email' => $email, 'color' => $color];

        // Bots fill in every field, including this hidden one. Pretend all went well.
        if (Request::input('website') !== '') {
            redirect('/register/done');
        }
        if (RateLimiter::tooMany('register', $email)) {
            back_with([t('register.too_many')], $input);
        }
        RateLimiter::hit('register', $email, false);

        $errors = array_filter([
            Validator::username($username),
            Validator::email($email),
            Validator::password($password),
            Palette::isValid($color) ? null : t('validation.color'),
        ]);

        if ($errors === [] && App::isAdminEmail($email)) {
            $errors[] = t('register.email_reserved');
        }
        if ($errors === []) {
            $existing = $db->one('SELECT status FROM users WHERE email = ?', [$email]);
            if ($existing !== null) {
                $errors[] = match ($existing['status']) {
                    'rejected' => t('register.blocked'),
                    'pending'  => t('register.already_pending'),
                    default    => t('register.email_taken'),
                };
            } elseif ($db->value('SELECT 1 FROM users WHERE username = ?', [$username])) {
                $errors[] = t('register.username_taken');
            }
            if ($errors === [] && \App\SharedLogin::enabled()) {
                // Already has an account in one of the other apps: that login works here too.
                $conflict = \App\SharedLogin::conflict($username, $email);
                if ($conflict !== null) {
                    $errors[] = t($conflict === 'email' ? 'register.email_elsewhere' : 'register.username_taken');
                }
            }
        }
        if ($errors !== []) {
            back_with(array_values($errors), $input);
        }

        $userId = $db->insert('users', [
            'username'        => $username,
            'email'           => $email,
            'password_hash'   => Auth::hashPassword($password),
            'display_name'    => $username,
            'preferred_color' => $color,
            'language'        => I18n::lang(),
            'theme'           => \App\Prefs::theme(),
            'status'          => 'pending',
        ]);
        if (\App\SharedLogin::enabled()) {
            \App\SharedLogin::registered($userId);
        }

        if (Mailer::enabled()) {
            Mailer::send(
                (string) App::config('admin_email'),
                t('mail.new_registration_subject', ['username' => $username]),
                t('mail.new_registration_body', ['username' => $username, 'email' => $email, 'url' => absolute_url('/admin')])
            );
        }
        // Came through a game's invite link: they join that game when approved.
        $link = \App\JoinLinks::pending();
        if ($link !== null) {
            \App\JoinLinks::request($userId, $link);
            \App\JoinLinks::forget();
            Session::flash('join_game', $link['game_name']);
        }
        \App\Push::newRegistration($username, $email, $link['game_name'] ?? null);
        redirect('/register/done');
    }

    public function registered(): void
    {
        $this->view('auth/registered', ['title' => t('register.done_title'), 'joinGame' => Session::get('join_game')]);
    }

    public function forgotForm(): void
    {
        $this->requireGuest();
        $this->view('auth/forgot', ['title' => t('forgot.title'), 'mailEnabled' => Mailer::enabled()]);
    }

    public function forgot(): void
    {
        $this->requireGuest();
        if (!Mailer::enabled()) {
            redirect('/forgot');
        }
        $email = mb_strtolower(Request::input('email'));
        if (RateLimiter::tooMany('forgot', $email)) {
            back_with([t('forgot.too_many')], ['email' => $email]);
        }
        RateLimiter::hit('forgot', $email, false);

        $user = App::db()->one("SELECT * FROM users WHERE email = ? AND status = 'active'", [$email]);
        if ($user !== null) {
            $token = self::createResetToken((int) $user['id'], 3600, null);
            Mailer::send($email, t('mail.reset_subject'), t('mail.reset_body', [
                'name' => $user['display_name'],
                'url'  => absolute_url('/reset/' . $token),
            ]));
        }
        // Same answer whether or not the email exists.
        Session::flash('success', t('forgot.sent'));
        redirect('/login');
    }

    public function resetForm(string $token): void
    {
        $this->requireGuest();
        $row = self::findReset($token);
        $this->view('auth/reset', ['title' => t('reset.title'), 'token' => $token, 'valid' => $row !== null]);
    }

    public function reset(string $token): void
    {
        $this->requireGuest();
        $row = self::findReset($token);
        if ($row === null) {
            back_with([t('reset.invalid')]);
        }
        $password = Request::raw('password');
        if ($error = Validator::password($password)) {
            back_with([$error]);
        }

        $db = App::db();
        $db->transaction(function ($db) use ($row, $password) {
            $db->update('users', ['password_hash' => Auth::hashPassword($password)], 'id = :id', ['id' => $row['user_id']]);
            $db->run("UPDATE password_resets SET used_at = datetime('now') WHERE user_id = ? AND used_at IS NULL", [$row['user_id']]);
        });
        Auth::forgetDevices((int) $row['user_id']);
        Auth::passwordChanged((int) $row['user_id']);

        Session::flash('success', t('reset.done'));
        redirect('/login');
    }

    /** Creates a single-use reset token and returns the raw value for the link. */
    public static function createResetToken(int $userId, int $ttlSeconds, ?int $createdBy): string
    {
        $token = Security::newToken();
        App::db()->insert('password_resets', [
            'user_id'    => $userId,
            'token_hash' => Security::hashToken($token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $ttlSeconds),
            'created_by' => $createdBy,
        ]);
        return $token;
    }

    private static function findReset(string $token): ?array
    {
        return App::db()->one(
            "SELECT r.* FROM password_resets r JOIN users u ON u.id = r.user_id
             WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > datetime('now') AND u.status = 'active'",
            [Security::hashToken($token)]
        );
    }
}
