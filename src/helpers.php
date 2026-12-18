<?php
declare(strict_types=1);

use App\Auth;
use App\Csrf;
use App\I18n;
use App\Request;
use App\Security;
use App\Session;

/** Escape for HTML output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Translate a key, replacing {placeholders}. */
function t(string $key, array $params = []): string
{
    return I18n::get($key, $params);
}

/** Build an app URL that works with or without pretty URLs and in a sub-folder. */
function url(string $path = '/', array $query = []): string
{
    $base = App\App::basePath();
    $path = '/' . ltrim($path, '/');
    if (App\App::config('pretty_urls', true)) {
        return $base . $path . ($query ? '?' . http_build_query($query) : '');
    }
    return $base . '/index.php?' . http_build_query(['r' => $path] + $query);
}

/**
 * Full URL for links that leave the browser (emails, invite links, notifications). With base_url set,
 * the whole address comes from it (e.g. https://vault.example.myds.me or https://example.myds.me/vault),
 * whatever address the page happens to be open on.
 */
function absolute_url(string $path, array $query = []): string
{
    $base = App\App::basePath();
    $local = url($path, $query);
    $local = substr($local, strlen($base));                    // path below the app folder, e.g. /join/abc
    if (App\App::isLocal() || !App\App::config('base_url')) {
        $origin = (App\Request::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $origin . $base . $local;
    }
    $p = parse_url((string) App\App::config('base_url'));
    // With HTTPS enforced, links that leave the browser are always https.
    $scheme = App\App::config('force_https', true) ? 'https' : ($p['scheme'] ?? 'https');
    return $scheme . '://' . ($p['host'] ?? ($_SERVER['HTTP_HOST'] ?? 'localhost'))
        . (isset($p['port']) ? ':' . $p['port'] : '')
        . rtrim((string) ($p['path'] ?? ''), '/') . $local;
}

function asset(string $path): string
{
    $file = APP_ROOT . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? substr(md5((string) filemtime($file)), 0, 8) : '0';
    return App\App::basePath() . '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function nonce(): string
{
    return Security::nonce();
}

/** Previous form input after a failed submit. */
function old(string $key, string $default = ''): string
{
    return (string) (Session::get('_old')[$key] ?? $default);
}

function current_user(): ?array
{
    return Auth::user();
}

function is_admin(): bool
{
    return Auth::isAdmin();
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query), true, 303);
    exit;
}

function back_with(array $errors, array $input = []): never
{
    Session::flash('errors', $errors);
    unset($input['password'], $input['password_new'], $input['password_current'], $input['_csrf']);
    Session::flash('_old', $input);
    $path = Request::path();
    header('Location: ' . url($path, $_GET ? array_diff_key($_GET, ['r' => 1]) : []), true, 303);
    exit;
}

/** Escape text, keep line breaks, and turn http(s) links into clickable links. */
function linkify(string $text): string
{
    $html = nl2br(e($text), false);
    return (string) preg_replace_callback(
        '~\bhttps?://[^\s<>"\']+~i',
        static function (array $m): string {
            $url = rtrim($m[0], '.,;:!?)');
            $tail = substr($m[0], strlen($url));
            return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer nofollow">' . $url . '</a>' . $tail;
        },
        $html
    );
}

/** Format a UTC datetime string from the database in the app timezone. */
function local_datetime(?string $utc): string
{
    if (!$utc) {
        return '';
    }
    $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    $dt = $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
    return I18n::formatDate($dt) . ' ' . $dt->format('H:i');
}

/** A UTC datetime from the database as a date only, in the app timezone. */
function local_date(?string $utc): string
{
    if (!$utc) {
        return '';
    }
    $dt = (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(date_default_timezone_get()));
    return I18n::formatDate($dt);
}

/** "2026" / "Oct 2026" / "10 Oct 2026" from a stored partial date ("2026", "2026-10", "2026-10-10"). */
function partial_date(?string $v): string
{
    if (!$v) {
        return '';
    }
    $parts = explode('-', $v);
    if (count($parts) === 3) {
        return I18n::formatDate(new DateTimeImmutable($v));
    }
    if (count($parts) === 2) {
        $month = I18n::list('months_short')[(int) $parts[1] - 1] ?? $parts[1];
        return $month . ' ' . $parts[0];
    }
    return $v;
}

/** "820 KB", "3.4 MB" (with a decimal comma in Norwegian). */
function file_size(int $bytes): string
{
    if ($bytes < 1024 * 1024) {
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
    $mb = number_format($bytes / 1024 / 1024, 1, I18n::lang() === 'nb' ? ',' : '.', '');
    return $mb . ' MB';
}

/** "15 000 kr" (Norwegian) or "NOK 15,000" (English). Empty for null. */
function money(?int $amount, string $currency = 'NOK'): string
{
    if ($amount === null) {
        return '';
    }
    if (I18n::lang() === 'nb') {
        $n = number_format($amount, 0, ',', "\u{00A0}");
        return $currency === 'NOK' ? $n . "\u{00A0}kr" : $n . "\u{00A0}" . $currency;
    }
    return $currency . "\u{00A0}" . number_format($amount, 0, '.', ',');
}

/** A plain number with thousands separators for the current language. */
function num(int|float $n): string
{
    return I18n::lang() === 'nb' ? number_format((float) $n, 0, ',', "\u{00A0}") : number_format((float) $n, 0, '.', ',');
}

/** A short money amount for chart labels: "1,2 mill.", "850k". */
function money_short(int $amount): string
{
    $nb = I18n::lang() === 'nb';
    if ($amount >= 1_000_000) {
        $v = round($amount / 1_000_000, 1);
        return ($nb ? str_replace('.', ',', (string) $v) . ' mill.' : $v . 'M');
    }
    if ($amount >= 10_000) {
        return round($amount / 1000) . ($nb ? "\u{00A0}k" : 'k');
    }
    return num($amount);
}

/** "and•••••@g•••••.com": enough to recognise an address without giving it away. */
function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $dot = strrpos($domain, '.');
    [$name, $tld] = $dot === false ? [$domain, ''] : [substr($domain, 0, $dot), substr($domain, $dot)];
    return mb_substr($local, 0, min(3, max(1, mb_strlen($local) - 1))) . '•••••@'
        . mb_substr($name, 0, 1) . '•••••' . $tld;
}
