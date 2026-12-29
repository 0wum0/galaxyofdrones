<?php

namespace App\Http\Controllers\Api;

use App\Game\ReturnManager;
use App\Http\Controllers\Controller;
use App\Support\Universe;
use Illuminate\Http\Request;

class ReturnController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected ReturnManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * The player wants to get the emails or not.
     */
    public function update(Request $request)
    {
        abort_if(Universe::isSeason(), 404);

        $data = $request->validate(['is_accepted' => 'required|boolean']);

        $this->manager->answer($request->user(), (bool) $data['is_accepted']);

        return response()->noContent();
    }
}
