<?php

namespace App\Http\Middleware;

use App\Models\Season;
use App\Support\Universe;
use Closure;
use Illuminate\Http\Request;

/**
 * Chooses the galaxy of the request. The page knows its galaxy and sends it
 * with every call of the api, so two tabs can show different galaxies.
 */
class SelectUniverse
{
    /**
     * These pages of the admin panel always belong to the main game.
     */
    const MAIN_ADMIN = ['admin/team*', 'admin/forum*', 'admin/einstellungen*', 'admin/saison*', 'admin/meldungen*', 'admin/konten*', 'admin/anticheat*', 'admin/sicherung*', 'admin/einladungen*', 'admin/kaeufe*', 'admin/geteilte-schlachten*', 'admin/auswertung', 'admin/galaxie'];

    /**
     * The forum and the team belong to the main game, also for the players of
     * the season.
     */
    const MAIN_API = ['api/forum', 'api/forum/*', 'api/ticket', 'api/ticket/*', 'api/team', 'api/team/*', 'api/wear/*', 'api/wearable', 'api/wearable/*'];

    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        Universe::leave();

        $isWanted = $this->wantsSeason($request);
        $season = $isWanted ? Season::running() : null;

        if ($isWanted && ! $season && $request->is('api/*')) {
            // The season is over, the page has to be loaded again.
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Never store a tile of the main game under this address.
        abort_if(! $season && $request->is('tile-season/*'), 404);

        if (! $season) {
            return $next($request);
        }

        Universe::enter($season);

        try {
            return $next($request);
        } finally {
            Universe::leave();
        }
    }

    protected function wantsSeason(Request $request)
    {
        if ($request->is(static::MAIN_API)) {
            return false;
        }

        if ($request->is('api/*')) {
            return $request->header(Universe::HEADER) === Universe::SEASON;
        }

        if ($request->is('admin', 'admin/*')) {
            return ! $request->is(static::MAIN_ADMIN)
                && $request->cookies->get(Universe::ADMIN_COOKIE) === Universe::SEASON;
        }

        if ($request->is('/', 'starmap')) {
            return $request->cookies->get(Universe::COOKIE) === Universe::SEASON;
        }

        return $request->is('tile-season/*');
    }
}
