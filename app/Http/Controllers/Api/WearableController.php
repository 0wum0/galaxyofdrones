<?php

namespace App\Http\Controllers\Api;

use App\Game\WearManager;
use App\Http\Controllers\Controller;
use App\Models\Wearable;
use Illuminate\Http\Request;

/**
 * The player manages the own smartwatches in the settings.
 */
class WearableController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected WearManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
        $this->middleware('throttle:10,1,wear-pair')->only('show', 'store');
    }

    /**
     * @return array
     */
    public function index(Request $request)
    {
        return $this->manager->state($request->user());
    }

    /**
     * Show which watch wants to be connected.
     *
     * @return array
     */
    public function show(Request $request)
    {
        return ['name' => $this->manager->find($this->code($request))];
    }

    /**
     * Connect the watch.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->manager->pair($request->user(), $this->code($request));

        return response()->noContent();
    }

    /**
     * Disconnect a watch.
     *
     * @return array
     */
    public function destroy(Request $request, $id)
    {
        Wearable::where('user_id', $request->user()->id)->findOrFail($id)->delete();

        return $this->index($request);
    }

    protected function code(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:20']);

        return preg_replace('/[^A-Z0-9]/', '', strtoupper($data['code']));
    }
}
