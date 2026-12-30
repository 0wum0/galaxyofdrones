<?php

namespace App\Http\Controllers\Api;

use App\Game\DecorManager;
use App\Game\FocusManager;
use App\Http\Controllers\Controller;
use App\Models\Planet;
use Illuminate\Http\Request;

class PlanetStyleController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected FocusManager $focusManager, protected DecorManager $decorManager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the focus and the decoration of an own planet in json format.
     *
     * @return array
     */
    public function index(Request $request, Planet $planet)
    {
        $this->authorize('friendly', $planet);

        $user = $request->user()->fresh();
        $planet = $planet->fresh();

        return [
            'planet' => ['id' => $planet->id, 'name' => $planet->display_name, 'resource_id' => $planet->resource_id],
            'focus' => $this->focusManager->state($user, $planet),
            'decor' => $this->decorManager->state($user, $planet),
        ];
    }

    /**
     * Choose the focus.
     *
     * @return array
     */
    public function updateFocus(Request $request, Planet $planet, $type)
    {
        $this->authorize('friendly', $planet);
        $this->focusManager->choose($request->user(), $planet, $type, $request->integer('price'));

        return $this->index($request, $planet);
    }

    /**
     * Put something on the planet or take it away.
     *
     * @return array
     */
    public function updateDecor(Request $request, Planet $planet, $slot, $type = null)
    {
        $this->authorize('friendly', $planet);
        $this->decorManager->choose($request->user(), $planet, $slot, $type);

        return $this->index($request, $planet);
    }

    /**
     * Buy something for the planet.
     *
     * @return array
     */
    public function storeDecor(Request $request, Planet $planet, $slot, $type)
    {
        $this->authorize('friendly', $planet);
        $this->decorManager->buy($request->user(), $planet, $slot, $type, $request->integer('price'));

        return $this->index($request, $planet);
    }
}
