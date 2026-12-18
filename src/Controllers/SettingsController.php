<?php
declare(strict_types=1);

namespace App\Controllers;

use App\App;
use App\Auth;
use App\I18n;
use App\Palette;
use App\Prefs;
use App\Request;
use App\Session;
use App\Validator;

final class SettingsController extends Controller
{
    public function show(): void
    {
        $user = $this->requireUser();
        $this->view('settings', ['title' => t('settings.title'), 'user' => $user]);
    }

    public function profile(): void
    {
        $user = $this->requireUser();
        $name = Request::input('display_name');
        $color = \App\Palette::fromInput(Request::input('color'), Request::input('color_custom'));
        $lang = Request::input('language');
        $theme = Request::input('theme');
        $speech = Request::input('speech_lang');
        $perPage = (int) Request::input('per_page');

        $errors = array_filter([
            Validator::displayName($name),
            Palette::isValid($color) ? null : t('validation.color'),
            isset(I18n::LANGUAGES[$lang]) ? null : t('validation.generic'),
            in_array($theme, Prefs::THEMES, true) ? null : t('validation.generic'),
            isset(Prefs::SPEECH_LANGS[$speech]) ? null : t('validation.generic'),
            in_array($perPage, Prefs::PER_PAGE, true) ? null : t('validation.generic'),
        ]);
        if ($errors !== []) {
            back_with(array_values($errors), $_POST);
        }
        if (Request::input('remove_avatar') === '1') {
            \App\Avatars::remove((int) $user['id']);
        } elseif (($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $error = \App\Avatars::save((int) $user['id'], $_FILES['avatar']);
            if ($error !== null) {
                back_with([$error], $_POST);
            }
        }

        App::db()->update('users', [
            'display_name'    => $name,
            'preferred_color' => $color,
            'language'        => $lang,
            'theme'           => $theme,
            'speech_lang'     => $speech,
            'per_page'        => $perPage,
        ], 'id = :id', ['id' => $user['id']]);
        Prefs::remember('lang', $lang);
        Prefs::remember('theme', $theme);

        I18n::init($lang); // so the confirmation is in the newly chosen language
        Session::flash('success', t('settings.saved'));
        redirect('/settings');
    }

    /** My own global picture (top bar, Settings). */
    public function avatar(): void
    {
        $user = $this->requireUser();
        \App\Avatars::send((int) $user['id'], $user['avatar'] ?? null);
    }

    /** Delete my account and everything stored about me (confirmed by typing my username). */
    public function deleteAccount(): void
    {
        $user = $this->requireUser();
        if (App::isAdminEmail($user['email'])) {
            back_with([t('account.delete_main_admin')]);
        }
        if (Request::input('confirm') !== $user['username']) {
            back_with([t('account.delete_mismatch')]);
        }
        \App\Accounts::delete((int) $user['id']);
        Auth::logout();
        Session::flash('success', t('account.deleted'));
        redirect('/login');
    }

    public function password(): void
    {
        $user = $this->requireUser();
        $current = Request::raw('password_current');
        $new = Request::raw('password_new');

        if (!Auth::verifyPassword($user, $current)) {
            back_with([t('settings.wrong_password')]);
        }
        if ($error = Validator::password($new)) {
            back_with([$error]);
        }

        App::db()->update('users', ['password_hash' => Auth::hashPassword($new)], 'id = :id', ['id' => $user['id']]);
        Auth::forgetDevices((int) $user['id']);
        Auth::passwordChanged((int) $user['id']);
        Session::regenerate();
        Session::flash('success', t('settings.password_changed'));
        redirect('/settings');
    }
}
