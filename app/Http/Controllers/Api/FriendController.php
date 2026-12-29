<?php

namespace App\Http\Controllers\Api;

use App\Game\FriendManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class FriendController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected FriendManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
        $this->middleware('throttle:30,1')->only('store');
        $this->middleware(function ($request, $next) {
            abort_unless(config('game.friend.is_enabled'), 404);

            return $next($request);
        });
    }

    /**
     * Show the friends and the requests in json format.
     *
     * @return array
     */
    public function index()
    {
        return $this->manager->state(auth()->user());
    }

    /**
     * Find players.
     *
     * @return array
     */
    public function search(Request $request)
    {
        return $this->manager->search(auth()->user(), (string) $request->string('q'));
    }

    /**
     * Ask a player.
     *
     * @return array
     */
    public function store(Request $request)
    {
        $data = $request->validate(['username' => 'required|string|max:50']);

        $this->manager->request(auth()->user(), $data['username']);

        return $this->index();
    }

    /**
     * Accept a request.
     *
     * @return array
     */
    public function update($id)
    {
        $this->manager->accept(auth()->user(), (int) $id);

        return $this->index();
    }

    /**
     * Decline a request or end a friendship.
     *
     * @return array
     */
    public function destroy($id)
    {
        $this->manager->remove(auth()->user(), (int) $id);

        return $this->index();
    }
}
