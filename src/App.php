<?php
declare(strict_types=1);

namespace App;

use RuntimeException;

final class App
{
    private static array $config = [];
    private static ?Db $db = null;

    public static function boot(): void
    {
        $file = APP_ROOT . '/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('Missing config.php. Copy config.sample.php to config.php and edit it.');
        }
        self::$config = require $file;

        date_default_timezone_set(self::config('timezone', 'Europe/Oslo'));
        mb_internal_encoding('UTF-8');

        foreach (['', '/sessions', '/uploads', '/logs'] as $sub) {
            $dir = self::dataDir() . $sub;
            if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
                throw new RuntimeException("Cannot create data directory: $dir");
            }
        }

        ini_set('log_errors', '1');
        ini_set('error_log', self::dataDir() . '/logs/php-error.log');
        ini_set('display_errors', self::isLocal() ? '1' : '0');
        error_reporting(E_ALL);
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        return self::$config[$key] ?? $default;
    }

    public static function dataDir(): string
    {
        return rtrim((string) self::config('data_dir', APP_ROOT . '/data'), '/\\');
    }

    public static function db(): Db
    {
        if (self::$db === null) {
            self::$db = new Db(self::dataDir() . '/rating.sqlite');
            (new Migrator(self::$db, APP_ROOT . '/migrations'))->migrate();
        }
        return self::$db;
    }

    /** 32-byte secret used for encryption and signing. Created on first use, kept in data/. */
    public static function key(): string
    {
        $file = self::dataDir() . '/app.key';
        if (!is_file($file)) {
            file_put_contents($file, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), LOCK_EX);
            @chmod($file, 0600);
        }
        return base64_decode(trim((string) file_get_contents($file)));
    }

    /**
     * The URL folder the app lives in, e.g. "/rating" for https://host/rating/, or "" at the
     * root. Taken from config base_path when set; otherwise detected from the running script,
     * so a Web Station alias or sub-folder works without any configuration.
     */
    public static function basePath(): string
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }
        $configured = self::config('base_path');
        if (is_string($configured) && $configured !== '' && $configured !== 'auto') {
            return $base = rtrim('/' . trim($configured, '/'), '/');
        }
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        if (PHP_SAPI === 'cli' || $script === '' || !str_ends_with($script, '.php')) {
            return $base = '';
        }
        $dir = str_replace('\\', '/', dirname($script));
        $dir = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
        // Served through the project folder's .htaccess (the portal points at the project, not at
        // public/): the address has no /public in it, so neither should the links.
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (str_ends_with($dir, '/public') && !str_starts_with($uri . '/', $dir . '/')) {
            $dir = substr($dir, 0, -strlen('/public'));
        }
        return $base = $dir;
    }

    public static function isLocal(): bool
    {
        $host = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
        return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
            || str_ends_with($host, '.localhost') || str_ends_with($host, '.test');
    }

    /** The main admin: admin_email in config.php. Always admin, and the only one who can appoint admins. */
    public static function isAdminEmail(string $email): bool
    {
        return strcasecmp(trim($email), trim((string) self::config('admin_email'))) === 0;
    }

    /** The main admin, or someone the main admin made an admin. */
    public static function isAdminUser(array $user): bool
    {
        return self::isAdminEmail((string) $user['email']) || !empty($user['is_admin']);
    }
}
