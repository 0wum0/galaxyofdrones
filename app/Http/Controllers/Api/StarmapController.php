<?php

namespace App\Http\Controllers\Api;

use App\Game\DiscoveryManager;
use App\Game\FleetManager;
use App\Http\Controllers\Controller;
use App\Models\Planet;
use App\Models\Star;
use App\Support\AndroidApp;
use App\Support\Bounds;
use App\Transformers\ExpeditionFeatureTransformer;
use App\Transformers\FleetFeatureTransformer;
use App\Transformers\PlanetFeatureTransformer;
use App\Transformers\StarFeatureTransformer;

class StarmapController extends Controller
{
    /**
     * The geo json limit.
     *
     * @var int
     */
    const GEO_JSON_LIMIT = 1024;

    /**
     * The geo json zoom level.
     *
     * @var int
     */
    const GEO_JSON_ZOOM_LEVEL = 7;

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
     * Get all suns and planets for the app. Everybody can see them on the map,
     * and the address changes with the galaxy, so the device keeps them.
     */
    public function objects()
    {
        return response(AndroidApp::objects(), 200, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, max-age=2592000',
        ]);
    }

    /**
     * Get the geo json data.
     *
     * @param int    $zoom
     * @param string $bounds
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function geoJson($zoom, $bounds)
    {
        $features = collect();

        if ($zoom >= static::GEO_JSON_ZOOM_LEVEL) {
            $bounds = Bounds::fromString($bounds)->scale(1.5);
            $limit = (int) (static::GEO_JSON_LIMIT * config('starmap.ratio'));

            $features = $features->merge(
                app(StarFeatureTransformer::class)->transformCollection(Star::inBounds($bounds)
                    ->limit($limit)
                    ->get())
            );

            $features = $features->merge(
                app(PlanetFeatureTransformer::class)->transformCollection(Planet::inBounds($bounds)
                    ->with('enemy', 'user')
                    ->limit(static::GEO_JSON_LIMIT - $limit)
                    ->get())
            );

            /** @var \App\Models\User $user */
            $user = auth()->user();

            $features = $features->merge(
                app(DiscoveryManager::class)->features($user, $bounds)
            );

            $fleetManager = app(FleetManager::class);

            $features = $features->merge($fleetManager->sensors($user, $bounds));

            $features = $features->merge(
                app(FleetFeatureTransformer::class)->transformCollection(
                    $fleetManager->inBounds($user, $bounds)
                )
            );

            $features = $features->merge(
                app(ExpeditionFeatureTransformer::class)->transformCollection(
                    $user->findNotExpiredExpeditions()
                )
            );
        } elseif (auth()->check()) {
            $features = $features->merge(app(FleetFeatureTransformer::class)->transformCollection(
                app(FleetManager::class)->inBounds(auth()->user(), Bounds::fromString($bounds)->scale(1.5), true)
            ));
        }

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
        ]);
    }
}
