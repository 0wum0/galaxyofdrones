<?php

namespace App\Http\Controllers\Api;

use App\Game\SkinManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class SkinController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected SkinManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show all skins in json format.
     *
     * @return array
     */
    public function index(Request $request)
    {
        abort_unless($this->manager->isEnabled(), 404);

        return $this->manager->state($request->user());
    }

    /**
     * Wear a skin or take it off.
     *
     * @return array
     */
    public function update(Request $request, $slot, $type = null)
    {
        $this->manager->choose($request->user(), $slot, $type);

        return $this->manager->state($request->user());
    }

    /**
     * Buy a skin.
     *
     * @return array
     */
    public function store(Request $request, $slot, $type)
    {
        $this->manager->buy($request->user(), $slot, $type, $request->integer('price'));

        return $this->manager->state($request->user());
    }
}
