<?php
declare(strict_types=1);

namespace App;

final class Auth
{
    private const REMEMBER_COOKIE = 'rating_remember';
    private const REMEMBER_DAYS = 30;

    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $shared = SharedLogin::enabled();
        $id = Session::get('user_id');
        if (is_int($id)) {
            self::$user = self::activeUser($id);
            // Signed in through the shared login, which has since ended (signed out in another app).
            if (self::$user !== null && $shared && Session::get('shared_login') === true && !SharedLogin::isCurrent($id)) {
                self::$user = null;
            }
            if (self::$user === null) {
                self::endLocalSession();
            }
        } elseif (!$shared && is_string($_COOKIE[self::REMEMBER_COOKIE] ?? null)) {
            self::$user = self::fromRememberCookie($_COOKIE[self::REMEMBER_COOKIE]);
        }
        // Signed in to one of the other apps: signed in here too.
        if (self::$user === null && $shared && ($user = SharedLogin::userFromCookie()) !== null) {
            Session::regenerate();
            Session::set('user_id', (int) $user['id']);
            Session::set('shared_login', true);
            App::db()->update('users', ['last_login_at' => gmdate('Y-m-d H:i:s')], 'id = :id', ['id' => $user['id']]);
            self::$user = self::activeUser((int) $user['id']);
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && App::isAdminUser($u);
    }

    /** Only the main admin may appoint or remove admins, and manage their accounts. */
    public static function isMainAdmin(): bool
    {
        $u = self::user();
        return $u !== null && App::isAdminEmail($u['email']);
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    /**
     * Check credentials. Returns [user|null, reason] where reason is
     * ok | invalid | pending | rejected | disabled. Account status is only revealed
     * after a correct password, so nobody can probe which emails are registered.
     */
    public static function attempt(string $identifier, string $password): array
    {
        if (SharedLogin::enabled()) {
            return SharedLogin::attempt($identifier, $password);
        }
        $user = App::db()->one(
            'SELECT * FROM users WHERE username = :id OR email = :id LIMIT 1',
            ['id' => $identifier]
        );
        if ($user === null) {
            password_verify($password, self::hashPassword('timing-equaliser')); // same cost as a real check
            return [null, 'invalid'];
        }
        if (!password_verify($password, $user['password_hash'])) {
            return [null, 'invalid'];
        }
        if ($user['status'] !== 'active') {
            return [null, $user['status']];
        }
        if (password_needs_rehash($user['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
            App::db()->update('users', ['password_hash' => self::hashPassword($password)], 'id = :id', ['id' => $user['id']]);
        }
        return [$user, 'ok'];
    }

    public static function login(array $user, bool $remember): void
    {
        Session::regenerate();
        Session::set('user_id', (int) $user['id']);
        App::db()->update('users', ['last_login_at' => gmdate('Y-m-d H:i:s')], 'id = :id', ['id' => $user['id']]);
        if (SharedLogin::enabled()) {
            // One sign-in for all the apps; "remember me" is kept by the shared login cookie.
            SharedLogin::start($user, $remember);
            Session::set('shared_login', true);
        } elseif ($remember) {
            self::issueRememberToken((int) $user['id']);
        }
        self::$user = self::activeUser((int) $user['id']);
        self::$loaded = true;
    }

    public static function logout(): void
    {
        if (SharedLogin::enabled()) {
            SharedLogin::end(); // signs out of every app in this browser
        }
        self::endLocalSession();
    }

    private static function endLocalSession(): void
    {
        $cookie = $_COOKIE[self::REMEMBER_COOKIE] ?? null;
        if (is_string($cookie)) {
            App::db()->run('DELETE FROM remember_tokens WHERE token_hash = ?', [Security::hashToken($cookie)]);
            self::setRememberCookie('', time() - 3600);
        }
        Session::destroy();
        Session::start();
        self::$user = null;
    }

    /** Sign out every device of a user (password change, account disabled). */
    public static function forgetDevices(int $userId): void
    {
        App::db()->run('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);
    }

    /** Checks a signed-in user's password (the shared one when shared login is on). */
    public static function verifyPassword(array $user, string $password): bool
    {
        return SharedLogin::enabled()
            ? SharedLogin::verifyFor($user, $password)
            : password_verify($password, (string) $user['password_hash']);
    }

    /** After a user's password changed: with shared login it becomes their password in every app. */
    public static function passwordChanged(int $userId): void
    {
        if (SharedLogin::enabled()) {
            SharedLogin::passwordChanged($userId);
        }
    }

    /** Reload the signed-in user after their row changed. */
    public static function refresh(): void
    {
        $id = Session::get('user_id');
        self::$user = is_int($id) ? self::activeUser($id) : null;
    }

    private static function activeUser(int $id): ?array
    {
        return App::db()->one("SELECT * FROM users WHERE id = ? AND status = 'active'", [$id]);
    }

    private static function fromRememberCookie(string $token): ?array
    {
        $row = App::db()->one(
            "SELECT * FROM remember_tokens WHERE token_hash = ? AND expires_at > datetime('now')",
            [Security::hashToken($token)]
        );
        if ($row === null) {
            self::setRememberCookie('', time() - 3600);
            return null;
        }
        $user = self::activeUser((int) $row['user_id']);
        if ($user === null) {
            return null;
        }
        // Rotate the token on use so a stolen cookie stops working once the owner returns.
        App::db()->run('DELETE FROM remember_tokens WHERE id = ?', [$row['id']]);
        Session::regenerate();
        Session::set('user_id', (int) $user['id']);
        self::issueRememberToken((int) $user['id']);
        return $user;
    }

    private static function issueRememberToken(int $userId): void
    {
        $token = Security::newToken();
        $expires = time() + 86400 * self::REMEMBER_DAYS;
        App::db()->insert('remember_tokens', [
            'user_id'    => $userId,
            'token_hash' => Security::hashToken($token),
            'expires_at' => gmdate('Y-m-d H:i:s', $expires),
        ]);
        self::setRememberCookie($token, $expires);
    }

    private static function setRememberCookie(string $value, int $expires): void
    {
        setcookie(self::REMEMBER_COOKIE, $value, [
            'expires'  => $expires,
            'path'     => App::basePath() . '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
