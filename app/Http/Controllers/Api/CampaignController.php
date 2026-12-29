<?php

namespace App\Http\Controllers\Api;

use App\Game\CampaignManager;
use App\Http\Controllers\Controller;

class CampaignController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected CampaignManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the story in json format.
     *
     * @return array
     */
    public function index()
    {
        abort_unless(CampaignManager::isEnabled(), 404);

        return $this->manager->state(auth()->user()->fresh());
    }

    /**
     * Begin the story.
     *
     * @return array
     */
    public function begin()
    {
        abort_unless(CampaignManager::isEnabled(), 404);

        $this->manager->begin(auth()->user());

        return $this->index();
    }

    /**
     * Claim the reward of the current step.
     *
     * @return array
     */
    public function claim()
    {
        abort_unless(CampaignManager::isEnabled(), 404);

        $this->manager->claim(auth()->user());

        return $this->index();
    }

    /**
     * Call the boss of the chapter.
     *
     * @return array
     */
    public function summon()
    {
        abort_unless(CampaignManager::isEnabled(), 404);

        $this->manager->summon(auth()->user());

        return $this->index();
    }
}
