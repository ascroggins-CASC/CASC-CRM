<?php
declare(strict_types=1);

namespace App\Core;

final class HttpsFpm
{
    public static function isRequest(): bool
    {
        return PHP_SAPI === 'fpm-fcgi' && ($_SERVER['HTTPS'] ?? '') === 'on';
    }
}
