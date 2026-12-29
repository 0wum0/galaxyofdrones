<?php

namespace App\Http\Controllers\Api;

use App\Game\ProgressManager;
use App\Http\Controllers\Controller;

class ProgressController extends Controller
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
     * Show everything which is in progress in json format.
     *
     * @return array
     */
    public function index(ProgressManager $manager)
    {
        return $manager->state(auth()->user());
    }
}
