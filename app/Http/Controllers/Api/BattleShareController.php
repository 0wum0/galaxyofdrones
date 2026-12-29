<?php

namespace App\Http\Controllers\Api;

use App\Game\BattleShareManager;
use App\Http\Controllers\Controller;

class BattleShareController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected BattleShareManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Create the public link of a battle.
     *
     * @return array
     */
    public function store($id)
    {
        return $this->manager->share(auth()->user(), (int) $id);
    }

    /**
     * Delete the public link of a battle.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $this->manager->revoke(auth()->user(), (int) $id);

        return response()->noContent();
    }
}
