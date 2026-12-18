<?php
declare(strict_types=1);

namespace App;

/**
 * Web Push without outside services or libraries: the browser's own push service (Apple, Google,
 * Mozilla) delivers the message, signed with this server's VAPID key (RFC 8292) and encrypted for
 * the device (RFC 8291, aes128gcm). Works on iPhone (iOS 16.4+, app added to the Home Screen),
 * Android and computers. Needs only the openssl extension.
 */
final class Push
{
    /** DER prefix of a P-256 public key (SubjectPublicKeyInfo); the 65-byte point follows. */
    private const P256_SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function supported(): bool
    {
        return extension_loaded('openssl') && function_exists('openssl_pkey_derive');
    }

    /** The server's public key, base64url, for pushManager.subscribe(). */
    public static function publicKey(): string
    {
        return self::b64(self::point(self::vapidKey()));
    }

    /** Store (or move to this user) the subscription a browser handed us. */
    public static function subscribe(int $userId, string $endpoint, string $p256dh, string $auth, string $device): bool
    {
        if (!self::validEndpoint($endpoint) || strlen(self::unb64($p256dh)) !== 65 || strlen(self::unb64($auth)) !== 16) {
            return false;
        }
        App::db()->run(
            'INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth, device) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(endpoint) DO UPDATE SET user_id = excluded.user_id, p256dh = excluded.p256dh,
                 auth = excluded.auth, device = excluded.device, last_error = NULL',
            [$userId, $endpoint, $p256dh, $auth, mb_substr($device, 0, 60)]
        );
        return true;
    }

    public static function unsubscribe(int $userId, string $endpoint): void
    {
        App::db()->run('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?', [$userId, $endpoint]);
    }

    public static function devices(int $userId): array
    {
        return App::db()->all('SELECT * FROM push_subscriptions WHERE user_id = ? ORDER BY created_at', [$userId]);
    }

