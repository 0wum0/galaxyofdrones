<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureAdmin
{
    /**
     * The pages for the game admins. Everything else belongs to the first
     * player, also every page which is added later.
     */
    const TEAM_ROUTES = [
        'admin', 'admin_online', 'admin_accounts', 'admin_accounts_update',
        'admin_reports', 'admin_reports_update', 'admin_reports_release',
        'admin_watch', 'admin_watch_run', 'admin_watch_update',
    ];

    /**
     * Only the first player can use the whole admin panel, and only with the
     * administrator permission. For everybody else it does not exist.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        abort_unless($user && ($user->isAdmin()
            || ($user->isTeamAdmin() && in_array($request->route()->getName(), static::TEAM_ROUTES, true))), 404);

        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
