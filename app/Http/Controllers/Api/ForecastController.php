<?php

namespace App\Http\Controllers\Api;

use App\Battle\Forecast;
use App\Http\Controllers\Controller;
use App\Models\Planet;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ForecastController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the probable result of the attack in json format.
     *
     * @return array
     */
    public function show(Request $request, Planet $planet, Forecast $forecast)
    {
        abort_unless($forecast->isEnabled() && Gate::allows('hostile', $planet), 404);

        $request->validate([
            'quantity' => 'array',
            'quantity.*' => 'nullable|integer|min:0|max:1000000000',
        ]);

        $quantities = collect($request->input('quantity', []))->filter();

        $units = Unit::findAllByIdsAndTypes($quantities->keys(), [
            Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER,
        ]);

        return $forecast->make($request->user(), $planet, $units, $quantities);
    }
}
