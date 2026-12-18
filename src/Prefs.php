<?php
declare(strict_types=1);

namespace App;

/** Language and theme: stored on the account when signed in, in cookies for guests. */
final class Prefs
{
    public const THEMES = ['system', 'light', 'dark'];

    /** Languages for speech to text: browser language code => name. */
    public const SPEECH_LANGS = ['nb-NO' => 'Norsk', 'en-US' => 'English'];

    /** Choices for how many items one page of the item list shows. */
    public const PER_PAGE = [24, 48, 96, 200];
    public const PER_PAGE_DEFAULT = 48;

    /** Items per page in the item list: the person's own choice, else the default. */
    public static function perPage(?array $user = null): int
    {
        $user ??= Auth::user();
        $chosen = (int) ($user['per_page'] ?? 0);
        return in_array($chosen, self::PER_PAGE, true) ? $chosen : self::PER_PAGE_DEFAULT;
    }

    /** The language a person dictates in: their own choice, else the one matching the app's language. */
    public static function speechLang(?array $user = null): string
    {
        $user ??= Auth::user();
        $chosen = $user['speech_lang'] ?? null;
        if (is_string($chosen) && isset(self::SPEECH_LANGS[$chosen])) {
            return $chosen;
        }
        return I18n::lang() === 'nb' ? 'nb-NO' : 'en-US';
    }

    public static function theme(): string
    {
        $user = Auth::user();
        $theme = $user['theme'] ?? ($_COOKIE['theme'] ?? null);
        return in_array($theme, self::THEMES, true) ? $theme : self::defaultTheme();
    }

    /** Theme for guests and new accounts, from config.php (default: follow the device). */
    public static function defaultTheme(): string
    {
        $theme = App::config('default_theme', 'system');
        return in_array($theme, self::THEMES, true) ? $theme : 'system';
    }

    public static function remember(string $name, string $value): void
    {
        setcookie($name, $value, [
            'expires'  => time() + 60 * 60 * 24 * 365,
            'path'     => App::basePath() . '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
