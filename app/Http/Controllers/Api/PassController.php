<?php

namespace App\Http\Controllers\Api;

use App\Game\PassManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PassController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected PassManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the galaxy pass in json format.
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

    /**
     * Buy the golden row.
     *
     * @return array
     */
    public function store(Request $request)
    {
        $this->manager->buy(auth()->user(), $request->integer('price'));

        return $this->index();
    }
}
