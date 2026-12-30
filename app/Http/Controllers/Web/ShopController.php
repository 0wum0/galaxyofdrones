<?php

namespace App\Http\Controllers\Web;

use App\Game\ShopManager;
use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Support\Payments\Payment;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    /**
     * The player comes back from the payment page.
     */
    public function back(ShopManager $manager, $token)
    {
        $purchase = Purchase::where('token', $token)->firstOrFail();

        // The message of the provider comes too, so an error is not a problem.
        $purchase = rescue(fn () => $manager->check($purchase), $purchase);

        return redirect()->route('home', [
            'shop' => $purchase->status === Purchase::STATUS_PAID ? 'paid' : 'pending',
        ]);
    }

    /**
     * The provider tells about a payment.
     */
    public function webhook(ShopManager $manager, Request $request, $provider)
    {
        $payment = $manager->provider($provider)->webhook($request);

        if ($payment instanceof Payment) {
            $manager->apply($provider, $payment);
        }

        return response()->noContent();
    }

    /**
     * Tell Google which account may sell ads on this website.
     */
    public function ads()
    {
        // The app has the same account in front of its number.
        $client = request()->is('app-ads.txt')
            ? preg_replace('/^ca-app-(pub-\d+)~\d+$/', 'ca-$1', (string) (config('game.ads.app_id') ?: config('game.ads.ios_id')))
            : (string) config('game.ads.client');

        abort_unless(preg_match('/^ca-(pub-\d{10,20})$/', $client, $matches), 404);

        return response("google.com, {$matches[1]}, DIRECT, f08c47fec0942fa0\n")->header('Content-Type', 'text/plain');
    }
}
