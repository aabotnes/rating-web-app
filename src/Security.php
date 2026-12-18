<?php
declare(strict_types=1);

namespace App;

final class Security
{
    private static ?string $nonce = null;

    public static function nonce(): string
    {
        return self::$nonce ??= base64_encode(random_bytes(16));
    }

    /** Redirect to HTTPS when required (never on localhost). */
    public static function enforceHttps(): void
    {
        if (!App::config('force_https', true) || App::isLocal() || Request::isHttps() || PHP_SAPI === 'cli') {
            return;
        }
        $host = $_SERVER['HTTP_HOST'] ?? '';
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }

    /**
     * Send visits to an old address (e.g. abotnas.myds.me/vault) to base_url
     * (e.g. https://vault.abotnas.myds.me), keeping the rest of the path, so old bookmarks,
     * invite links and installed apps still land on the right page.
     */
    public static function redirectOldAddress(): void
    {
        $baseUrl = (string) App::config('base_url', '');
        if ($baseUrl === '' || App::isLocal() || PHP_SAPI === 'cli' || !in_array(Request::method(), ['GET', 'HEAD'], true)) {
            return;
        }
        $p = parse_url($baseUrl);
        $host = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
        $newPath = rtrim((string) ($p['path'] ?? ''), '/');
        $oldPath = App::basePath();
        // Only from a folder (the old /vault alias) to an address at the root, so the root
        // address itself never redirects, even while config.php still names the old one.
        if (empty($p['host']) || $host === '' || strcasecmp($p['host'], $host) === 0 || $oldPath === '' || $newPath !== '') {
            return;
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $rest = preg_match('#^' . preg_quote($oldPath, '#') . '(?=[/?]|$)#', $uri) ? substr($uri, strlen($oldPath)) : $uri;
        header('Location: ' . rtrim($baseUrl, '/') . '/' . ltrim($rest, '/'), true, 301);
        exit;
    }

    public static function sendHeaders(): void
    {
        $nonce = self::nonce();
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce'; "
            . "style-src 'self' 'nonce-$nonce'; img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self'; connect-src 'self'; "
            . "form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(self), geolocation=()'); // microphone: voice memos and dictation
        header('Cross-Origin-Opener-Policy: same-origin');
        if (Request::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    public static function hashToken(string $token): string
    {
        return hash_hmac('sha256', $token, App::key());
    }

    /** Encrypt a secret (like a private calendar link) with the app key. */
    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, App::key()));
    }

    public static function decrypt(string $stored): ?string
    {
        $raw = base64_decode($stored, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            App::key()
        );
        return $plain === false ? null : $plain;
    }

    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
