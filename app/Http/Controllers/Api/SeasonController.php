<?php

namespace App\Http\Controllers\Api;

use App\Game\SeasonManager;
use App\Http\Controllers\Controller;
use App\Support\Universe;

class SeasonController extends Controller
{
    /**
     * The days until the browser forgets the chosen galaxy.
     */
    const COOKIE_DAYS = 60;

    /**
     * Constructor.
     */
    public function __construct(protected SeasonManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the season in json format.
     */
    public function index()
    {
        return $this->manager->state(auth()->user());
    }

    /**
     * Go to the galaxy of the season.
     */
    public function join()
    {
        $user = auth()->user();

        if (! Universe::isSeason()) {
            $this->manager->join($user);
        }

        return response()->json([])->withCookie(
            cookie(Universe::COOKIE, Universe::SEASON, static::COOKIE_DAYS * 1440)
        );
    }

    /**
     * Go back to the main game.
     */
    public function leave()
    {
        return response()->json([])->withCookie(cookie()->forget(Universe::COOKIE));
    }
}
