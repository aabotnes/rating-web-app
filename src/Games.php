<?php
declare(strict_types=1);

namespace App;

/** Rating games: setup, play and who may do what. */
final class Games
{
    public const NAME_MAX = 80;
    public const ITEM_MAX = 80;
    public const PERSON_MAX = 40;
    public const MAX_ITEMS = 100;
    public const MAX_PEOPLE = 40;
    public const MAX_CRITERIA = 8;

    /**
     * Ready-made games. Text (name, noun, criteria) comes from the language files, so a game made in
     * Norwegian is set up in Norwegian.
     */
    public static function templates(): array
    {
        return [
            'julebrus' => ['icon' => '🥤', 'mode' => 'physical', 'scale' => '1-10', 'criteria' => [['taste', 1]],
                           'item_order' => 'random', 'turn_order' => 'free', 'reveal' => 'end', 'blind' => 1],
            'juleol'   => ['icon' => '🍺', 'mode' => 'physical', 'scale' => '1-10', 'criteria' => [['taste', 2], ['smell', 1], ['look', 1]],
                           'item_order' => 'fixed', 'turn_order' => 'free', 'reveal' => 'each', 'blind' => 0],
            'wine'     => ['icon' => '🍷', 'mode' => 'physical', 'scale' => '1-100', 'criteria' => [['overall', 1]],
                           'item_order' => 'random', 'turn_order' => 'free', 'reveal' => 'end', 'blind' => 1],
            'bakeoff'  => ['icon' => '🍰', 'mode' => 'physical', 'scale' => '1-6', 'criteria' => [['taste', 2], ['look', 1], ['creativity', 1]],
                           'item_order' => 'fixed', 'turn_order' => 'fixed', 'reveal' => 'end', 'blind' => 0],
            'tierlist' => ['icon' => '🏅', 'mode' => 'online', 'scale' => 'tier', 'criteria' => [['overall', 1]],
                           'item_order' => 'free', 'turn_order' => 'free', 'reveal' => 'each', 'blind' => 0],
            'movies'   => ['icon' => '🎬', 'mode' => 'online', 'scale' => '1-5', 'criteria' => [['overall', 1]],
                           'item_order' => 'fixed', 'turn_order' => 'free', 'reveal' => 'end', 'blind' => 0],
            'blank'    => ['icon' => '✨', 'mode' => 'physical', 'scale' => '1-10', 'criteria' => [['overall', 1]],
                           'item_order' => 'fixed', 'turn_order' => 'free', 'reveal' => 'end', 'blind' => 0],
        ];
    }

    public static function create(array $user, string $template): int
    {
        $templates = self::templates();
        $tpl = $templates[$template] ?? $templates['blank'];
        $template = isset($templates[$template]) ? $template : 'blank';
        $date = I18n::formatDate(new \DateTimeImmutable('now'));
        return App::db()->transaction(function (Db $db) use ($user, $tpl, $template, $date) {
            $id = $db->insert('games', [
                'owner_id'   => $user['id'],
                'name'       => t('tpl.' . $template . '.name') . ' ' . $date,
                'template'   => $template,
                'mode'       => $tpl['mode'],
                'item_noun'  => t('tpl.' . $template . '.noun'),
                'scale'      => Scale::encode(Scale::presets()[$tpl['scale']]),
                'item_order' => $tpl['item_order'],
                'turn_order' => $tpl['turn_order'],
                'reveal'     => $tpl['reveal'],
                'blind'      => $tpl['blind'],
            ]);
            foreach ($tpl['criteria'] as $i => [$key, $weight]) {
                $db->insert('criteria', ['game_id' => $id, 'name' => t('crit.' . $key), 'weight' => $weight, 'sort' => $i]);
            }
            // Online, the host plays too, under their own account.
            if ($tpl['mode'] === 'online') {
                self::addUser($id, $user);
            }
            return $id;
        });
    }

    public static function find(int $id): ?array
    {
        $g = App::db()->one('SELECT * FROM games WHERE id = ?', [$id]);
        if ($g !== null) {
            $g['scale_def'] = Scale::decode((string) $g['scale']);
        }
        return $g;
    }

