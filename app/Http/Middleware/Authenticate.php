<?php

namespace App\Http\Middleware;

use App\Support\Universe;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Support\Facades\Cookie;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return string|null
     */
    protected function redirectTo($request)
    {
        if (! $request->expectsJson()) {
            // The player has not joined the season, so show the main game.
            if (Universe::isSeason() && ! $request->is('admin', 'admin/*')) {
                Cookie::queue(Cookie::forget(Universe::COOKIE));

                return route('home');
            }

            return route('login');
        }
    }
}
