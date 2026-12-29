<?php

namespace App\Http\Controllers\Api;

use App\Game\RankManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class RankController extends Controller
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
     * Show a ranking in json format.
     *
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function index(Request $request, RankManager $manager, $board)
    {
        if ($request->boolean('friends')) {
            $manager->onlyFriends($request->user());
        }

        return $manager->page($board, $request->user());
    }
}