    /** Games I own or play in, newest first. */
    public static function forUser(int $userId): array
    {
        return App::db()->all(
            "SELECT g.*, u.display_name AS owner_name,
                    (SELECT COUNT(*) FROM items i WHERE i.game_id = g.id) AS item_count,
                    (SELECT COUNT(*) FROM participants p WHERE p.game_id = g.id) AS people_count
             FROM games g JOIN users u ON u.id = g.owner_id
             WHERE g.owner_id = :u OR EXISTS (SELECT 1 FROM participants p WHERE p.game_id = g.id AND p.user_id = :u)
             ORDER BY CASE g.status WHEN 'playing' THEN 0 WHEN 'setup' THEN 1 ELSE 2 END, g.updated_at DESC",
            ['u' => $userId]
        );
    }

    public static function isOwner(array $game, array $user): bool
    {
        return (int) $game['owner_id'] === (int) $user['id'];
    }

    /** The participant row for an account in this game, or null. */
    public static function participantFor(int $gameId, int $userId): ?array
    {
        return App::db()->one('SELECT * FROM participants WHERE game_id = ? AND user_id = ?', [$gameId, $userId]);
    }

    public static function canView(array $game, array $user): bool
    {
        return self::isOwner($game, $user) || self::participantFor((int) $game['id'], (int) $user['id']) !== null;
    }

    public static function touch(int $gameId): void
    {
        App::db()->run("UPDATE games SET updated_at = datetime('now') WHERE id = ?", [$gameId]);
    }

    /** A number that changes whenever anything in the game changes (online screens reload on it). */
    public static function version(int $gameId): string
    {
        $db = App::db();
        return md5(implode('|', [
            $db->value('SELECT updated_at || current_item_id || show_item_result || status FROM games WHERE id = ?', [$gameId]),
            $db->value('SELECT COUNT(*) || MAX(r.updated_at) FROM ratings r JOIN items i ON i.id = r.item_id WHERE i.game_id = ?', [$gameId]),
            $db->value('SELECT COUNT(*) FROM passes s JOIN items i ON i.id = s.item_id WHERE i.game_id = ?', [$gameId]),
            $db->value('SELECT COUNT(*) || MAX(id) FROM participants WHERE game_id = ?', [$gameId]),
            $db->value('SELECT COUNT(*) || MAX(id) FROM items WHERE game_id = ?', [$gameId]),
        ]));
    }

    // --- Lists -----------------------------------------------------------------

    public static function criteria(int $gameId): array
    {
        return App::db()->all('SELECT * FROM criteria WHERE game_id = ? ORDER BY sort, id', [$gameId]);
    }

    public static function items(int $gameId, bool $playOrder = false): array
    {
        return App::db()->all(
            'SELECT * FROM items WHERE game_id = ? ORDER BY ' . ($playOrder ? 'COALESCE(play_pos, 100000 + sort), id' : 'sort, id'),
            [$gameId]
        );
    }

    public static function participants(int $gameId): array
    {
        return App::db()->all(
            'SELECT p.*, u.avatar AS user_avatar FROM participants p LEFT JOIN users u ON u.id = p.user_id
             WHERE p.game_id = ? ORDER BY p.sort, p.id',
            [$gameId]
        );
    }

    public static function item(array $game, int $itemId): ?array
    {
        return App::db()->one('SELECT * FROM items WHERE id = ? AND game_id = ?', [$itemId, $game['id']]);
    }

    public static function participant(array $game, int $pid): ?array
    {
        return App::db()->one('SELECT * FROM participants WHERE id = ? AND game_id = ?', [$pid, $game['id']]);
    }

    /** "C" in a blind game while playing, otherwise the name (with the code in front once revealed). */
    public static function itemTitle(array $game, array $item, bool $reveal = false): string
    {
        if ((int) $game['blind'] === 1 && $item['code'] !== null && $item['code'] !== '') {
            return $reveal ? $item['code'] . ' · ' . $item['name'] : (string) $item['code'];
        }
        return (string) $item['name'];
    }

