<?php
declare(strict_types=1);

namespace App\Controllers;

use App\App;
use App\Auth;
use App\I18n;
use App\Prefs;
use App\Request;

/** Quick language and theme switches from the header. Works for guests too. */
final class PrefsController extends Controller
{
    public function update(): void
    {
        $user = Auth::user();
        $changes = [];

        $lang = Request::input('language');
        if (isset(I18n::LANGUAGES[$lang])) {
            Prefs::remember('lang', $lang);
            $changes['language'] = $lang;
        }
        $theme = Request::input('theme');
        if (in_array($theme, Prefs::THEMES, true)) {
            Prefs::remember('theme', $theme);
            $changes['theme'] = $theme;
        }

        if ($user !== null && $changes !== []) {
            App::db()->update('users', $changes, 'id = :id', ['id' => $user['id']]);
        }

        if (Request::wantsJson()) {
            $this->json(['ok' => true] + $changes);
        }
        redirect($this->safeBack(Request::input('back', '/')));
    }
}
