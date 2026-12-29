<?php

namespace App\Http\Controllers\Api;

use App\Game\TerritoryManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class TerritoryController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected TerritoryManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the squares with their owners in json format.
     *
     * @return array
     */
    public function index()
    {
        abort_unless(TerritoryManager::isEnabled(), 404);

        return $this->manager->state(auth()->user());
    }

    /**
     * Show the points in one square.
     *
     * @return array
     */
    public function show($x, $y)
    {
        abort_unless(TerritoryManager::isEnabled(), 404);

        return $this->manager->show(auth()->user(), (int) $x, (int) $y);
    }

    /**
     * Choose the color of the alliance.
     *
     * @return array
     */
    public function update(Request $request)
    {
        $data = $request->validate(['color' => 'required|integer|min:0|max:'.(count(TerritoryManager::COLORS) - 1)]);

        $this->manager->choose(auth()->user(), (int) $data['color']);

        return $this->index();
    }
}
