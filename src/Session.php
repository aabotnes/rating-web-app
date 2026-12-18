<?php
declare(strict_types=1);

namespace App;

final class Session
{
    private static array $flashNow = [];

    /**
     * @param bool $readOnly for pictures and files: read the login without locking the session,
     *                       so a page full of thumbnails loads them all at once instead of one by one
     */
    public static function start(bool $readOnly = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_save_path(App::dataDir() . '/sessions');
        session_name('rating_sid');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) (60 * 60 * 8));
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => App::basePath() . '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if ($readOnly) {
            session_cache_limiter(''); // the picture sets its own caching headers
            session_start(['read_and_close' => true]);
            if (is_int($_SESSION['user_id'] ?? null)) {
                return;
            }
            // Not signed in through the session (only a "remember me" cookie): start it properly.
        }
        session_start();

        // Move last request's flash messages into this request.
        self::$flashNow = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$flashNow[$key] ?? $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Value available on the next request only. */
    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash'][$key] = $value;
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
                'httponly' => true, 'samesite' => 'Lax',
            ]);
            session_destroy();
        }
    }
}
