<?php
declare(strict_types=1);

namespace App;

/** Admin → System: is this server set up the way the app needs? */
final class SystemCheck
{
    /** @return list<array{label: string, status: string, detail: string}> status: ok | warn | fail */
    public static function run(): array
    {
        $checks = [];
        $add = static function (string $label, string $status, string $detail = '') use (&$checks): void {
            $checks[] = compact('label', 'status', 'detail');
        };

        $add(t('sys.php'), version_compare(PHP_VERSION, '8.2.0', '>=') ? 'ok' : 'fail', PHP_VERSION);

        foreach (['pdo_sqlite', 'mbstring', 'sodium'] as $ext) {
            $add(t('sys.ext', ['ext' => $ext]), extension_loaded($ext) ? 'ok' : 'fail', extension_loaded($ext) ? '' : t('sys.ext_missing'));
        }
        foreach (['gd', 'exif', 'intl'] as $ext) {
            $add(t('sys.ext', ['ext' => $ext]), extension_loaded($ext) ? 'ok' : 'warn',
                extension_loaded($ext) ? '' : t($ext === 'gd' ? 'sys.gd_missing' : 'sys.ext_optional'));
        }
        $upload = min(self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size')));
        $add(t('sys.upload_size'), $upload >= 32 * 1024 * 1024 ? 'ok' : 'warn',
            t('sys.upload_size_detail', ['mb' => (int) round($upload / 1024 / 1024)]));

        $sqlite = (string) App::db()->value('SELECT sqlite_version()');
        $add(t('sys.sqlite'), version_compare($sqlite, '3.24.0', '>=') ? 'ok' : 'fail', $sqlite);
        $data = App::dataDir();
        foreach (['', '/sessions', '/logs', '/uploads'] as $sub) {
            $add(t('sys.writable', ['dir' => 'data' . $sub]), is_writable($data . $sub) ? 'ok' : 'fail', $data . $sub);
        }

        // The data folder must not be reachable from the web, or the database could be downloaded.
        $add(t('sys.data_private'), ...self::dataExposure($data));

        $local = App::isLocal();
        $add(t('sys.https'), Request::isHttps() ? 'ok' : ($local ? 'warn' : 'fail'), Request::isHttps() ? '' : t('sys.https_off'));

        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $baseUrl = (string) App::config('base_url', '');
        $baseHost = (string) parse_url($baseUrl, PHP_URL_HOST);
        $hostOnly = explode(':', $host)[0];
        $hostOk = $baseHost !== '' && strcasecmp($baseHost, $hostOnly) === 0;
        $schemeOk = $local || strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME)) === 'https';
        $add(t('sys.base_url'), $hostOk && $schemeOk ? 'ok' : 'warn',
            t('sys.base_url_detail', ['config' => $baseUrl ?: '—', 'host' => $host])
            . ($schemeOk ? '' : ' ' . t('sys.base_url_https')));

        $setupLeft = is_file(APP_ROOT . '/public/setup.php');
        $add(t('sys.setup_removed'), $setupLeft ? ($local ? 'warn' : 'fail') : 'ok', $setupLeft ? t('sys.setup_left') : '');

        $add(t('sys.mail'), Mailer::enabled() ? 'ok' : 'warn', Mailer::enabled() ? '' : t('sys.mail_off'));
        return $checks;
    }

    /** "12M" -> bytes */
    private static function bytes(string $v): int
    {
        $n = (int) $v;
        return match (strtolower(substr(trim($v), -1))) {
            'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n,
        };
    }

    /** How many checks are red (must be fixed). Shown as a badge on Admin, like pending requests. */
    public static function failures(): int
    {
        return count(array_filter(self::run(), static fn (array $c): bool => $c['status'] === 'fail'));
    }

    /**
     * Is data/ reachable by URL? Two set-ups are fine:
     *  - the web root is public/ (data/ is outside it), or
     *  - the app is served through an alias (e.g. Web Station "/rating" → …/rating/public):
     *    the server's main web root may contain data/, but its URL would start with the
     *    alias, which always goes to public/, so data/ cannot be reached.
     *
     * @return array{0: string, 1: string} status, detail
     */
    private static function dataExposure(string $data): array
    {
        $norm = static fn (string $p): string => rtrim(str_replace('\\', '/', $p), '/');
        $inside = static fn (string $dir, string $root): bool => $root !== '' && str_starts_with($dir . '/', $root . '/');
        // Resolve links first: Synology may report /var/services/web for /volume1/web.
        $real = static fn (string $p): string => $p === '' ? '' : (realpath($p) ?: $p);
        $script = $norm($real((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
        $dataDir = $norm($real($data));
        $appDir = $norm(dirname($script));                                       // folder that serves the app URL
        $docRoot = $norm($real((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')));

        if ($inside($dataDir, $appDir)) {
            return ['fail', t('sys.data_exposed', ['root' => $appDir])];
        }
        if (!$inside($dataDir, $docRoot)) {
            return ['ok', ''];
        }
        // data/ is under the main web root. Safe only if its URL falls under this app's alias.
        $dataUrl = substr($dataDir, strlen($docRoot));                 // e.g. /rating/data
        $base = App::basePath();                                       // e.g. /rating
        $isAlias = $norm($real($docRoot . (string) ($_SERVER['SCRIPT_NAME'] ?? ''))) !== $script;
        if ($isAlias && $base !== '' && str_starts_with($dataUrl . '/', $base . '/')) {
            return ['ok', t('sys.data_alias', ['base' => $base])];
        }
        return ['fail', t('sys.data_exposed', ['root' => $docRoot])];
    }
}
