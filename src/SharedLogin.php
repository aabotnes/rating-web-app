<?php
declare(strict_types=1);

namespace App;

/**
 * One login for all of the Abot apps on the NAS (AbotVault, the planner, AbotRate).
 *
 * The apps keep their own users table, approvals and data. A small shared database holds one
 * account per person (username, email, password) and links it to that person's user in each app.
 * Signing in to one app sets a cookie on the parent domain (e.g. abotnas.myds.me), so the other
 * apps on its subdomains sign the person in without asking again. Signing out ends it everywhere.
 *
 * This exact file is shared by all three apps: keep the copies the same.
 *
 * Switched off unless config.php has a 'shared_login' entry:
 *   'shared_login' => [
 *       'db'            => '/volume1/abot-accounts/accounts.sqlite', // the same file for every app
 *       'app'           => 'rating',                                  // this app's name: vault | planner | rating
 *       'cookie_domain' => 'abotnas.myds.me',                         // parent domain of all apps
 *       'auto_approve'  => true,  // approved in another app = approved here too
 *   ],
 */
final class SharedLogin
{
    public const COOKIE = 'abot_login';
    private const REMEMBER_DAYS = 30;
    private const SESSION_HOURS = 12;

    public const SCHEMA = <<<'SQL'
        CREATE TABLE IF NOT EXISTS accounts (
            id             INTEGER PRIMARY KEY,
            username       TEXT NOT NULL COLLATE NOCASE UNIQUE,
            email          TEXT NOT NULL COLLATE NOCASE UNIQUE,
            password_hash  TEXT NOT NULL,
            -- Other passwords this person had in other apps before the merge. Any of them signs in
            -- once; the one used then becomes the only password.
            legacy_hashes  TEXT NOT NULL DEFAULT '[]',
            display_name   TEXT NOT NULL,
            created_at     TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at     TEXT NOT NULL DEFAULT (datetime('now'))
        );
        CREATE TABLE IF NOT EXISTS account_links (
            account_id  INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,
            app         TEXT    NOT NULL,
            user_id     INTEGER NOT NULL,             -- users.id in that app's own database
            active      INTEGER NOT NULL DEFAULT 0,   -- approved in that app (as last seen)
            linked_at   TEXT    NOT NULL DEFAULT (datetime('now')),
            PRIMARY KEY (app, user_id),
            UNIQUE (account_id, app)
        );
        CREATE TABLE IF NOT EXISTS login_sessions (
            id          INTEGER PRIMARY KEY,
            account_id  INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,
            token_hash  TEXT    NOT NULL UNIQUE,
            expires_at  TEXT    NOT NULL,
            created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
        );
        CREATE INDEX IF NOT EXISTS login_sessions_account ON login_sessions(account_id);
        SQL;

    private static ?Db $db = null;
    private static ?int $currentAccount = null;
    private static bool $currentLoaded = false;

    public static function enabled(): bool
    {
        $c = App::config('shared_login');
        return is_array($c) && ($c['db'] ?? '') !== '' && ($c['app'] ?? '') !== '';
    }

    public static function appName(): string
    {
        return (string) (App::config('shared_login')['app'] ?? '');
    }

