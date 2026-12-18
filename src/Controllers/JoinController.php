<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Games;
use App\JoinLinks;
use App\Session;
use App\View;

/** /join/{token}: an online game's invite link. */
final class JoinController extends Controller
{
    public function show(string $token): void
    {
        $link = JoinLinks::find($token);
        if ($link === null) {
            JoinLinks::forget();
            http_response_code(404);
            View::error(404, t('join.gone'));
            exit;
        }
        $user = Auth::user();
        if ($user === null) {
            // Ask for an account (or sign in); the link goes along in the session.
            JoinLinks::remember($token);
            redirect('/register');
        }
        JoinLinks::forget();
        $gameId = (int) $link['game_id'];
        if (Games::participantFor($gameId, (int) $user['id']) === null) {
            Games::addUser($gameId, $user);
            Session::flash('success', t('join.joined', ['name' => $link['game_name']]));
        }
        redirect('/g/' . $gameId);
    }
}
