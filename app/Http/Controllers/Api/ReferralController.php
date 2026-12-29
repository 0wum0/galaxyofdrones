<?php

namespace App\Http\Controllers\Api;

use App\Game\ReferralManager;
use App\Http\Controllers\Controller;

class ReferralController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected ReferralManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the link and the invited friends in json format.
     *
     * @return array
     */
    public function index()
    {
        abort_unless(config('game.referral.is_enabled'), 404);

        return $this->manager->state(auth()->user());
    }

    /**
     * Claim the next reward for a friend.
     *
     * @return array
     */
    public function claim($id)
    {
        abort_unless(config('game.referral.is_enabled'), 404);

        $this->manager->claim(auth()->user(), (int) $id);

        return $this->index();
    }
}
