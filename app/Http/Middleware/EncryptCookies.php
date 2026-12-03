<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array<int, string>
     */
    protected $except = [
        // which year's Wrapped banners this browser closed: written by the page's script
        \App\Services\UserWrappedService::CLOSED_COOKIE,
    ];
}