    public static function noun(array $game): string
    {
        $n = trim((string) ($game['item_noun'] ?? ''));
        return $n !== '' ? $n : t('game.item');
    }

    // --- Setup ---------------------------------------------------------------

    public static function addItem(array $game, string $name, string $details = ''): int
    {
        $db = App::db();
        $sort = (int) $db->value('SELECT COALESCE(MAX(sort), -1) + 1 FROM items WHERE game_id = ?', [$game['id']]);
        $row = ['game_id' => $game['id'], 'name' => $name, 'details' => $details !== '' ? $details : null, 'sort' => $sort];
        // Added during play: goes last, with the next free code.
        if ($game['status'] !== 'setup') {
            $row['play_pos'] = (int) $db->value('SELECT COALESCE(MAX(play_pos), -1) + 1 FROM items WHERE game_id = ?', [$game['id']]);
            if ((int) $game['blind'] === 1) {
                $row['code'] = self::code((int) $db->value('SELECT COUNT(*) FROM items WHERE game_id = ? AND code IS NOT NULL', [$game['id']]));
            }
        }
        $id = $db->insert('items', $row);
        self::touch((int) $game['id']);
        return $id;
    }

    public static function addParticipant(array $game, string $name, ?int $userId = null, ?string $color = null): int
    {
        $db = App::db();
        $sort = (int) $db->value('SELECT COALESCE(MAX(sort), -1) + 1 FROM participants WHERE game_id = ?', [$game['id']]);
        $used = array_column($db->all('SELECT color FROM participants WHERE game_id = ?', [$game['id']]), 'color');
        if ($color === null || !Palette::isValid($color) || in_array($color, $used, true)) {
            $free = array_values(array_diff(array_keys(Palette::COLORS), $used));
            $color = $free[0] ?? array_keys(Palette::COLORS)[$sort % count(Palette::COLORS)];
        }
        $id = $db->insert('participants', ['game_id' => $game['id'], 'user_id' => $userId, 'name' => $name, 'color' => $color, 'sort' => $sort]);
        self::touch((int) $game['id']);
        return $id;
    }

    /** Put an account in a game (online), once. */
    public static function addUser(int $gameId, array $user): void
    {
        if (self::participantFor($gameId, (int) $user['id']) !== null) {
            return;
        }
        $game = App::db()->one('SELECT * FROM games WHERE id = ?', [$gameId]);
        self::addParticipant($game, mb_substr((string) $user['display_name'], 0, self::PERSON_MAX), (int) $user['id'], (string) $user['preferred_color']);
    }

    /** Move a row one step up or down in its list. */
    public static function move(string $table, array $game, int $id, int $dir): void
    {
        if (!in_array($table, ['items', 'participants', 'criteria'], true)) {
            return;
        }
        $db = App::db();
        $rows = $db->all("SELECT id FROM $table WHERE game_id = ? ORDER BY sort, id", [$game['id']]);
        $ids = array_map('intval', array_column($rows, 'id'));
        $i = array_search($id, $ids, true);
        $j = $i === false ? false : $i + $dir;
        if ($i === false || $j < 0 || $j >= count($ids)) {
            return;
        }
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        $db->transaction(function (Db $db) use ($table, $ids) {
            foreach ($ids as $pos => $rowId) {
                $db->run("UPDATE $table SET sort = ? WHERE id = ?", [$pos, $rowId]);
            }
        });
        self::touch((int) $game['id']);
    }

    /** A, B, … Z, then 27, 28 … */
    public static function code(int $index): string
    {
        return $index < 26 ? chr(65 + $index) : (string) ($index + 1);
    }

    // --- Play ----------------------------------------------------------------