    public static function db(): Db
    {
        if (self::$db === null) {
            $file = (string) App::config('shared_login')['db'];
            $dir = dirname($file);
            if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
                throw new \RuntimeException("Cannot create the shared login folder: $dir");
            }
            self::$db = new Db($file);
            self::$db->pdo->exec(self::SCHEMA);
        }
        return self::$db;
    }

    // ---------------------------------------------------------------- signing in with a password

    /**
     * Check credentials against the shared accounts. Returns [local user|null, reason] like
     * Auth::attempt. A person who only exists in this app so far (not merged yet) is checked against
     * this app's own users and gets a shared account on the spot, so nobody is ever locked out.
     */
    public static function attempt(string $identifier, string $password): array
    {
        $db = self::db();
        $candidates = $db->all('SELECT * FROM accounts WHERE username = :id OR email = :id', ['id' => $identifier]);
        // The username this person has in this app: the shared account may carry another one
        // (e.g. ola2, when another Ola had "ola" first). The same email means the same person.
        $email = App::db()->value('SELECT email FROM users WHERE username = ?', [$identifier]);
        if ($email !== null && ($own = $db->one('SELECT * FROM accounts WHERE email = ?', [$email])) !== null
            && !in_array($own['id'], array_column($candidates, 'id'))) {
            $candidates[] = $own;
        }
        if ($candidates === []) {
            return self::attemptLocalOnly($identifier, $password);
        }
        $account = null;
        foreach ($candidates as $candidate) {
            if (self::verify($candidate, $password)) {
                $account = $candidate;
                break;
            }
        }
        if ($account === null) {
            return [null, 'invalid'];
        }
        $account = self::account((int) $account['id']);
        $user = self::localUser($account, true);
        if ($user === null) {
            return [null, 'invalid'];
        }
        if ($user['status'] !== 'active') {
            return [null, $user['status']];
        }
        return [$user, 'ok'];
    }

    /** Checks a password for a signed-in user (e.g. before changing it). */
    public static function verifyFor(array $user, string $password): bool
    {
        $account = self::accountForUser((int) $user['id']);
        return $account !== null
            ? self::verify($account, $password)
            : password_verify($password, (string) $user['password_hash']);
    }

    private static function attemptLocalOnly(string $identifier, string $password): array
    {
        $local = App::db();
        $user = $local->one('SELECT * FROM users WHERE username = :id OR email = :id LIMIT 1', ['id' => $identifier]);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            if ($user === null) {
                password_verify($password, Auth::hashPassword('timing-equaliser'));
            }
            return [null, 'invalid'];
        }
        self::createAccountFor($user);
        if ($user['status'] !== 'active') {
            return [null, $user['status']];
        }
        return [$user, 'ok'];
    }

    private static function verify(array $account, string $password): bool
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        if (password_verify($password, (string) $account['password_hash'])) {
            if (password_needs_rehash((string) $account['password_hash'], $algo)) {
                self::storePassword((int) $account['id'], Auth::hashPassword($password));
            }
            return true;
        }
        // A password from another app before the merge: it becomes the one password from now on.
        foreach (json_decode((string) $account['legacy_hashes'], true) ?: [] as $hash) {
            if (is_string($hash) && password_verify($password, $hash)) {
                self::storePassword((int) $account['id'], Auth::hashPassword($password));
                return true;
            }
        }
        password_verify($password, Auth::hashPassword('timing-equaliser'));
        return false;
    }

    // ---------------------------------------------------------------- sessions across the apps

    /** Starts the shared sign-in after a successful password check in this app. */
    public static function start(array $user, bool $remember): void
    {
        $account = self::accountForUser((int) $user['id']) ?? self::createAccountFor($user);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expires = $remember ? time() + 86400 * self::REMEMBER_DAYS : time() + 3600 * self::SESSION_HOURS;
        $db = self::db();
        $db->run("DELETE FROM login_sessions WHERE expires_at < datetime('now')");
        $db->insert('login_sessions', [
            'account_id' => (int) $account['id'],
            'token_hash' => self::hash($token),
            'expires_at' => gmdate('Y-m-d H:i:s', $expires),
        ]);
        self::setCookie($token, $remember ? $expires : 0);
        self::$currentAccount = (int) $account['id'];
        self::$currentLoaded = true;
    }

    /** The account signed in through the shared cookie, or null. */
    public static function currentAccountId(): ?int
    {
        if (!self::$currentLoaded) {
            self::$currentLoaded = true;
            $token = $_COOKIE[self::COOKIE] ?? null;
            if (is_string($token) && $token !== '') {
                $id = self::db()->value(
                    "SELECT account_id FROM login_sessions WHERE token_hash = ? AND expires_at > datetime('now')",
                    [self::hash($token)]
                );
                self::$currentAccount = $id === null ? null : (int) $id;
            }
        }
        return self::$currentAccount;
    }

    /**
     * Signed in to another app: the matching user here, if approved. Creates the user here on the
     * first visit (approved straight away when approved elsewhere and auto_approve is on).
     */
    public static function userFromCookie(): ?array
    {
        $accountId = self::currentAccountId();
        if ($accountId === null) {
            return null;
        }
        $account = self::account($accountId);
        $user = $account === null ? null : self::localUser($account, true);
        return $user !== null && $user['status'] === 'active' ? $user : null;
    }

    /** True when this app's user belongs to the account signed in through the shared cookie. */
    public static function isCurrent(int $userId): bool
    {
        $accountId = self::currentAccountId();
        if ($accountId === null) {
            return false;
        }
        return (bool) self::db()->value(
            'SELECT 1 FROM account_links WHERE account_id = ? AND app = ? AND user_id = ?',
            [$accountId, self::appName(), $userId]
        );
    }

    /** Signs out of every app in this browser. */
    public static function end(): void
    {
        $token = $_COOKIE[self::COOKIE] ?? null;
        if (is_string($token) && $token !== '') {
            self::db()->run('DELETE FROM login_sessions WHERE token_hash = ?', [self::hash($token)]);
        }
        self::setCookie('', time() - 3600);
        self::$currentAccount = null;
        self::$currentLoaded = true;
    }

    // ---------------------------------------------------------------- keeping accounts in step

    /**
     * Before a registration here: null when the username and email are free in all apps, else the
     * reason ('email' or 'username').
     */
    public static function conflict(string $username, string $email): ?string
    {
        $db = self::db();
        if ($db->value('SELECT 1 FROM accounts WHERE email = ?', [$email])) {
            return 'email';
        }
        if ($db->value('SELECT 1 FROM accounts WHERE username = ?', [$username])) {
            return 'username';
        }
        return null;
    }

    /** After a registration or any other new user here. */
    public static function registered(int $userId): void
    {
        $user = App::db()->one('SELECT * FROM users WHERE id = ?', [$userId]);
        if ($user !== null && self::accountForUser($userId) === null) {
            self::createAccountFor($user);
        }
    }

    /**
     * The user's password changed here (settings, reset link): it becomes the password for all
     * apps, and every other browser is signed out.
     */
    public static function passwordChanged(int $userId): void
    {
        $user = App::db()->one('SELECT * FROM users WHERE id = ?', [$userId]);
        $account = self::accountForUser($userId);
        if ($user === null || $account === null) {
            return;
        }
        self::storePassword((int) $account['id'], (string) $user['password_hash']);
        $keep = $_COOKIE[self::COOKIE] ?? '';
        self::db()->run(
            'DELETE FROM login_sessions WHERE account_id = ? AND token_hash <> ?',
            [(int) $account['id'], is_string($keep) ? self::hash($keep) : '']
        );
    }

    /** The user was deleted here. The account goes too once no app has them any more. */
    public static function deleted(int $userId): void
    {
        $account = self::accountForUser($userId);
        if ($account === null) {
            return;
        }
        $db = self::db();
        $db->run('DELETE FROM account_links WHERE app = ? AND user_id = ?', [self::appName(), $userId]);
        if (!$db->value('SELECT 1 FROM account_links WHERE account_id = ?', [(int) $account['id']])) {
            $db->run('DELETE FROM accounts WHERE id = ?', [(int) $account['id']]);
        }
    }

    // ---------------------------------------------------------------- internals

    private static function account(int $id): ?array
    {
        return self::db()->one('SELECT * FROM accounts WHERE id = ?', [$id]);
    }

    private static function accountForUser(int $userId): ?array
    {
        return self::db()->one(
            'SELECT a.* FROM accounts a JOIN account_links l ON l.account_id = a.id WHERE l.app = ? AND l.user_id = ?',
            [self::appName(), $userId]
        );
    }

    /**
     * This app's user for a shared account: the linked one, else one with the same email (linked
     * now), else a new one when $create. Keeps the local password in step with the shared one, so
     * switching shared login off again leaves everyone with their latest password.
     */
    private static function localUser(array $account, bool $create): ?array
    {
        $local = App::db();
        $app = self::appName();
        $link = self::db()->one('SELECT user_id FROM account_links WHERE account_id = ? AND app = ?', [(int) $account['id'], $app]);
        $user = $link === null ? null : $local->one('SELECT * FROM users WHERE id = ?', [(int) $link['user_id']]);
        if ($user === null && $link !== null) {
            // Deleted here since: forget the stale link.
            self::db()->run('DELETE FROM account_links WHERE account_id = ? AND app = ?', [(int) $account['id'], $app]);
        }
        if ($user === null) {
            $user = $local->one('SELECT * FROM users WHERE email = ?', [$account['email']]);
        }
        if ($user === null && !$create) {
            return null;
        }
        if ($user === null) {
            $active = !empty(App::config('shared_login')['auto_approve'])
                && self::db()->value('SELECT 1 FROM account_links WHERE account_id = ? AND active = 1', [(int) $account['id']]);
            $username = (string) $account['username'];
            for ($n = 2; $local->value('SELECT 1 FROM users WHERE username = ?', [$username]); $n++) {
                $username = $account['username'] . $n;
            }
            $id = $local->insert('users', [
                'username'      => $username,
                'email'         => $account['email'],
                'password_hash' => $account['password_hash'],
                'display_name'  => $account['display_name'],
                'status'        => $active ? 'active' : 'pending',
                'approved_at'   => $active ? gmdate('Y-m-d H:i:s') : null,
            ]);
            $user = $local->one('SELECT * FROM users WHERE id = ?', [$id]);
            if (!$active && class_exists(Push::class) && method_exists(Push::class, 'newRegistration')) {
                try {
                    Push::newRegistration($username, (string) $account['email'], null);
                } catch (\Throwable) {
                    // A notification is a nicety; never block the sign-in on it.
                }
            }
        } elseif ($user['password_hash'] !== $account['password_hash']) {
            $local->update('users', ['password_hash' => $account['password_hash']], 'id = :id', ['id' => $user['id']]);
            $user['password_hash'] = $account['password_hash'];
        }
        self::db()->run(
            'INSERT INTO account_links (account_id, app, user_id, active) VALUES (?, ?, ?, ?)
             ON CONFLICT (app, user_id) DO UPDATE SET active = excluded.active',
            [(int) $account['id'], $app, (int) $user['id'], $user['status'] === 'active' ? 1 : 0]
        );
        return $user;
    }

    /** A shared account for a user who only exists in this app so far. */
    private static function createAccountFor(array $user): array
    {
        $db = self::db();
        $existing = $db->one('SELECT * FROM accounts WHERE email = ?', [$user['email']]);
        if ($existing === null) {
            $username = (string) $user['username'];
            for ($n = 2; $db->value('SELECT 1 FROM accounts WHERE username = ?', [$username]); $n++) {
                $username = $user['username'] . $n;
            }
            $id = $db->insert('accounts', [
                'username'      => $username,
                'email'         => mb_strtolower((string) $user['email']),
                'password_hash' => $user['password_hash'],
                'display_name'  => $user['display_name'],
            ]);
            $existing = self::account($id);
        }
        $db->run(
            'INSERT INTO account_links (account_id, app, user_id, active) VALUES (?, ?, ?, ?)
             ON CONFLICT (app, user_id) DO UPDATE SET account_id = excluded.account_id, active = excluded.active',
            [(int) $existing['id'], self::appName(), (int) $user['id'], $user['status'] === 'active' ? 1 : 0]
        );
        return $existing;
    }

    private static function storePassword(int $accountId, string $hash): void
    {
        self::db()->update(
            'accounts',
            ['password_hash' => $hash, 'legacy_hashes' => '[]', 'updated_at' => gmdate('Y-m-d H:i:s')],
            'id = :id',
            ['id' => $accountId]
        );
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token); // the token is 32 random bytes; no key needed, and the apps share none
    }

    private static function setCookie(string $value, int $expires): void
    {
        $domain = (string) (App::config('shared_login')['cookie_domain'] ?? '');
        setcookie(self::COOKIE, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'domain'   => App::isLocal() ? '' : $domain,
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
