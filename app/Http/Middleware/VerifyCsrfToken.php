<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        // The messages of the providers are signed.
        'shop/meldung/*',
        // The link in the email is signed, and mail programs use it directly.
        'erinnerung/*',
    ];
}
