<?php

namespace App\Http\Controllers\Api;

use App\Game\DiscoveryManager;
use App\Game\MoonManager;
use App\Game\SiegeManager;
use App\Http\Controllers\Controller;
use App\Models\Movement;
use App\Transformers\DiscoveryTransformer;
use Illuminate\Http\Request;

class DiscoveryController extends Controller
{
    public function __construct(protected DiscoveryManager $manager, protected SiegeManager $siegeManager, protected MoonManager $moonManager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the discoveries near the current planet.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function index(DiscoveryTransformer $transformer)
    {
        return $transformer->index();
    }

    /**
     * Show a discovery.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function show(Request $request, DiscoveryTransformer $transformer, $kind, $discovery)
    {
        if ($kind === 'core') {
            return $transformer->core();
        }

        $item = match ($kind) {
            'sector' => $this->manager->sectors()->firstWhere('id', $discovery),
            'wormhole' => $this->manager->wormholes()->firstWhere('id', $discovery),
            'works' => $this->siegeManager->structures()->whereKey($discovery)->first(),
            'moon' => $this->moonManager->moons()->whereKey($discovery)->first(),
            'wreck' => $this->manager->wrecks($request->user())->whereKey($discovery)->first(),
        };

        abort_if(! $item, 404, trans('messages.discovery.gone'));

        return $transformer->transform($item);
    }

    /**
     * Send ships to a wreck.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function store(Request $request, $wreck)
    {
        return $this->movement($this->manager->send($request->user()->fresh(), $wreck, ...$this->fleet($request)));
    }

    /**
     * Send ships to a megastructure.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeWorks(Request $request, $structure)
    {
        return $this->movement($this->siegeManager->send($request->user()->fresh(), $structure, ...$this->fleet($request)));
    }

    /**
     * Call the guards of a megastructure back.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function recall(Request $request, $structure)
    {
        $this->siegeManager->recall($request->user()->fresh(), $structure);
    }

    /**
     * Send ships to a moon.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeMoon(Request $request, $moon)
    {
        return $this->movement($this->moonManager->send($request->user()->fresh(), $moon, ...$this->fleet($request)));
    }

    /**
     * Build the next level of a building on an own moon.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function buildMoon(Request $request, $moon, $building)
    {
        $this->moonManager->build($request->user()->fresh(), $moon, $building);
    }

    /**
     * Call the own guards of a moon back.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function recallMoon(Request $request, $moon)
    {
        $this->moonManager->recall($request->user()->fresh(), $moon);
    }

    /**
     * Give an own moon up.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function leaveMoon(Request $request, $moon)
    {
        $this->moonManager->leave($request->user()->fresh(), $moon);
    }

    /**
     * Get the planet and the ships of the request.
     *
     * @return array
     */
    protected function fleet(Request $request)
    {
        $data = $request->validate([
            'planet_id' => 'required|integer',
            'quantity' => 'required|array',
            'quantity.*' => 'nullable|integer|min:0|max:4000000000',
        ]);

        return [$data['planet_id'], collect($data['quantity'])->map(fn ($quantity) => (int) $quantity)->filter()];
    }

    /**
     * @return array
     */
    protected function movement(Movement $movement)
    {
        return ['id' => $movement->id, 'remaining' => $movement->remaining];
    }
}
