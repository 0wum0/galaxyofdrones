<?php

namespace App\Http\Controllers\Api;

use App\Game\TournamentManager;
use App\Http\Controllers\Controller;

class TournamentController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected TournamentManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the tournament of the week in json format.
     *
     * @return array
     */
    public function index()
    {
        return $this->manager->state(auth()->user()->fresh());
    }

    /**
     * Claim the stages which are reached.
     *
     * @return array
     */
    public function claim()
    {
        $this->manager->claim(auth()->user());

        return $this->index();
    }
}
