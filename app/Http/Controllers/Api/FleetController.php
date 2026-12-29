<?php

namespace App\Http\Controllers\Api;

use App\Game\FleetManager;
use App\Game\StationManager;
use App\Http\Controllers\Controller;
use App\Models\Movement;
use App\Transformers\FleetRowTransformer;
use App\Transformers\FleetTransformer;
use Illuminate\Http\Request;

class FleetController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected FleetManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the own fleets, the ones of the friends and the attacks on them.
     *
     * @return array
     */
    public function index(Request $request, FleetRowTransformer $transformer)
    {
        return array_map(
            fn ($fleets) => $fleets->map(fn (Movement $movement) => $transformer->transform($movement))->values(),
            $this->manager->overview($request->user()->fresh())
        );
    }

    /**
     * Show the own ships which can protect the planet of a friend.
     */
    public function hangars(Request $request, StationManager $stationManager, $planet)
    {
        $user = $request->user()->fresh();

        return ['planets' => $stationManager->hangars($user, $stationManager->planet($user, $planet))];
    }

    /**
     * Send ships which protect the planet of a friend.
     */
    public function guard(Request $request, StationManager $stationManager, $planet)
    {
        $data = $request->validate([
            'planet_id' => 'required|integer',
            'quantity' => 'required|array',
            'quantity.*' => 'nullable|integer|min:0|max:4000000000',
        ]);

        $movement = $stationManager->send(
            $request->user(), $planet, $data['planet_id'], collect($data['quantity'])->map(fn ($quantity) => (int) $quantity)->filter()
        );

        return ['id' => $movement->id, 'remaining' => $movement->remaining];
    }

    /**
     * Call a fleet back which protects a planet.
     */
    public function recall(Request $request, StationManager $stationManager, FleetRowTransformer $transformer, $fleet)
    {
        $stationManager->recall($request->user(), $fleet);

        return $this->index($request, $transformer);
    }

    /**
     * Ask the friends and the alliance for help against an attack.
     */
    public function call(Request $request, StationManager $stationManager, $fleet)
    {
        $stationManager->call($request->user()->fresh(), $fleet);
    }

    /**
     * Show the fleet in json format.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function show(Request $request, FleetTransformer $transformer, $fleet)
    {
        $movement = $this->manager->find($request->user(), $fleet);

        abort_if(! $movement, 404, trans('messages.fleet.gone'));

        return $transformer->transform($movement);
    }

    /**
     * Send combat ships to the fleet: to defend, to raid or to escort.
     */
    public function store(Request $request, $fleet)
    {
        $data = $request->validate([
            'planet_id' => 'required|integer',
            'is_mercenary' => 'nullable|boolean',
            'quantity' => 'required|array',
            'quantity.*' => 'nullable|integer|min:0|max:4000000000',
        ]);

        $movement = $this->manager->send(
            $request->user()->fresh(),
            $fleet,
            $data['planet_id'],
            collect($data['quantity'])->map(fn ($quantity) => (int) $quantity)->filter(),
            (bool) ($data['is_mercenary'] ?? false)
        );

        return ['id' => $movement->id, 'remaining' => $movement->remaining];
    }
}
