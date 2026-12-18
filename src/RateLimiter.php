<?php
declare(strict_types=1);

namespace App;

final class RateLimiter
{
    /** kind => [max failures per identifier, max attempts per IP, window in minutes] */
    private const RULES = [
        'login'    => [5, 20, 15],
        'register' => [3, 10, 60],
        'forgot'   => [3, 5, 60],
    ];

    public static function tooMany(string $kind, ?string $identifier = null): bool
    {
        [$perId, $perIp, $minutes] = self::RULES[$kind];
        $since = gmdate('Y-m-d H:i:s', time() - $minutes * 60);
        $db = App::db();

        $byIp = (int) $db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE kind = ? AND ip = ? AND success = 0 AND attempted_at > ?',
            [$kind, Request::ip(), $since]
        );
        if ($byIp >= $perIp) {
            return true;
        }
        if ($identifier !== null && $identifier !== '') {
            $byId = (int) $db->value(
                'SELECT COUNT(*) FROM login_attempts WHERE kind = ? AND identifier = ? AND success = 0 AND attempted_at > ?',
                [$kind, mb_strtolower($identifier), $since]
            );
            return $byId >= $perId;
        }
        return false;
    }

    /** Record an attempt. For register/forgot every attempt counts, so pass success=false. */
    public static function hit(string $kind, ?string $identifier, bool $success): void
    {
        $db = App::db();
        $db->insert('login_attempts', [
            'kind'       => $kind,
            'ip'         => Request::ip(),
            'identifier' => $identifier !== null ? mb_strtolower($identifier) : null,
            'success'    => $success ? 1 : 0,
        ]);
        if (random_int(1, 50) === 1) {
            $db->run("DELETE FROM login_attempts WHERE attempted_at < datetime('now', '-2 days')");
        }
    }
}
