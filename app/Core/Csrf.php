<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        Session::start();
        $token = Session::get('csrf');
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(32));
            Session::set('csrf', $token);
        }
        return $token;
    }

    public static function check(Request $request): bool
    {
        Session::start();
        $sent = $request->header('X-CSRF-Token') ?? $request->input('_csrf');
        $known = Session::get('csrf');
        return is_string($sent) && is_string($known) && hash_equals($known, $sent);
    }
}
