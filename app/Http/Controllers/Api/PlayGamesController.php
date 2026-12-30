<?php

namespace App\Http\Controllers\Api;

use App\Game\PlayGamesManager;
use App\Http\Controllers\Controller;

class PlayGamesController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show what Google Play Games should know.
     *
     * @return array
     */
    public function index(PlayGamesManager $manager)
    {
        return $manager->state(auth()->user());
    }
}
