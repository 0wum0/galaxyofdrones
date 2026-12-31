<?php

namespace App\Http\Middleware;

use App\Game\PresenceManager;
use App\Game\WatchManager;
use Closure;
use Illuminate\Http\Request;
use Throwable;

/**
 * Counts what the player does. A mistake in here never stops the game.
 */
class WatchPlayer
{
    /**
     * These requests are sent by the page itself.
     */
    const IGNORED = ['api/message/read', 'api/push*', 'api/wear/push', 'api/wear/code', 'api/wear/token', 'api/voice*', 'api/forum/*', 'api/away*', 'api/mailbox*', 'api/celebration*'];

    public function __construct(protected PresenceManager $presenceManager, protected WatchManager $watchManager)
    {
    }

    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $user = $request->user();

        if (! $user || $request->isMethodSafe() || $request->is(static::IGNORED)) {
            return $response;
        }

        try {
            $status = $response->getStatusCode();

            if ($status < 400) {
                $this->presenceManager->act($user);
            }

            $this->watchManager->action($user, $status);
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }
}
