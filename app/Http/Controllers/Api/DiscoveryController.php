<?php

namespace App\Http\Controllers\Api;

use App\Game\DiscoveryManager;
use App\Http\Controllers\Controller;
use App\Transformers\DiscoveryTransformer;
use Illuminate\Http\Request;

class DiscoveryController extends Controller
{
    public function __construct(protected DiscoveryManager $manager)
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
        $data = $request->validate([
            'planet_id' => 'required|integer',
            'quantity' => 'required|array',
            'quantity.*' => 'nullable|integer|min:0|max:4000000000',
        ]);

        $movement = $this->manager->send(
            $request->user()->fresh(),
            $wreck,
            $data['planet_id'],
            collect($data['quantity'])->map(fn ($quantity) => (int) $quantity)->filter()
        );

        return ['id' => $movement->id, 'remaining' => $movement->remaining];
    }
}