    /**
     * Tell every admin that someone asked for an account. Sent after the page has gone back to
     * the browser, so the person registering never waits for the push services.
     */
    public static function newRegistration(string $username, string $email, ?string $vault = null): void
    {
        if (!self::supported()) {
            return;
        }
        register_shutdown_function(static function () use ($username, $email, $vault): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            try {
                $admins = App::db()->all(
                    "SELECT DISTINCT u.* FROM users u JOIN push_subscriptions s ON s.user_id = u.id WHERE u.status = 'active'"
                );
                foreach ($admins as $admin) {
                    if (!App::isAdminUser($admin)) {
                        continue;
                    }
                    $message = I18n::in((string) $admin['language'], static fn (): array => [
                        'title' => t('push.registration_title'),
                        'body'  => $vault === null
                            ? t('push.registration_body', ['username' => $username, 'email' => $email])
                            : t('push.registration_body_vault', ['username' => $username, 'email' => $email, 'vault' => $vault]),
                    ]);
                    self::toUser((int) $admin['id'], $message + [
                        'url' => absolute_url('/admin', ['tab' => 'pending']),
                        'tag' => 'registration',
                    ]);
                }
            } catch (\Throwable $e) {
                error_log('Push: ' . $e->getMessage());
            }
        });
    }

    /**
     * Send one message to all of a user's devices. Devices the push service no longer knows are
     * removed. Returns [sent, failed].
     *
     * @param array{title: string, body: string, url?: string, tag?: string} $message
     */
    public static function toUser(int $userId, array $message): array
    {
        $db = App::db();
        $sent = $failed = 0;
        foreach (self::devices($userId) as $sub) {
            [$status, $error] = self::send($sub, json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if ($status >= 200 && $status < 300) {
                $sent++;
                $db->run("UPDATE push_subscriptions SET last_sent_at = datetime('now'), last_error = NULL WHERE id = ?", [$sub['id']]);
            } elseif ($status === 404 || $status === 410) {
                $db->run('DELETE FROM push_subscriptions WHERE id = ?', [$sub['id']]); // unsubscribed or expired
            } else {
                $failed++;
                $db->run('UPDATE push_subscriptions SET last_error = ? WHERE id = ?', [mb_substr($error, 0, 200), $sub['id']]);
                error_log('Push to ' . parse_url((string) $sub['endpoint'], PHP_URL_HOST) . " failed: $error");
            }
        }
        return [$sent, $failed];
    }

    /** @return array{0: int, 1: string} HTTP status (0 = no answer) and an error text */
    private static function send(array $sub, string $payload): array
    {
        $body = self::encrypt($payload, self::unb64((string) $sub['p256dh']), self::unb64((string) $sub['auth']));
        $endpoint = (string) $sub['endpoint'];
        $headers = [
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'Content-Length: ' . strlen($body),
            'TTL: 86400',
            'Urgency: high',
            'Authorization: vapid t=' . self::jwt($endpoint) . ', k=' . self::publicKey(),
        ];
        return self::post($endpoint, $headers, $body);
    }

    /** RFC 8291: one aes128gcm record for the device's key and auth secret. */
    private static function encrypt(string $payload, string $uaPublic, string $authSecret): string
    {
        $local = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $asPublic = self::point($local);
        $peer = openssl_pkey_get_public(self::pem($uaPublic));
        $shared = $peer === false ? false : openssl_pkey_derive($peer, $local, 32);
        if ($shared === false) {
            throw new \RuntimeException('Push: could not agree on a key with the device');
        }
        $ikm = self::hkdf($authSecret, $shared, "WebPush: info\0" . $uaPublic . $asPublic, 32);
        $salt = random_bytes(16);
        $cek = self::hkdf($salt, $ikm, "Content-Encoding: aes128gcm\0", 16);
        $nonce = self::hkdf($salt, $ikm, "Content-Encoding: nonce\0", 12);
        $tag = '';
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
    }

    private static function hkdf(string $salt, string $ikm, string $info, int $length): string
    {
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        return substr(hash_hmac('sha256', $info . "\x01", $prk, true), 0, $length);
    }

    /** VAPID: a short-lived token signed with the server key, so push services know who sends. */
    private static function jwt(string $endpoint): string
    {
        $p = parse_url($endpoint);
        $claims = [
            'aud' => $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''),
            'exp' => time() + 12 * 3600,
            'sub' => 'mailto:' . App::config('admin_email', 'admin@example.com'),
        ];
        $unsigned = self::b64('{"typ":"JWT","alg":"ES256"}') . '.' . self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES));
        openssl_sign($unsigned, $der, self::vapidKey(), OPENSSL_ALGO_SHA256);
        return $unsigned . '.' . self::b64(self::derToRaw($der));
    }

    /** ECDSA signatures come as DER; JWT wants r and s as 32 bytes each. */
    private static function derToRaw(string $der): string
    {
        $pos = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7f : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $int = ltrim(substr($der, $pos + 2, $len), "\0");
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $len;
        }
        return $out;
    }

    /** The server's VAPID key pair, made on first use and kept in data/ (like app.key). */
    private static function vapidKey(): \OpenSSLAsymmetricKey
    {
        static $key = null;
        if ($key !== null) {
            return $key;
        }
        $file = App::dataDir() . '/vapid.pem';
        if (!is_file($file)) {
            $new = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
            if ($new === false || !openssl_pkey_export($new, $pem)) {
                throw new \RuntimeException('Push: could not create the server key (openssl)');
            }
            file_put_contents($file, $pem, LOCK_EX);
            @chmod($file, 0600);
        }
        $key = openssl_pkey_get_private((string) file_get_contents($file));
        if ($key === false) {
            throw new \RuntimeException('Push: could not read data/vapid.pem');
        }
        return $key;
    }

    /** A P-256 public key as the 65-byte uncompressed point (0x04 || x || y). */
    private static function point(\OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];
        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    private static function pem(string $point): string
    {
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode(hex2bin(self::P256_SPKI) . $point), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    /** Only https addresses on public push services, so a forged subscription can't make us call elsewhere. */
    private static function validEndpoint(string $endpoint): bool
    {
        $p = parse_url($endpoint);
        if (($p['scheme'] ?? '') !== 'https' || !isset($p['host']) || strlen($endpoint) > 1000) {
            return false;
        }
        $host = strtolower($p['host']);
        foreach (['push.apple.com', 'googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.microsoft.com'] as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }
        return false;
    }

    /** @return array{0: int, 1: string} */
    private static function post(string $url, array $headers, string $body): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 10,
            ]);
            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = $response === false ? curl_error($ch) : trim(mb_substr((string) $response, 0, 200));
            curl_close($ch);
            return [$status, $status >= 200 && $status < 300 ? '' : "HTTP $status $error"];
        }
        $context = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => implode("\r\n", $headers),
            'content'       => $body,
            'timeout'       => 10,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        $status = preg_match('#^HTTP/\S+\s+(\d{3})#', $http_response_header[0] ?? '', $m) ? (int) $m[1] : 0;
        return [$status, $status >= 200 && $status < 300 ? '' : "HTTP $status " . trim(mb_substr((string) $response, 0, 200))];
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }
}
