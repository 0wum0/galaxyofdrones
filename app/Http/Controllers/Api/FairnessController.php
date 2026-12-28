<?php

namespace App\Http\Controllers\Api;

use App\Game\FairnessManager;
use App\Http\Controllers\Controller;
use App\Models\User;

class FairnessController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected FairnessManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the protection, the upkeep and the bounties.
     *
     * @return array
     */
    public function index()
    {
        $user = auth()->user()->fresh();

        return [
            'protected_until' => $this->manager->isNewcomer($user) ? $user->protected_until->toDateTimeString() : null,
            'level_ratio' => (float) config('game.fairness.level_ratio'),
            'bounty' => $user->bounty,
            'is_upkeep_enabled' => (bool) config('game.fairness.is_upkeep_enabled'),
            'fleet_supply' => $user->fleet_supply,
            'upkeep_rate' => $user->upkeep_rate,
            'is_bounty_enabled' => (bool) config('game.fairness.is_bounty_enabled'),
            'wanted' => $this->manager->wanted()->map(fn (User $user) => [
                'username' => $user->username,
                'level' => $user->level,
                'alliance' => $user->alliance?->tag,
                'bounty' => $user->bounty,
            ]),
        ];
    }
}
