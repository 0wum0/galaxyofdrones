<?php

namespace App\Http\Middleware;

use App\Game\WearManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * A smartwatch has its own key, and the key only opens the routes of the watch.
 */
class AuthenticateWear
{
    const DEVICE = 'wearable';

    public function __construct(protected WearManager $manager)
    {
    }

    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if (! $request->is('api/wear/*')) {
            return $next($request);
        }

        if ($token = $request->bearerToken()) {
            $wearable = $this->manager->authenticate($token);

            if (! $wearable) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            $request->attributes->set(static::DEVICE, $wearable);
            Auth::guard('api')->setUser($wearable->user);
            // The other parts of the game ask this one.
            Auth::shouldUse('api');
        }

        return $next($request);
    }
}
