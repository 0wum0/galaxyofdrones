<?php

namespace App\Http\Middleware;

use App\Support\Universe;
use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array
     */
    protected $except = [
        Universe::COOKIE, Universe::ADMIN_COOKIE,
    ];
}
