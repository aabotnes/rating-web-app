<?php
declare(strict_types=1);

namespace App;

final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf', $token);
        }
        return $token;
    }

    /** Checks the form field or the X-CSRF-Token header on every state-changing request. */
    public static function verify(): bool
    {
        $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $token = Session::get('_csrf');
        return is_string($sent) && is_string($token) && $token !== '' && hash_equals($token, $sent);
    }
}
