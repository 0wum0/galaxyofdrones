<?php

namespace App\Http\Controllers\Api;

use App\Game\AdviceManager;
use App\Http\Controllers\Controller;

class AdviceController extends Controller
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
     * Show what is worth doing now in json format.
     *
     * @return array
     */
    public function index(AdviceManager $manager)
    {
        return $manager->state(auth()->user());
    }
}
