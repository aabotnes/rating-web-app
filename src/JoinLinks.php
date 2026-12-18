<?php
declare(strict_types=1);

namespace App;

/**
 * An online game's invite link (/join/{token}). New people ask for an account through it and land in
 * the game when an admin approves them; people who already have an account join right away.
 */
final class JoinLinks
{
    private const SESSION_KEY = 'join_token';

    /** The link with its game and the person who made it, or null when it no longer works. */
    public static function find(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{20,64}$/', $token)) {
            return null;
        }
        return App::db()->one(
            "SELECT l.*, g.name AS game_name, u.display_name AS inviter_name
             FROM join_links l JOIN games g ON g.id = l.game_id JOIN users u ON u.id = l.created_by
             WHERE l.token = ? AND u.status = 'active'",
            [$token]
        );
    }

    /** Remember the link while a guest signs up or signs in. */
    public static function remember(string $token): void
    {
        Session::set(self::SESSION_KEY, $token);
    }

    /** The link a guest arrived with, if it still works. */
    public static function pending(): ?array
    {
        $token = Session::get(self::SESSION_KEY);
        return is_string($token) ? self::find($token) : null;
    }

    public static function forget(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    /** A new (pending) account asked to join through a link. */
    public static function request(int $userId, array $link): void
    {
        App::db()->run(
            'INSERT OR IGNORE INTO join_requests (user_id, game_id, invited_by) VALUES (?, ?, ?)',
            [$userId, $link['game_id'], $link['created_by']]
        );
    }

    /** @return array<int, list<array>> user id => the games they asked to join */
    public static function requestsByUser(): array
    {
        $out = [];
        foreach (App::db()->all(
            "SELECT r.*, g.name AS game_name, u.display_name AS inviter_name
             FROM join_requests r JOIN games g ON g.id = r.game_id
             LEFT JOIN users u ON u.id = r.invited_by
             ORDER BY r.created_at"
        ) as $row) {
            $out[(int) $row['user_id']][] = $row;
        }
        return $out;
    }

    /** On approval: put the account in the games it asked to join. Returns how many. */
    public static function approve(array $user): int
    {
        $n = 0;
        foreach (App::db()->all('SELECT * FROM join_requests WHERE user_id = ?', [$user['id']]) as $r) {
            if (Games::participantFor((int) $r['game_id'], (int) $user['id']) === null) {
                Games::addUser((int) $r['game_id'], $user);
                $n++;
            }
        }
        App::db()->run('DELETE FROM join_requests WHERE user_id = ?', [$user['id']]);
        return $n;
    }
}
