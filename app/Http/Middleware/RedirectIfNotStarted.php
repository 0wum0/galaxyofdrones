<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class RedirectIfNotStarted
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param string|null              $guard
     *
     * @return mixed
     */
    public function handle($request, Closure $next, $guard = null)
    {
        /** @var \App\Models\User $user */
        $user = Auth::guard($guard)->user();

        if ($user && ! $user->isStarted()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Bad Request.'], 400)
                : redirect()->route('start');
        }

        if ($user && $user->isOnVacation()) {
            // The game loads the page again and the player sees the vacation.
            return $request->expectsJson()
                ? response()->json(['message' => 'Forbidden.'], 403)
                : redirect()->route('vacation');
        }

        return $next($request);
    }
}