    public static function start(array $game): void
    {
        App::db()->transaction(function (Db $db) use ($game) {
            $items = self::items((int) $game['id']);
            if ($game['item_order'] === 'random') {
                shuffle($items);
            }
            foreach ($items as $pos => $item) {
                $db->update('items', [
                    'play_pos' => $pos,
                    'code'     => (int) $game['blind'] === 1 ? self::code($pos) : null,
                    'done'     => 0,
                ], 'id = :id', ['id' => $item['id']]);
            }
            $first = $game['item_order'] === 'free' ? null : ($items[0]['id'] ?? null);
            $db->run("UPDATE games SET status = 'playing', current_item_id = ?, show_item_result = 0,
                      started_at = COALESCE(started_at, datetime('now')), finished_at = NULL, updated_at = datetime('now') WHERE id = ?",
                [$first, $game['id']]);
        });
    }

    /** Back to setup without losing scores (codes and order are made again on the next start). */
    public static function backToSetup(array $game): void
    {
        App::db()->run("UPDATE games SET status = 'setup', current_item_id = NULL, show_item_result = 0, updated_at = datetime('now') WHERE id = ?", [$game['id']]);
    }

    public static function current(array $game): ?array
    {
        return $game['current_item_id'] ? self::item($game, (int) $game['current_item_id']) : null;
    }

    /** The current item is finished: show its result, or move on. */
    public static function itemDone(array $game): void
    {
        if ($game['reveal'] === 'each' && (int) $game['show_item_result'] === 0 && $game['current_item_id']) {
            App::db()->run("UPDATE games SET show_item_result = 1, updated_at = datetime('now') WHERE id = ?", [$game['id']]);
            return;
        }
        self::next($game);
    }

    /** Mark the current item done and go to the next one (or to the finale). */
    public static function next(array $game): void
    {
        $db = App::db();
        $db->transaction(function (Db $db) use ($game) {
            if ($game['current_item_id']) {
                $db->run('UPDATE items SET done = 1 WHERE id = ? AND game_id = ?', [$game['current_item_id'], $game['id']]);
            }
            $next = $game['item_order'] === 'free' ? null : $db->value(
                'SELECT id FROM items WHERE game_id = ? AND done = 0 ORDER BY COALESCE(play_pos, 100000 + sort), id LIMIT 1',
                [$game['id']]
            );
            $db->run("UPDATE games SET current_item_id = ?, show_item_result = 0, updated_at = datetime('now') WHERE id = ?", [$next, $game['id']]);
        });
    }

    /** Free order: the host picks the next item (an item that was done can be opened again). */
    public static function pick(array $game, int $itemId): void
    {
        if (self::item($game, $itemId) === null) {
            return;
        }
        App::db()->run("UPDATE games SET current_item_id = ?, show_item_result = 0, updated_at = datetime('now') WHERE id = ?", [$itemId, $game['id']]);
        App::db()->run('UPDATE items SET done = 0 WHERE id = ?', [$itemId]);
    }

