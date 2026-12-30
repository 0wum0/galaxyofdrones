<?php

namespace App\Http\Controllers\Api;

use App\Game\BeautyManager;
use App\Http\Controllers\Controller;
use App\Models\Planet;

class BeautyController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected BeautyManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the most beautiful planets in json format.
     *
     * @return array
     */
    public function index()
    {
        return $this->manager->state(auth()->user());
    }

    /**
     * Give a heart to the planet or take it back.
     *
     * @return array
     */
    public function toggle(Planet $planet)
    {
        $this->manager->toggle(auth()->user(), $planet);

        return $this->manager->heart(auth()->user(), $planet);
    }
}
