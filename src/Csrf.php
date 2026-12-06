<?php
declare(strict_types=1);

namespace SMF;

final class Csrf
{
    public static function token(): string
    {
        Auth::start();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="csrf" value="' . Util::e(self::token()) . '">';
    }

    public static function check(?string $token): void
    {
        if (!is_string($token) || !hash_equals(self::token(), $token)) {
            http_response_code(403);
            exit('Ungültiges oder fehlendes CSRF-Token.');
        }
    }
}
