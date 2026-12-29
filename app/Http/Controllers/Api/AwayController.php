<?php

namespace App\Http\Controllers\Api;

use App\Game\AwayManager;
use App\Http\Controllers\Controller;

class AwayController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected AwayManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show what has happened while the player was away.
     *
     * @return array
     */
    public function index()
    {
        $user = auth()->user();

        $this->manager->touch($user);

        return ['away' => $this->manager->summary($user)];
    }

    /**
     * The player has read it.
     */
    public function destroy()
    {
        $this->manager->clear(auth()->user());
    }
}
