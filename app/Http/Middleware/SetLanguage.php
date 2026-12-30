<?php

namespace App\Http\Middleware;

use App\Support\Language;
use Closure;
use Illuminate\Http\Request;

/**
 * Chooses the language of the request.
 */
class SetLanguage
{
    const PARAMETER = 'lang';

    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next, $guard = null)
    {
        $user = $request->user($guard);

        // The admin panel only exists in the language of the server.
        if ($request->is('admin', 'admin/*')) {
            app()->setLocale(Language::default());

            return $next($request);
        }

        $chosen = $guard ? null : $request->query(static::PARAMETER);

        if (Language::has($chosen)) {
            cookie()->queue(cookie()->forever(Language::COOKIE, $chosen));

            if ($user) {
                Language::save($user, $chosen);

                if ($request->isMethod('GET')) {
                    return redirect($request->fullUrlWithoutQuery(static::PARAMETER));
                }
            }
        } else {
            $chosen = null;
        }

        app()->setLocale($chosen ?? ($user && Language::has($user->locale) ? $user->locale : Language::detect($request)));

        return $next($request);
    }
}
