<?php

namespace App\Http\Controllers\Api;

use App\Game\FleetManager;
use App\Http\Controllers\Controller;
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
