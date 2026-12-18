<?php
declare(strict_types=1);

namespace App;

use DateTimeInterface;

final class I18n
{
    public const LANGUAGES = ['en' => 'English', 'nb' => 'Norsk'];

    private static string $lang = 'en';
    private static array $strings = [];
    private static array $fallback = [];

    public static function init(?string $userLanguage): void
    {
        $lang = $userLanguage
            ?? (is_string($_COOKIE['lang'] ?? null) ? $_COOKIE['lang'] : null)
            ?? self::fromAcceptLanguage()
            ?? (string) App::config('default_language', 'en');
        self::$lang = isset(self::LANGUAGES[$lang]) ? $lang : 'en';
        self::$fallback = require APP_ROOT . '/lang/en.php';
        self::$strings = self::$lang === 'en' ? self::$fallback : require APP_ROOT . '/lang/' . self::$lang . '.php';
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    /** Run $fn with t() in another language, then switch back. */
    public static function in(string $lang, callable $fn): mixed
    {
        $saved = [self::$lang, self::$strings];
        if (self::$fallback === []) {
            self::$fallback = require APP_ROOT . '/lang/en.php';
        }
        self::$lang = isset(self::LANGUAGES[$lang]) ? $lang : 'en';
        self::$strings = self::$lang === 'en' ? self::$fallback : require APP_ROOT . '/lang/' . self::$lang . '.php';
        try {
            return $fn();
        } finally {
            [self::$lang, self::$strings] = $saved;
        }
    }

    public static function get(string $key, array $params = []): string
    {
        $s = self::$strings[$key] ?? self::$fallback[$key] ?? $key;
        if (!is_string($s)) {
            return $key;
        }
        foreach ($params as $k => $v) {
            $s = str_replace('{' . $k . '}', (string) $v, $s);
        }
        return $s;
    }

    /** Arrays such as month and weekday names. */
    public static function list(string $key): array
    {
        $v = self::$strings[$key] ?? self::$fallback[$key] ?? [];
        return is_array($v) ? $v : [];
    }

    /** Every key starting with $prefix (from the English file, which has them all). */
    public static function keysWithPrefix(string $prefix): array
    {
        return array_values(array_filter(array_keys(self::$fallback), static fn ($k) => str_starts_with((string) $k, $prefix)));
    }

    /** All strings the browser needs, sent as JSON. */
    public static function forJs(): array
    {
        $out = [];
        foreach (self::$fallback as $k => $_) {
            if (str_starts_with($k, 'js.')) {
                $out[substr($k, 3)] = self::get($k);
            }
        }
        $out['months'] = self::list('months');
        $out['months_short'] = self::list('months_short');
        $out['weekdays'] = self::list('weekdays');
        $out['weekdays_short'] = self::list('weekdays_short');
        return $out;
    }

    public static function formatDate(DateTimeInterface $d): string
    {
        $month = self::list('months_short')[(int) $d->format('n') - 1] ?? $d->format('M');
        return self::$lang === 'nb'
            ? $d->format('j') . '. ' . $month . ' ' . $d->format('Y')
            : $d->format('j') . ' ' . $month . ' ' . $d->format('Y');
    }

    /** "Wednesday 14 October 2026" / "Onsdag 14. oktober 2026" from 'Y-m-d'. */
    public static function longDate(string $ymd, bool $withYear = true): string
    {
        $d = new \DateTimeImmutable($ymd);
        $weekday = self::list('weekdays')[(int) $d->format('N') - 1] ?? '';
        $month = self::list('months')[(int) $d->format('n') - 1] ?? '';
        $year = $withYear ? ' ' . $d->format('Y') : '';
        return self::$lang === 'nb'
            ? mb_strtoupper(mb_substr($weekday, 0, 1)) . mb_substr($weekday, 1) . ' ' . $d->format('j') . '. ' . $month . $year
            : $weekday . ' ' . $d->format('j') . ' ' . $month . $year;
    }

    private static function fromAcceptLanguage(): ?string
    {
        $header = strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
        foreach (explode(',', $header) as $part) {
            $code = substr(trim(explode(';', $part)[0]), 0, 2);
            if (in_array($code, ['nb', 'nn', 'no'], true)) {
                return 'nb';
            }
            if ($code === 'en') {
                return 'en';
            }
        }
        return null;
    }
}
