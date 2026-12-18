<?php
declare(strict_types=1);

namespace App;

final class Validator
{
    public const PASSWORD_MIN = 10;

    public static function username(string $v): ?string
    {
        return preg_match('/^[\p{L}\p{N}._-]{3,30}$/u', $v) ? null : t('validation.username');
    }

    public static function email(string $v): ?string
    {
        return (mb_strlen($v) <= 190 && filter_var($v, FILTER_VALIDATE_EMAIL)) ? null : t('validation.email');
    }

    public static function password(string $v): ?string
    {
        $len = mb_strlen($v);
        if ($len < self::PASSWORD_MIN) {
            return t('validation.password_short', ['min' => self::PASSWORD_MIN]);
        }
        return $len > 200 ? t('validation.password_long') : null;
    }

    public static function displayName(string $v): ?string
    {
        $len = mb_strlen($v);
        return ($len >= 1 && $len <= 40) ? null : t('validation.display_name');
    }
}
