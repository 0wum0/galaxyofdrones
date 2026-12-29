<?php

namespace App\Http\Controllers\Api;

use App\Game\AwayManager;
use App\Game\ReturnManager;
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

        $gift = app(ReturnManager::class)->claim($user);
        $away = $this->manager->summary($user->refresh());

        return ['away' => $away ? $away + [
            'gift' => $gift,
            'can_ask' => app(ReturnManager::class)->canAsk($user),
        ] : null];
    }

    /**
     * The player has read it.
     */
    public function destroy()
    {
        $this->manager->clear(auth()->user());
    }
}
