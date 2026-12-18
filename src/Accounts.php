<?php
declare(strict_types=1);

namespace App;

/** Deleting an account: the member asked to be forgotten. */
final class Accounts
{
    /**
     * Remove a user and everything stored about them: the games they own, the account, sign-in
     * tokens, sign-in attempts and their profile picture. Their scores in other people's games
     * stay under the name they played with.
     */
    public static function delete(int $userId): void
    {
        $db = App::db();
        $user = $db->one('SELECT * FROM users WHERE id = ?', [$userId]);
        if ($user === null) {
            return;
        }
        $owned = array_map('intval', array_column($db->all('SELECT id FROM games WHERE owner_id = ?', [$userId]), 'id'));
        $db->transaction(function (Db $db) use ($user, $userId) {
            // Games they own go with them; in other games they stay on the scoreboard by name only.
            $db->run('DELETE FROM games WHERE owner_id = ?', [$userId]);
            $db->run('UPDATE participants SET user_id = NULL WHERE user_id = ?', [$userId]);
            $db->run('UPDATE users SET approved_by = NULL WHERE approved_by = ?', [$userId]);
            $db->run('UPDATE users SET rejected_by = NULL WHERE rejected_by = ?', [$userId]);
            $db->run('UPDATE password_resets SET created_by = NULL WHERE created_by = ?', [$userId]);
            $db->run(
                'DELETE FROM login_attempts WHERE identifier IN (?, ?)',
                [mb_strtolower((string) $user['username']), mb_strtolower((string) $user['email'])]
            );
            Avatars::remove($userId);
            $db->run('DELETE FROM users WHERE id = ?', [$userId]);
        });
        foreach ($owned as $gameId) {
            ItemPictures::removeGame($gameId);
        }
    }
}
