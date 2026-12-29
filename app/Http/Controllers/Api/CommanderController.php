<?php

namespace App\Http\Controllers\Api;

use App\Game\CommanderManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class CommanderController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected CommanderManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show all commanders in json format.
     *
     * @return array
     */
    public function index(Request $request)
    {
        abort_unless($this->manager->isEnabled(), 404);

        return $this->manager->state($request->user());
    }

    /**
     * A new commander joins the player.
     *
     * @return array
     */
    public function store(Request $request, $type)
    {
        $this->manager->recruit($request->user(), $type);

        return $this->manager->state($request->user());
    }

    /**
     * Turn traces into experience.
     *
     * @return array
     */
    public function train(Request $request, $type)
    {
        $this->manager->train($request->user(), $type);

        return $this->manager->state($request->user());
    }
}
