<?php

namespace App\Http\Controllers\Api;

use App\Game\AdManager;
use App\Game\ShopManager;
use App\Game\SpeedupManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected ShopManager $manager, protected AdManager $adManager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
        $this->middleware('throttle:20,1')->only(['buy', 'startAd']);
    }

    /**
     * Show the shop in json format.
     *
     * @return array
     */
    public function index()
    {
        return $this->manager->state(auth()->user());
    }

    /**
     * Start a purchase.
     */
    public function buy(Request $request)
    {
        $data = $request->validate([
            'pack' => 'required|string',
            'provider' => 'required|string',
            // Without it the player could send back Solarion which is already used.
            'consent' => 'accepted',
        ]);

        try {
            return $this->manager->buy(auth()->user(), $data['pack'], $data['provider']);
        } catch (RequestException|ConnectionException $e) {
            report($e);

            return response()->json(['message' => trans('messages.shop.unavailable')], 503);
        }
    }

    /**
     * The app brings receipts of Google Play or the App Store.
     *
     * @return array
     */
    public function deliver(Request $request, $store)
    {
        $data = $request->validate([
            'receipts' => 'required|array|max:20',
            'receipts.*' => 'required|string|max:10000',
        ]);
        $delivered = $this->manager->deliver($store, array_values($data['receipts']));

        return ['count' => count($delivered), 'delivered' => $delivered] + $this->manager->state(auth()->user()->fresh());
    }

    /**
     * Start an ad.
     *
     * @return array
     */
    public function startAd(Request $request)
    {
        return $this->adManager->start(auth()->user(), $request->input('source') === 'house');
    }

    /**
     * The player has opened the website of an ad.
     */
    public function clickAd($token)
    {
        $this->adManager->click(auth()->user(), $token);

        return response()->noContent();
    }

    /**
     * The ad was seen.
     *
     * @return array
     */
    public function finishAd($token)
    {
        $this->adManager->finish(auth()->user(), $token);

        return $this->manager->state(auth()->user()->fresh());
    }

    /**
     * Skip a part of the time.
     */
    public function speedup(SpeedupManager $manager, $type, $id)
    {
        return $manager->skip(auth()->user(), $type, $id)
            ?? response()->json(['message' => trans('messages.speedup.empty')], 402);
    }
}