    public static function finish(array $game): void
    {
        $db = App::db();
        if ($game['current_item_id']) {
            $db->run('UPDATE items SET done = 1 WHERE id = ?', [$game['current_item_id']]);
        }
        $db->run("UPDATE games SET status = 'finished', current_item_id = NULL, show_item_result = 0,
                  finished_at = datetime('now'), updated_at = datetime('now') WHERE id = ?", [$game['id']]);
    }

    public static function reopen(array $game): void
    {
        App::db()->run("UPDATE games SET status = 'playing', finished_at = NULL, updated_at = datetime('now') WHERE id = ?", [$game['id']]);
    }

    /** Participants this person may rate for: themselves, and the host also every guest without an account. */
    public static function ratableBy(array $game, array $user, array $participants): array
    {
        $owner = self::isOwner($game, $user);
        return array_values(array_filter($participants, static fn (array $p): bool =>
            (int) ($p['user_id'] ?? 0) === (int) $user['id'] || ($owner && $p['user_id'] === null)));
    }

    /** participant id => true for everyone who rated (all criteria) or passed this item. */
    public static function doneFor(array $game, int $itemId): array
    {
        $db = App::db();
        $nCrit = (int) $db->value('SELECT COUNT(*) FROM criteria WHERE game_id = ?', [$game['id']]);
        $done = [];
        foreach ($db->all('SELECT participant_id, COUNT(*) AS n FROM ratings WHERE item_id = ? GROUP BY participant_id', [$itemId]) as $r) {
            if ((int) $r['n'] >= $nCrit) {
                $done[(int) $r['participant_id']] = true;
            }
        }
        foreach ($db->all('SELECT participant_id FROM passes WHERE item_id = ?', [$itemId]) as $r) {
            $done[(int) $r['participant_id']] = 'pass';
        }
        return $done;
    }

    /** Participants in turn order for an item: as listed, or shuffled the same way every time for this item. */
    public static function turnOrder(array $game, array $participants, int $itemId): array
    {
        if ($game['turn_order'] === 'random') {
            usort($participants, static fn ($a, $b) =>
                strcmp(md5($game['id'] . '-' . $itemId . '-' . $a['id']), md5($game['id'] . '-' . $itemId . '-' . $b['id'])));
        }
        return $participants;
    }

    /** criterion id => value, for one person and item. */
    public static function ratingsOf(int $itemId, int $pid): array
    {
        $out = [];
        foreach (App::db()->all('SELECT criterion_id, value FROM ratings WHERE item_id = ? AND participant_id = ?', [$itemId, $pid]) as $r) {
            $out[(int) $r['criterion_id']] = (float) $r['value'];
        }
        return $out;
    }

    /**
     * Items in play that a person has already scored on one criterion, best first, for the tier board.
     * @return list<array> item rows with an extra 'value'
     */
    public static function placed(array $game, int $pid, int $criterionId): array
    {
        return App::db()->all(
            'SELECT i.*, r.value FROM items i JOIN ratings r ON r.item_id = i.id
             WHERE i.game_id = ? AND i.play_pos IS NOT NULL AND r.participant_id = ? AND r.criterion_id = ?
             ORDER BY r.value DESC, r.updated_at, i.play_pos',
            [$game['id'], $pid, $criterionId]
        );
    }

    /** Save one person's scores for an item (criterion id => value). */
    public static function rate(array $game, int $itemId, int $pid, array $values): void
    {
        App::db()->transaction(function (Db $db) use ($game, $itemId, $pid, $values) {
            foreach ($values as $cid => $v) {
                $db->run(
                    "INSERT INTO ratings (item_id, participant_id, criterion_id, value) VALUES (?, ?, ?, ?)
                     ON CONFLICT (item_id, participant_id, criterion_id) DO UPDATE SET value = excluded.value, updated_at = datetime('now')",
                    [$itemId, $pid, (int) $cid, (float) $v]
                );
            }
            $db->run('DELETE FROM passes WHERE item_id = ? AND participant_id = ?', [$itemId, $pid]);
            $db->run("UPDATE games SET updated_at = datetime('now') WHERE id = ?", [$game['id']]);
        });
    }

    public static function pass(array $game, int $itemId, int $pid): void
    {
        App::db()->transaction(function (Db $db) use ($game, $itemId, $pid) {
            $db->run('DELETE FROM ratings WHERE item_id = ? AND participant_id = ?', [$itemId, $pid]);
            $db->run('INSERT OR IGNORE INTO passes (item_id, participant_id) VALUES (?, ?)', [$itemId, $pid]);
            $db->run("UPDATE games SET updated_at = datetime('now') WHERE id = ?", [$game['id']]);
        });
    }

    // --- Invite link (online) -------------------------------------------------

    public static function link(int $gameId): ?array
    {
        return App::db()->one('SELECT * FROM join_links WHERE game_id = ?', [$gameId]);
    }

    public static function makeLink(int $gameId, int $userId): void
    {
        App::db()->transaction(function (Db $db) use ($gameId, $userId) {
            $db->run('DELETE FROM join_links WHERE game_id = ?', [$gameId]);
            $db->insert('join_links', ['game_id' => $gameId, 'token' => Security::newToken(), 'created_by' => $userId]);
        });
    }
}
