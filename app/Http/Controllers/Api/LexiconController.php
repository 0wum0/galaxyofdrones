<?php

namespace App\Http\Controllers\Api;

use App\Game\LexiconManager;
use App\Http\Controllers\Controller;

class LexiconController extends Controller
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
     * Show the lexicon in json format.
     *
     * @return array
     */
    public function index(LexiconManager $manager)
    {
        return $manager->state(auth()->user());
    }
}
